<?php
// +----------------------------------------------------------------------
// | Description: 任务钉钉通知事件队列
// | 1) 任务创建后延迟 CREATE_DELAY 秒发送创建通知；等待期内负责人变更
// |    合并进创建通知，发送时读取最新负责人；发送成功后发现负责人已变，
// |    补登记当前负责人的分配通知，避免漏发。
// | 2) 截止提醒双阶段：到期前提醒（before_due，截止前 1 小时，仅登记已进入
// |    提前窗口且尚未到期的任务）与超时提醒（timeout，已超期）。两类事件按
// |    task_id + stop_time 版本独立去重（before_due:{task_id}:{stop_time} 与
// |    timeout:{task_id}:{stop_time}），互不抵消；发送前重读任务状态/负责人/
// |    截止时间/工作流辅助状态，延期后不发旧提醒，到期后不补发过时的到期前
// |    提醒（发送前窗口校验不通过即取消，由超期提醒接管）。
// | 3) 分配通知按「任务 + 真实负责人变更版本（task.owner_version，由变更
// |    入口与负责人更新同语句原子递增）」去重：同一变更任意状态幂等（重试
// |    走原事件），真正再次接手（版本递增）才建立新事件。
// |    owner_version 迁移（sql/task_owner_version.sql）是启用通知的必要前置：
// |    未部署时登记拒绝、处理/扫描/基线命令报未就绪（无秒级降级模式）。
// | 4) 领取使用 id+状态+重试版本+应发时间 的快照 CAS 与唯一 claim_token，
// |    完成/失败写回校验 token，防止旧快照再次领取或覆盖计数。
// | 事件登记与任务写入同一事务时回滚即不登记（work save/台账转与自动建/
// | 测试任务均在事务内调用）；OA/Excel 导入为自动提交，任务先落库、事件
// | 插入失败仅记录日志（见 docs/TASK-NOTIFY-DEPLOYMENT.md 事务边界说明）。
// | 发送由后台命令处理，发送失败不回滚任务。
// +----------------------------------------------------------------------
namespace app\work\logic;

use app\admin\logic\DingTalkLogic;
use think\Db;
use think\Log;

class TaskNotifyQueue
{
    const EVENT_CREATE = 'create';
    const EVENT_TIMEOUT = 'timeout';
    const EVENT_BEFORE_DUE = 'before_due';
    const EVENT_ASSIGN = 'assign';

    const STATUS_PENDING = 'pending';
    const STATUS_SENDING = 'sending';
    const STATUS_SENT = 'sent';
    const STATUS_FAILED = 'failed';
    const STATUS_CANCELED = 'canceled';
    const STATUS_SUPPRESSED = 'suppressed';

    /** 创建通知延迟（秒） */
    const CREATE_DELAY = 60;
    /** 发送失败最大重试次数（不含首次发送，共 1+3 次尝试） */
    const MAX_RETRY = 3;
    /** sending 状态超时回收阈值（秒）：超时视为进程崩溃，退回 pending 重试 */
    const CLAIM_STALE_SECONDS = 300;
    /** 超时扫描/基线单批处理上限 */
    const SCAN_LIMIT = 200;
    /** 基线分页批量 */
    const BASELINE_BATCH = 500;

    /**
     * 任务创建后登记延迟创建通知事件。
     * 在 Task::createTask 内调用；调用方在事务内时与任务写入同事务（回滚即不登记），
     * 自动提交调用方（OA/Excel 导入）任务先落库，事件插入失败仅记录日志不影响业务。
     * 未部署 owner_version 列（sql/task_owner_version.sql）时通知功能未就绪：拒绝登记。
     *
     * @param int $taskId
     * @param int $operatorUserId
     * @return bool
     */
    public function registerCreateEvent($taskId, $operatorUserId = 0)
    {
        $taskId = (int)$taskId;
        if ($taskId <= 0) {
            return false;
        }
        if (!self::isReady()) {
            Log::record('TaskNotifyQueue 未就绪：请先执行 sql/task_owner_version.sql 与 sql/task_notify_event.sql，通知功能未启用', 'notice');
            return false;
        }
        $now = time();
        $row = [
            'dedup_key' => self::EVENT_CREATE . ':' . $taskId,
            'event_type' => self::EVENT_CREATE,
            'task_id' => $taskId,
            'stop_time' => 0,
            'operator_user_id' => (int)$operatorUserId,
            'status' => self::STATUS_PENDING,
            'due_time' => $now + self::CREATE_DELAY,
            'retry_count' => 0,
            'next_attempt_time' => 0,
            'claim_time' => 0,
            'claim_token' => '',
            'sent_user_id' => 0,
            'last_error' => '',
            'sent_time' => 0,
            'create_time' => $now,
            'update_time' => $now
        ];
        try {
            Db::name('task_notify_event')->insert($row);
            return true;
        } catch (\Exception $e) {
            // 唯一键冲突说明已登记过；其他错误（如未建表）只记录，不阻断业务
            Log::record('TaskNotifyQueue registerCreateEvent skipped: ' . $e->getMessage(), 'notice');
            return false;
        }
    }

    /**
     * 登记负责人分配通知（创建通知已发出后变更负责人时调用；发送中/等待期变更
     * 由创建通知协调，不调用此方法）。走统一队列，具备失败重试能力。
     *
     * 去重键 = 任务 + 真实负责人变更版本（task.owner_version，由变更入口与
     * 负责人更新同语句原子递增；未部署该列时通知功能未就绪，直接拒绝登记）：
     *   - 同一变更版本重复登记 → 任意状态（pending/sending/failed/sent）幂等，
     *     重试走原事件，不新建、不重置计数；失败/耗尽后同版本登记不绕过重试上限；
     *   - 真正再次接手（版本已递增）→ 新事件，同一负责人不被永久屏蔽。
     *
     * @param int $taskId
     * @param int $ownerUserId
     * @param int $operatorUserId
     * @return bool
     */
    public function registerAssignEvent($taskId, $ownerUserId, $operatorUserId = 0)
    {
        $taskId = (int)$taskId;
        $ownerUserId = (int)$ownerUserId;
        if ($taskId <= 0 || $ownerUserId <= 0) {
            return false;
        }
        if (!self::isReady()) {
            Log::record('TaskNotifyQueue 未就绪：请先执行 sql/task_owner_version.sql 与 sql/task_notify_event.sql，通知功能未启用', 'notice');
            return false;
        }
        try {
            $field = self::ownerVersionColumnExists() ? 'owner_version,update_time' : 'update_time';
            $task = Db::name('task')->where('task_id', $taskId)->field($field)->find();
            if (!$task) {
                return false;
            }
            $version = $this->currentOwnerVersion($task);
            $dedupKey = self::EVENT_ASSIGN . ':' . $taskId . ':' . $version;
            // 任务+变更版本唯一：同一变更任意状态幂等；仅版本递增（真正再次接手）才建立新事件
            $exists = Db::name('task_notify_event')->where('dedup_key', $dedupKey)->value('id');
            if ($exists) {
                return true;
            }
            $now = time();
            $row = [
                'dedup_key' => $dedupKey,
                'event_type' => self::EVENT_ASSIGN,
                'task_id' => $taskId,
                'stop_time' => $version,
                'operator_user_id' => (int)$operatorUserId,
                'status' => self::STATUS_PENDING,
                'due_time' => $now,
                'retry_count' => 0,
                'next_attempt_time' => 0,
                'claim_time' => 0,
                'claim_token' => '',
                'sent_user_id' => 0,
                'last_error' => '',
                'sent_time' => 0,
                'create_time' => $now,
                'update_time' => $now
            ];
            Db::name('task_notify_event')->insert($row);
            return true;
        } catch (\Exception $e) {
            // 唯一键冲突（并发登记同一变更）或其他错误：只记录，不阻断业务
            Log::record('TaskNotifyQueue registerAssignEvent skipped: ' . $e->getMessage(), 'notice');
            return false;
        }
    }

    /** @var bool|null owner_version 列存在性（静态缓存） */
    protected static $ownerVersionColumn = null;

    /**
     * task.owner_version 列是否存在（部署 sql/task_owner_version.sql 后为 true）。
     * 负责人变更入口在同一 UPDATE 内递增该列（见 Task::updateDetTask /
     * Ledger::syncLedgerTaskOnUpdate），保证版本真实、单调、并发安全。
     * 该迁移是正式启用任务通知的必要前置：未就绪时登记拒绝、处理/扫描/基线报错，
     * 不存在按秒级时间戳降级去重的运行模式（曾验证降级会漏发最后一次变更的通知）。
     */
    public static function ownerVersionColumnExists()
    {
        if (self::$ownerVersionColumn === null) {
            try {
                self::$ownerVersionColumn = in_array('owner_version', (array)Db::name('task')->getTableInfo('', 'fields'), true);
            } catch (\Exception $e) {
                self::$ownerVersionColumn = false;
            }
        }
        return self::$ownerVersionColumn;
    }

    /** 通知功能是否就绪（两条迁移均需部署：owner_version 列 + task_notify_event 表） */
    public static function isReady()
    {
        return self::ownerVersionColumnExists() && self::queueTableExists();
    }

    /** @var bool|null task_notify_event 表存在性（静态缓存） */
    protected static $queueTable = null;

    /**
     * task_notify_event 队列表是否存在（部署 sql/task_notify_event.sql 后为 true）。
     * 与 owner_version 一并作为启用前置：缺任一结构时登记拒绝、处理/扫描/基线
     * 统一报「未就绪」，避免登记与处理口径不一致。
     */
    public static function queueTableExists()
    {
        if (self::$queueTable === null) {
            try {
                // 表不存在时 getTableInfo 抛异常
                $fields = (array)Db::name('task_notify_event')->getTableInfo('', 'fields');
                self::$queueTable = !empty($fields);
            } catch (\Exception $e) {
                self::$queueTable = false;
            }
        }
        return self::$queueTable;
    }

    /** 未就绪统一异常：由后台命令与 HTTP 入口报告（两条迁移缺一即未就绪） */
    protected static function requireReady()
    {
        if (!self::isReady()) {
            throw new \Exception('通知功能未就绪：请先在 CRM 数据库执行 sql/task_owner_version.sql 与 sql/task_notify_event.sql');
        }
    }

    /**
     * 任务当前负责人变更版本（task.owner_version；调用前已通过 requireReady 保证列存在）。
     */
    protected function currentOwnerVersion(array $taskRow)
    {
        return (int)($taskRow['owner_version'] ?? 0);
    }

    /**
     * 负责人变更是否应合并进尚未发出的创建通知（等待期或发送中）。
     * 发送中的变更由 dispatchEvent 发送成功后核对当前负责人并补登记；
     * 失败但仍有重试机会的创建事件最终仍可能发出，同样视为合并期。
     * 已发送/已取消/重试耗尽则不再合并，由调用方登记分配通知。
     *
     * @param int $taskId
     * @return bool
     */
    public function shouldMergeOwnerChange($taskId)
    {
        $taskId = (int)$taskId;
        if ($taskId <= 0) {
            return false;
        }
        try {
            $event = Db::name('task_notify_event')
                ->where('dedup_key', self::EVENT_CREATE . ':' . $taskId)
                ->find();
        } catch (\Exception $e) {
            Log::record('TaskNotifyQueue shouldMergeOwnerChange error: ' . $e->getMessage(), 'notice');
            return false;
        }
        if (!$event) {
            return false;
        }
        if (in_array($event['status'], [self::STATUS_PENDING, self::STATUS_SENDING], true)) {
            return true;
        }
        return $event['status'] === self::STATUS_FAILED && (int)$event['retry_count'] <= self::MAX_RETRY;
    }

    /**
     * 超时扫描：把当前已超期且未登记当前截止版本的任务登记为超时提醒事件。
     * 排除：无截止时间、已完成(status=5)、已删除(ishidden=1)、已归档(is_archive=1)、
     * 工作流辅助状态为 取消/暂缓 的任务；已登记当前 (task_id, stop_time) 版本的任务
     * 在查询中即被排除，limit 只作用于未登记任务，多轮扫描不会停留在固定前 N 条。
     * 查询失败抛出异常，由命令报告失败。
     *
     * @param int $limit
     * @return array [registered => int, scanned => int]
     * @throws \Exception
     */
    public function registerTimeoutEvents($limit = 0)
    {
        self::requireReady();
        $limit = $limit > 0 ? (int)$limit : self::SCAN_LIMIT;
        $now = time();
        $rows = Db::name('task')->alias('t')
            ->join('__TASK_WORKFLOW__ wf', 'wf.task_id = t.task_id', 'LEFT')
            ->join('__TASK_NOTIFY_EVENT__ ev', "ev.task_id = t.task_id AND ev.event_type = '" . self::EVENT_TIMEOUT . "' AND ev.stop_time = t.stop_time", 'LEFT')
            ->where('t.stop_time', '>', 0)
            ->where('t.stop_time', '<', $now)
            ->where('t.status', '<>', 5)
            ->where('t.ishidden', 0)
            ->where('t.is_archive', 0)
            ->where('ev.id', 'null')
            ->where(function ($query) {
                $query->where('wf.aux_status', 'not in', ['取消', '暂缓'])
                    ->whereOr('wf.aux_status', 'null');
            })
            ->field('t.task_id, t.stop_time')
            ->order('t.stop_time asc, t.task_id asc')
            ->limit($limit)
            ->select();

        $registered = 0;
        foreach ($rows as $row) {
            $taskId = (int)$row['task_id'];
            $stopTime = (int)$row['stop_time'];
            if ($taskId <= 0 || $stopTime <= 0) {
                continue;
            }
            if ($this->insertDueEvent(self::EVENT_TIMEOUT, $taskId, $stopTime, self::STATUS_PENDING, $now)) {
                $registered++;
            }
        }
        return ['registered' => $registered, 'scanned' => count($rows)];
    }

    /**
     * 到期前提醒扫描：登记已进入提前一小时窗口且尚未到期的任务。
     * 仅命中 stop_time - BEFORE_DUE_LEAD <= now < stop_time 的任务；
     * 已到/过截止时间的任务不再登记到期前提醒（由超时扫描登记 timeout 事件）。
     * 排除与超时扫描一致：无截止时间、已完成、已删除、已归档、工作流 取消/暂缓；
     * 已登记当前 (task_id, stop_time) 版本 before_due 事件的任务在查询中即被排除。
     * 查询失败抛出异常，由命令报告失败。
     *
     * @param int $limit
     * @return array [registered => int, scanned => int]
     * @throws \Exception
     */
    public function registerBeforeDueEvents($limit = 0)
    {
        self::requireReady();
        $limit = $limit > 0 ? (int)$limit : self::SCAN_LIMIT;
        $now = time();
        $rows = Db::name('task')->alias('t')
            ->join('__TASK_WORKFLOW__ wf', 'wf.task_id = t.task_id', 'LEFT')
            ->join('__TASK_NOTIFY_EVENT__ ev', "ev.task_id = t.task_id AND ev.event_type = '" . self::EVENT_BEFORE_DUE . "' AND ev.stop_time = t.stop_time", 'LEFT')
            ->where('t.stop_time', '>', 0)
            ->where('t.stop_time', '>', $now)
            ->where('t.stop_time', '<=', $now + TaskDueTime::BEFORE_DUE_LEAD)
            ->where('t.status', '<>', 5)
            ->where('t.ishidden', 0)
            ->where('t.is_archive', 0)
            ->where('ev.id', 'null')
            ->where(function ($query) {
                $query->where('wf.aux_status', 'not in', ['取消', '暂缓'])
                    ->whereOr('wf.aux_status', 'null');
            })
            ->field('t.task_id, t.stop_time')
            ->order('t.stop_time asc, t.task_id asc')
            ->limit($limit)
            ->select();

        $registered = 0;
        foreach ($rows as $row) {
            $taskId = (int)$row['task_id'];
            $stopTime = (int)$row['stop_time'];
            if ($taskId <= 0 || $stopTime <= 0) {
                continue;
            }
            // 登记即到期可发：晚于提前点（如 16:00 后）新建/改期的任务在下一轮扫描即提醒
            if ($this->insertDueEvent(self::EVENT_BEFORE_DUE, $taskId, $stopTime, self::STATUS_PENDING, $now, $now)) {
                $registered++;
            }
        }
        return ['registered' => $registered, 'scanned' => count($rows)];
    }

    /**
     * 基线登记：首次启用时把历史超时任务标记为 suppressed（不集中通知积压）。
     * 以调用时刻为固定截止（cutoff），按 task_id 游标分页遍历全部历史范围，
     * 不受单批上限限制；重复执行幂等（唯一键 + 已登记版本在查询中排除）。
     * 查询失败抛出异常，由命令报告失败。
     *
     * @param bool $dryRun
     * @param int  $cutoff 固定启用截止时刻（0 取当前时间）
     * @param int  $batchSize
     * @return array [registered => int, scanned => int, dry_run => bool]
     * @throws \Exception
     */
    public function registerBaseline($dryRun = true, $cutoff = 0, $batchSize = 0)
    {
        self::requireReady();
        $cutoff = $cutoff > 0 ? (int)$cutoff : time();
        $batchSize = $batchSize > 0 ? (int)$batchSize : self::BASELINE_BATCH;
        $registered = 0;
        $scanned = 0;
        $lastId = 0;
        do {
            $rows = Db::name('task')->alias('t')
                ->join('__TASK_WORKFLOW__ wf', 'wf.task_id = t.task_id', 'LEFT')
                ->join('__TASK_NOTIFY_EVENT__ ev', "ev.task_id = t.task_id AND ev.event_type = '" . self::EVENT_TIMEOUT . "' AND ev.stop_time = t.stop_time", 'LEFT')
                ->where('t.stop_time', '>', 0)
                ->where('t.stop_time', '<', $cutoff)
                ->where('t.status', '<>', 5)
                ->where('t.ishidden', 0)
                ->where('t.is_archive', 0)
                ->where('ev.id', 'null')
                ->where(function ($query) {
                    $query->where('wf.aux_status', 'not in', ['取消', '暂缓'])
                        ->whereOr('wf.aux_status', 'null');
                })
                ->where('t.task_id', '>', $lastId)
                ->field('t.task_id, t.stop_time')
                ->order('t.task_id asc')
                ->limit($batchSize)
                ->select();
            foreach ($rows as $row) {
                $taskId = (int)$row['task_id'];
                $stopTime = (int)$row['stop_time'];
                $lastId = max($lastId, $taskId);
                if ($taskId <= 0 || $stopTime <= 0) {
                    continue;
                }
                $scanned++;
                if ($dryRun) {
                    $registered++;
                    continue;
                }
                if ($this->insertDueEvent(self::EVENT_TIMEOUT, $taskId, $stopTime, self::STATUS_SUPPRESSED, time())) {
                    $registered++;
                }
            }
        } while (count($rows) >= $batchSize);
        return ['registered' => $registered, 'scanned' => $scanned, 'dry_run' => $dryRun];
    }

    protected function insertDueEvent($eventType, $taskId, $stopTime, $status, $now, $dueTime = null)
    {
        $row = [
            'dedup_key' => $eventType . ':' . $taskId . ':' . $stopTime,
            'event_type' => $eventType,
            'task_id' => $taskId,
            'stop_time' => $stopTime,
            'operator_user_id' => 0,
            'status' => $status,
            'due_time' => $dueTime === null ? $now : $dueTime,
            'retry_count' => 0,
            'next_attempt_time' => 0,
            'claim_time' => 0,
            'claim_token' => '',
            'sent_user_id' => 0,
            'last_error' => '',
            'sent_time' => 0,
            'create_time' => $now,
            'update_time' => $now
        ];
        try {
            Db::name('task_notify_event')->insert($row);
            return true;
        } catch (\Exception $e) {
            // 唯一键冲突 = 已登记过（或基线已抑制），静默跳过
            return false;
        }
    }

    /**
     * 处理到期事件：回收僵死领取 → 逐条快照 CAS 领取 → 校验 → 发送 → 写回（校验 token）。
     * 查询失败抛出异常，由命令报告失败。
     *
     * @param int $limit
     * @param DingTalkLogic|null $dingTalk 可注入带 mock transport 的实例（测试用）
     * @return array 统计信息
     * @throws \Exception
     */
    public function processDueEvents($limit = 20, DingTalkLogic $dingTalk = null)
    {
        self::requireReady();
        $stats = [
            'recovered' => 0,
            'claimed' => 0,
            'sent' => 0,
            'canceled' => 0,
            'failed' => 0,
            'exhausted' => 0
        ];
        $now = time();
        $dingTalk = $dingTalk ?: new DingTalkLogic();

        // 1. 回收僵死 sending（进程崩溃遗留）。注意：webhook 已成功但未记录成功的场景会重复发送（见部署说明）
        $stats['recovered'] = Db::name('task_notify_event')
            ->where('status', self::STATUS_SENDING)
            ->where('claim_time', '<', $now - self::CLAIM_STALE_SECONDS)
            ->update([
                'status' => self::STATUS_PENDING,
                'claim_time' => 0,
                'claim_token' => '',
                'update_time' => $now,
                'last_error' => '领取超时回收重试'
            ]);

        // 2. 选取到期事件（failed 且重试次数未耗尽：retry_count <= MAX_RETRY，即首次发送 + 最多 3 次重试）
        $rows = Db::name('task_notify_event')
            ->where(function ($query) use ($now) {
                $query->where(function ($q1) use ($now) {
                    $q1->where('status', self::STATUS_PENDING)->where('due_time', '<=', $now);
                })->whereOr(function ($q2) use ($now) {
                    $q2->where('status', self::STATUS_FAILED)
                        ->where('retry_count', '<=', self::MAX_RETRY)
                        ->where('next_attempt_time', '<=', $now);
                });
            })
            ->order('due_time asc, id asc')
            ->limit((int)$limit)
            ->select();

        if (empty($rows)) {
            return $stats;
        }

        foreach ($rows as $event) {
            $token = $this->claimEvent($event, $now);
            if ($token === '') {
                continue;
            }
            $stats['claimed']++;

            $result = $this->dispatchEvent($dingTalk, $event, $token);
            if ($result === true) {
                $stats['sent']++;
            } elseif ($result === false) {
                $stats['canceled']++;
            } else {
                if ((int)$event['retry_count'] + 1 > self::MAX_RETRY) {
                    $stats['exhausted']++;
                } else {
                    $stats['failed']++;
                }
            }
        }
        return $stats;
    }

    /**
     * 快照 CAS 领取：id + 状态 + 重试计数 + 应发/重试时间全部匹配快照才允许领取，
     * 并写入唯一 claim_token；防止 B 进程用旧快照在 A 已失败写回后提前再次领取。
     *
     * @param array $event 读取时的快照
     * @param int $now
     * @return string 领取成功返回 token，失败返回 ''
     */
    public function claimEvent(array $event, $now = 0)
    {
        $now = $now ?: time();
        $token = md5(uniqid('tnq', true));
        $claimed = Db::name('task_notify_event')
            ->where('id', (int)$event['id'])
            ->where('status', $event['status'])
            ->where('retry_count', (int)$event['retry_count'])
            ->where('next_attempt_time', (int)$event['next_attempt_time'])
            ->where('due_time', (int)$event['due_time'])
            ->update([
                'status' => self::STATUS_SENDING,
                'claim_time' => $now,
                'claim_token' => $token,
                'update_time' => $now
            ]);
        return $claimed ? $token : '';
    }

    /**
     * 发送单条事件：发送前重读任务状态、负责人、截止时间、工作流辅助状态。
     *
     * @return bool true=已发送 false=已取消(不发) null=失败(待重试)
     */
    protected function dispatchEvent(DingTalkLogic $dingTalk, array $event, $token)
    {
        $taskId = (int)$event['task_id'];
        $now = time();

        $field = 't.task_id,t.name,t.main_user_id,t.create_user_id,t.status,t.ishidden,t.is_archive,t.stop_time,t.work_id,t.update_time,u.realname as main_user_name';
        if (self::ownerVersionColumnExists()) {
            $field .= ',t.owner_version';
        }
        $task = Db::name('task')
            ->alias('t')
            ->join('__ADMIN_USER__ u', 'u.id = t.main_user_id', 'LEFT')
            ->field($field)
            ->where('t.task_id', $taskId)
            ->find();

        if (!$task || (int)$task['ishidden'] === 1) {
            return $this->markCanceled($event, $token, '任务不存在或已删除');
        }

        if ($event['event_type'] === self::EVENT_CREATE && (int)$task['is_archive'] === 1) {
            return $this->markCanceled($event, $token, '任务已归档');
        }

        if ($event['event_type'] === self::EVENT_TIMEOUT) {
            if ((int)$task['status'] === 5) {
                return $this->markCanceled($event, $token, '任务已完成');
            }
            if ((int)$task['is_archive'] === 1) {
                return $this->markCanceled($event, $token, '任务已归档');
            }
            if ((int)$task['stop_time'] <= 0) {
                return $this->markCanceled($event, $token, '任务已无截止时间');
            }
            if ((int)$task['stop_time'] !== (int)$event['stop_time']) {
                // 延期后不发旧提醒；新截止时间再次超期时由扫描登记新版本事件
                return $this->markCanceled($event, $token, '截止时间已变更，放弃旧提醒');
            }
            // 发送前按最新状态复查工作流辅助状态（与扫描口径一致：取消/暂缓不发）
            try {
                $auxStatus = (string)Db::name('task_workflow')->where('task_id', $taskId)->value('aux_status');
                if (in_array($auxStatus, ['取消', '暂缓'], true)) {
                    return $this->markCanceled($event, $token, '工作流最新状态为' . $auxStatus);
                }
            } catch (\Exception $e) {
                // 工作流表不存在时按任务表状态判断
            }
        }

        if ($event['event_type'] === self::EVENT_BEFORE_DUE) {
            if ((int)$task['status'] === 5) {
                return $this->markCanceled($event, $token, '任务已完成');
            }
            if ((int)$task['is_archive'] === 1) {
                return $this->markCanceled($event, $token, '任务已归档');
            }
            if ((int)$task['stop_time'] <= 0) {
                return $this->markCanceled($event, $token, '任务已无截止时间');
            }
            if ((int)$task['stop_time'] !== (int)$event['stop_time']) {
                // 改期使旧截止版本事件失效；新版本由扫描重新登记
                return $this->markCanceled($event, $token, '截止时间已变更，放弃旧提醒');
            }
            // 发送/重试前窗口校验：已到截止时间不再发到期前提醒（超期提醒由 timeout 事件接管），
            // 服务恢复后过时的 before_due 事件不补发
            if ($now >= (int)$task['stop_time']) {
                return $this->markCanceled($event, $token, '已到截止时间，到期前提醒作废（由超期提醒处理）');
            }
            try {
                $auxStatus = (string)Db::name('task_workflow')->where('task_id', $taskId)->value('aux_status');
                if (in_array($auxStatus, ['取消', '暂缓'], true)) {
                    return $this->markCanceled($event, $token, '工作流最新状态为' . $auxStatus);
                }
            } catch (\Exception $e) {
                // 工作流表不存在时按任务表状态判断
            }
        }

        if ($event['event_type'] === self::EVENT_ASSIGN) {
            // 发送/重试前重读负责人变更版本：已出现更新版本说明该变更被取代，
            // 取消本事件（新变更由新版本事件通知），禁止重试旧负责人的通知
            $currentVersion = $this->currentOwnerVersion($task);
            if ($currentVersion !== (int)$event['stop_time']) {
                return $this->markCanceled($event, $token, '负责人已再次变更（版本' . (int)$event['stop_time'] . '→' . $currentVersion . '），取消旧分配通知');
            }
        }

        // 定向提醒当前负责人；无负责人时以创建人为兜底，不 @所有人
        $recipientId = (int)$task['main_user_id'];
        if ($recipientId <= 0) {
            $recipientId = (int)$task['create_user_id'];
        }
        if ($recipientId <= 0) {
            return $this->markCanceled($event, $token, '无有效接收人（负责人与创建人均为空）');
        }

        if ($event['event_type'] === self::EVENT_TIMEOUT) {
            $eventName = '任务超时提醒';
            $extra = [
                'summary' => '任务超时提醒',
                'status_text' => ((int)$task['status'] === 5) ? '已完成' : '未完成',
                'target_user_ids' => [$recipientId],
                'stop_time_text' => $task['stop_time'] ? date('Y-m-d H:i', (int)$task['stop_time']) : '-',
                'overdue_text' => $task['stop_time'] ? $this->formatDuration($now - (int)$task['stop_time']) : '-'
            ];
        } elseif ($event['event_type'] === self::EVENT_BEFORE_DUE) {
            // 到期前提醒：不显示"已超期"，仅显示距截止时长（非负）
            $eventName = '任务即将到期';
            $extra = [
                'summary' => '任务即将到期提醒',
                'status_text' => ((int)$task['status'] === 5) ? '已完成' : '未完成',
                'target_user_ids' => [$recipientId],
                'stop_time_text' => $task['stop_time'] ? date('Y-m-d H:i', (int)$task['stop_time']) : '-',
                'due_in_text' => $task['stop_time'] ? $this->formatDuration((int)$task['stop_time'] - $now) : '-'
            ];
        } elseif ($event['event_type'] === self::EVENT_ASSIGN) {
            $eventName = '任务负责人变更';
            $extra = [
                'summary' => '任务负责人变更',
                'target_user_ids' => [$recipientId]
            ];
        } else {
            $eventName = '任务创建';
            $extra = [
                'summary' => '任务创建提醒',
                'target_user_ids' => [$recipientId]
            ];
        }

        // webhook 未配置时直接标记失败且不再重试，避免无效重试
        $config = $dingTalk->getTaskNotifyConfig();
        if (empty($config['webhook_url'])) {
            $result = $this->markFailed($event, $token, '未配置钉钉 webhook（dingtalk_task_notify）', true);
            $this->reconcileExhaustedCreate($event);
            return $result;
        }

        // 发送前记录本次实际通知的负责人（供发送后协调与审计）
        Db::name('task_notify_event')
            ->where('id', (int)$event['id'])
            ->where('claim_token', $token)
            ->where('status', self::STATUS_SENDING)
            ->update(['sent_user_id' => $recipientId, 'update_time' => $now]);

        try {
            $ok = $dingTalk->sendTaskNotify($eventName, $taskId, (int)$event['operator_user_id'], $extra);
        } catch (\Exception $e) {
            $result = $this->markFailed($event, $token, '发送异常：' . $e->getMessage());
            $this->reconcileExhaustedCreate($event);
            return $result;
        }
        if (!$ok) {
            $result = $this->markFailed($event, $token, 'webhook 调用失败');
            $this->reconcileExhaustedCreate($event);
            return $result;
        }

        $finalized = Db::name('task_notify_event')
            ->where('id', (int)$event['id'])
            ->where('claim_token', $token)
            ->where('status', self::STATUS_SENDING)
            ->update([
                'status' => self::STATUS_SENT,
                'sent_time' => $now,
                'claim_time' => 0,
                'claim_token' => '',
                'last_error' => '',
                'update_time' => $now
            ]);
        if (!$finalized) {
            // 事件已被僵死回收并由其他进程接管（token 失效），本进程不覆盖其状态
            Log::record('TaskNotifyQueue finalize skipped (token stale): ' . $event['dedup_key'], 'notice');
        }

        // 发送后协调：创建通知发出后负责人已变化 → 补登记当前负责人的分配通知，
        // 避免发送窗口内的变更被合并逻辑吞掉
        if ($event['event_type'] === self::EVENT_CREATE) {
            $ownerField = self::ownerVersionColumnExists() ? 'main_user_id,owner_version,update_time' : 'main_user_id,update_time';
            $taskNow = Db::name('task')->where('task_id', $taskId)->field($ownerField)->find();
            if ($taskNow && (int)$taskNow['main_user_id'] > 0 && (int)$taskNow['main_user_id'] !== $recipientId) {
                $this->registerAssignEvent($taskId, (int)$taskNow['main_user_id'], (int)$event['operator_user_id']);
            }
        }
        return true;
    }

    protected function markCanceled(array $event, $token, $reason)
    {
        Db::name('task_notify_event')
            ->where('id', (int)$event['id'])
            ->where('claim_token', $token)
            ->where('status', self::STATUS_SENDING)
            ->update([
                'status' => self::STATUS_CANCELED,
                'last_error' => $reason,
                'claim_time' => 0,
                'claim_token' => '',
                'update_time' => time()
            ]);
        Log::record('TaskNotifyQueue event canceled: ' . $event['dedup_key'] . ' reason=' . $reason, 'info');
        return false;
    }

    protected function markFailed(array $event, $token, $error, $noRetry = false)
    {
        $now = time();
        $retryCount = (int)$event['retry_count'] + 1;
        if ($noRetry) {
            // 不重试场景直接置为不可再领取（超出重试上限）
            $retryCount = self::MAX_RETRY + 1;
        }
        $finalized = Db::name('task_notify_event')
            ->where('id', (int)$event['id'])
            ->where('claim_token', $token)
            ->where('status', self::STATUS_SENDING)
            ->update([
                'status' => self::STATUS_FAILED,
                'retry_count' => $retryCount,
                'next_attempt_time' => $noRetry ? 0 : $now + 60 * $retryCount,
                'claim_time' => 0,
                'claim_token' => '',
                'last_error' => mb_substr($error, 0, 480, 'UTF-8'),
                'update_time' => $now
            ]);
        if (!$finalized) {
            Log::record('TaskNotifyQueue markFailed skipped (token stale): ' . $event['dedup_key'], 'notice');
        }
        Log::record('TaskNotifyQueue event failed: ' . $event['dedup_key'] . ' error=' . $error, 'error');
        return null;
    }

    /**
     * 创建通知重试耗尽（确定不再发出）时，补登记当前负责人的分配通知，
     * 避免等待期合并进来的负责人变更最终无人收到通知。
     * 协调使用最新数据：重读事件行的 sent_user_id（本次尝试实际接收人）与
     * 任务当前负责人，不使用领取时的旧快照。
     */
    protected function reconcileExhaustedCreate(array $event)
    {
        if ($event['event_type'] !== self::EVENT_CREATE) {
            return;
        }
        if ((int)$event['retry_count'] + 1 <= self::MAX_RETRY) {
            return;
        }
        try {
            $fresh = Db::name('task_notify_event')->where('id', (int)$event['id'])->find();
            $task = Db::name('task')->where('task_id', (int)$event['task_id'])->field('main_user_id')->find();
        } catch (\Exception $e) {
            return;
        }
        if (!$fresh || !$task) {
            return;
        }
        $currentOwner = (int)$task['main_user_id'];
        $lastRecipient = (int)$fresh['sent_user_id'];
        if ($currentOwner > 0 && $currentOwner !== $lastRecipient) {
            $this->registerAssignEvent((int)$event['task_id'], $currentOwner, (int)$event['operator_user_id']);
        }
    }

    protected function formatDuration($seconds)
    {
        $seconds = max(0, (int)$seconds);
        if ($seconds < 3600) {
            return floor($seconds / 60) . '分钟';
        }
        if ($seconds < 86400) {
            return floor($seconds / 3600) . '小时';
        }
        return floor($seconds / 86400) . '天';
    }
}
