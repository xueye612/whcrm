<?php
/**
 * 任务钉钉通知队列行为测试（一次性测试库 + mock webhook transport）。
 *
 * 强制隔离：必须通过 CRM_TEST_DB_NAME 显式指定一次性测试库（可用
 * `php tests/create_notify_test_db.php` 创建），且库内必须存在一次性标识
 * 5kcrm_glm_test_marker；否则拒绝运行（含误指业务库）。
 * 全部夹具（含 crm_config 改写）在事务内创建并回滚；回滚后断言无残留。
 *
 * 就绪门槛：未部署 task.owner_version（sql/task_owner_version.sql）时，
 * 验证登记拒绝与处理报错（通知功能按设计未启用）后以 gated 结果退出。
 *
 * 覆盖（就绪后）：
 *   - 创建事件登记幂等；事务回滚不登记；
 *   - 等待期换负责人合并（只通知最终负责人）；
 *   - 发送后/发送中换负责人 → 分配事件补发/发送后协调补登记；
 *   - 真实入口（Task::updateDetTask）同秒 B→C→B 快速连转逐次通知；
 *   - 同负责人重复提交（B→B）不递增版本、不登记、仅 1 次通知；
 *   - 台账同步入口（Ledger::syncLedgerTaskOnUpdate）换负责人按相同规则
 *     登记分配通知（等待期合并；已发出后按新版本登记并送达）；
 *   - 同一变更版本重复登记在 pending/failed(可重试)/failed(耗尽)/sent 幂等；
 *   - 分配事件发送/重试前发现更新版本 → 取消旧通知；
 *   - 快照 CAS：旧快照不能领取；写回校验 claim_token；
 *   - 失败重试 1+3 次尝试后耗尽；重试成功路径；耗尽窗口回转补登记；
 *   - 超时扫描：排除/去重/版本变更/登记后状态变化发送前复查/分批不遗漏；
 *   - 基线：固定截止、截止前全量抑制、截止后新增仍提醒；
 *   - webhook 应答严格校验。
 */

define('APP_PATH', dirname(__DIR__) . '/application/');
define('CONF_PATH', dirname(__DIR__) . '/config/');
define('RUNTIME_PATH', dirname(__DIR__) . '/runtime/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\Loader::addNamespace('app', APP_PATH);
require THINK_PATH . 'helper.php';
require APP_PATH . 'common.php';

// 强制一次性测试库：未显式指定即拒绝运行
$testDb = getenv('CRM_TEST_DB_NAME');
if (!$testDb) {
    fwrite(STDERR, "SKIP: 未设置 CRM_TEST_DB_NAME。请先用 `php tests/create_notify_test_db.php crm_notify_test` 创建一次性测试库，再以 CRM_TEST_DB_NAME=crm_notify_test 运行本测试；禁止在业务库执行写入/扫描测试。\n");
    exit(2);
}

\think\Config::set([
    'type' => 'mysql',
    'hostname' => getenv('CRM_TEST_DB_HOST') ?: '127.0.0.1',
    'database' => $testDb,
    'username' => getenv('CRM_TEST_DB_USER') ?: 'root',
    'password' => getenv('CRM_TEST_DB_PASS') ?: 'root',
    'hostport' => getenv('CRM_TEST_DB_PORT') ?: '3306',
    'charset' => 'utf8', 'prefix' => '5kcrm_',
], 'database');

use think\Db;

$checks = 0;
function nCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

restore_error_handler();

// 一次性库标识校验：无标识（含误指业务库）即拒绝写入
try {
    $markerVerified = Db::name('glm_test_marker')->where('id', 1)->value('marker') === 'disposable-test-db';
} catch (\Throwable $e) {
    $markerVerified = false;
}
if (!$markerVerified) {
    fwrite(STDERR, "SKIP: 目标库 {$testDb} 缺少一次性测试标识（5kcrm_glm_test_marker），拒绝在业务库或未知库执行写入测试。\n");
    exit(2);
}

$queue = new \app\work\logic\TaskNotifyQueue();
$dingTalk = new \app\admin\logic\DingTalkLogic();

// ===== 就绪门槛：未部署 owner_version 时通知功能按设计未启用 =====
if (!\app\work\logic\TaskNotifyQueue::ownerVersionColumnExists()) {
    nCheck($queue->registerCreateEvent(999999, 1) === false, 'gate: 未就绪时创建登记被拒绝');
    nCheck($queue->registerAssignEvent(999999, 1, 1) === false, 'gate: 未就绪时分配登记被拒绝');
    $threw = false;
    try {
        $queue->processDueEvents(1);
    } catch (\Exception $e) {
        $threw = strpos($e->getMessage(), '未就绪') !== false;
    }
    nCheck($threw, 'gate: 未就绪时处理报错（含 sql/task_owner_version.sql 提示）');
    fwrite(STDOUT, "TaskNotifyQueue behavior test gated (not-ready verified, $checks assertions, db={$testDb})\n");
    exit(0);
}

// ===== mock transport：记录调用，可切换失败模式与发送中副作用 =====
$transportCalls = [];
$transportFail = false;
$transportSideEffect = null;
$dingTalk->setTransport(function ($url, $body) use (&$transportCalls, &$transportFail, &$transportSideEffect) {
    $ok = !$transportFail;
    $data = ['url' => $url, 'body' => json_decode($body, true), 'ok' => $ok];
    $transportCalls[] = $data;
    if ($transportSideEffect) {
        call_user_func($transportSideEffect, $data);
    }
    if ($transportFail) {
        return [502, '<html>Bad Gateway</html>'];
    }
    return [200, '{"errcode":0,"errmsg":"ok"}'];
});

$marker = 'TNQ-' . time() . '-' . rand(1000, 9999);
$mkUser = function ($suffix) use ($marker) {
    return (int)Db::name('admin_user')->insertGetId([
        'username' => $marker . '-' . $suffix,
        'password' => 'x', 'salt' => 'x',
        'realname' => '用户' . $suffix . rand(100, 999),
        'status' => 1, 'type' => 1, 'create_time' => time(),
    ]);
};
$mkTask = function ($mainUser, $stopTime = 0, $status = 1, $ishidden = 0, $isArchive = 0, $nameSuffix = 'T') use ($marker) {
    return (int)Db::name('task')->insertGetId([
        'name' => $marker . '-' . $nameSuffix,
        'create_user_id' => $mainUser,
        'main_user_id' => $mainUser,
        'create_time' => time(),
        'update_time' => time(),
        'status' => $status,
        'ishidden' => $ishidden,
        'is_archive' => $isArchive,
        'stop_time' => $stopTime,
    ]);
};
// 真实负责人变更入口：走 Task::updateDetTask（生产路径，owner_version 同语句原子递增）
$changeOwner = function ($taskId, $newOwner, $operator) {
    $taskModel = new \app\work\model\Task();
    $res = $taskModel->updateDetTask([
        'task_id' => $taskId,
        'type' => 'main_user_id',
        'main_user_id' => $newOwner,
        'create_user_id' => $operator,
        'work_id' => 0,
        'pid' => 0,
        'owner_user_id' => ',' . $newOwner . ',',
    ]);
    if (!$res) {
        throw new RuntimeException('updateDetTask failed: ' . $taskModel->getError());
    }
};
// 真实台账同步入口：反射调用 protected syncLedgerTaskOnUpdate
$ledgerSyncOwner = function ($ledgerId, $taskId, $newOwner, $operator, $oldStatus = '处理中') {
    // CLI 下 model() 按当前模块解析类名，先固定为 ledger 模块
    \think\Request::instance()->module('ledger');
    $ref = new ReflectionClass(\app\ledger\controller\Ledger::class);
    $controller = $ref->newInstanceWithoutConstructor();
    $method = $ref->getMethod('syncLedgerTaskOnUpdate');
    $method->setAccessible(true);
    $method->invoke($controller, $ledgerId, [
        'customer_id' => 0,
        'status' => $oldStatus,
        'title' => $marker . '-台账',
        'description' => '',
    ], [
        'handler_user_id' => 1,
    ], [
        'task_id' => $taskId,
        'handler_user_id' => $newOwner,
        'status' => $oldStatus,
        'title' => $marker . '-台账',
        'description' => '',
    ], ['id' => $operator]);
};
$evRow = function ($dedupKey) {
    return Db::name('task_notify_event')->where('dedup_key', $dedupKey)->find();
};
$forceDue = function ($dedupKey) {
    Db::name('task_notify_event')->where('dedup_key', $dedupKey)
        ->update(['due_time' => time() - 1, 'next_attempt_time' => 0]);
};
$callsFor = function ($taskName, $okOnly = true) use (&$transportCalls) {
    $out = [];
    foreach ($transportCalls as $c) {
        if ($okOnly && empty($c['ok'])) {
            continue;
        }
        $text = isset($c['body']['markdown']['text']) ? $c['body']['markdown']['text'] : '';
        if (strpos($text, $taskName) !== false) {
            $out[] = $c;
        }
    }
    return $out;
};
$scanUntil = function ($dedupKey, $guard = 20) use ($queue) {
    $rounds = 0;
    while ($rounds < $guard) {
        $queue->registerTimeoutEvents(100);
        $row = Db::name('task_notify_event')->where('dedup_key', $dedupKey)->find();
        if ($row) {
            return $row;
        }
        $rounds++;
    }
    return null;
};
$assignEventsFor = function ($taskId) {
    return Db::name('task_notify_event')
        ->where('dedup_key', 'like', 'assign:' . $taskId . ':%')
        ->order('id asc')
        ->select();
};

// ===== 阶段 0：事务回滚不登记（独立真实事务，先于主夹具事务执行）=====
{
    Db::startTrans();
    try {
        $u = (int)Db::name('admin_user')->insertGetId([
            'username' => $marker . '-rb', 'password' => 'x', 'salt' => 'x',
            'realname' => '回滚', 'status' => 1, 'type' => 1, 'create_time' => time(),
        ]);
        $t = (int)Db::name('task')->insertGetId([
            'name' => $marker . '-RB', 'create_user_id' => $u, 'main_user_id' => $u,
            'create_time' => time(), 'update_time' => time(),
        ]);
        nCheck($queue->registerCreateEvent($t, $u) === true, 'rollback: 事务内登记成功');
        nCheck((int)Db::name('task_notify_event')->where('dedup_key', 'create:' . $t)->count() === 1, 'rollback: 事务内事件可见');
        throw new Exception('simulate business failure');
    } catch (Exception $e) {
        Db::rollback();
    }
    $leftTask = (int)Db::name('task')->where('name', $marker . '-RB')->count();
    $leftEvent = (int)Db::name('task_notify_event')->alias('e')->join('__TASK__ t', 't.task_id = e.task_id')->where('t.name', $marker . '-RB')->count();
    nCheck($leftTask === 0 && $leftEvent === 0, 'rollback: 事务回滚后任务与事件均不存在');
}

// ===== 主夹具事务（用户与配置改写全部在事务内）=====
$configSnapshot = Db::name('crm_config')->where(['name' => 'dingtalk_task_notify'])->find();
$mockConfigValue = json_encode(['webhook_url' => 'http://test.mock/webhook', 'secret' => '']);

Db::startTrans();
try {
    $userA = $mkUser('A');
    $userB = $mkUser('B');
    $userC = $mkUser('C');
    $userD = $mkUser('D');
    $ledgerId = (int)Db::name('customer_ledger')->insertGetId([
        'customer_id' => 0,
        'title' => $marker . '-台账',
        'description' => '',
        'status' => '处理中',
        'handler_user_id' => $userA,
        'register_user_id' => $userA,
        'create_time' => time(),
        'update_time' => time(),
    ]);

    if ($configSnapshot) {
        Db::name('crm_config')->where(['name' => 'dingtalk_task_notify'])->update(['value' => $mockConfigValue]);
    } else {
        Db::name('crm_config')->insert(['name' => 'dingtalk_task_notify', 'value' => $mockConfigValue]);
    }

    // ===== 1. 创建事件登记幂等 =====
    $t1 = $mkTask($userA, 0, 1, 0, 0, 'DEDUP');
    nCheck($queue->registerCreateEvent($t1, $userA) === true, 'dedup: 首次登记成功');
    nCheck($queue->registerCreateEvent($t1, $userA) === false, 'dedup: 重复登记被唯一键拒绝');
    nCheck((int)Db::name('task_notify_event')->where('dedup_key', 'create:' . $t1)->count() === 1, 'dedup: 仅一条事件');
    nCheck((int)Db::name('task_notify_event')->where('dedup_key', 'create:' . $t1)->value('due_time') > time(), 'dedup: due_time 为未来时间（60 秒延迟）');

    // ===== 2. 等待期换负责人合并：只通知最终负责人 =====
    $t2 = $mkTask($userA, 0, 1, 0, 0, 'MERGE');
    $queue->registerCreateEvent($t2, $userA);
    $changeOwner($t2, $userB, $userA);
    $changeOwner($t2, $userC, $userA);
    nCheck($queue->shouldMergeOwnerChange($t2) === true, 'merge: 等待期变更判定为合并');
    $forceDue('create:' . $t2);
    $queue->processDueEvents(100, $dingTalk);
    $ev = $evRow('create:' . $t2);
    nCheck($ev['status'] === 'sent', 'merge: 创建事件已发送');
    nCheck((int)$ev['sent_user_id'] === $userC, 'merge: 实际通知最终负责人 C');
    $calls = $callsFor($marker . '-MERGE');
    nCheck(count($calls) === 1, 'merge: 恰好一次创建通知');
    nCheck(strpos($calls[0]['body']['markdown']['title'], '任务创建') !== false, 'merge: 通知为任务创建类型');
    nCheck(count($assignEventsFor($t2)) === 0, 'merge: 等待期变更未产生分配通知');

    // ===== 3. 真实入口同秒 B→C→B 快速连转：每次真实变更一条通知 =====
    $t3 = $mkTask($userA, 0, 1, 0, 0, 'BCB');
    $queue->registerCreateEvent($t3, $userA);
    $forceDue('create:' . $t3);
    $queue->processDueEvents(100, $dingTalk);
    nCheck($evRow('create:' . $t3)['status'] === 'sent', 'bcb: 创建通知已发出');
    nCheck($queue->shouldMergeOwnerChange($t3) === false, 'bcb: 已发出后不再合并');
    // 三次真实转派在同一秒内完成（不人为干预时间戳），每次变更登记后立即处理发送
    $changeOwner($t3, $userB, $userA);
    $queue->processDueEvents(100, $dingTalk);
    $changeOwner($t3, $userC, $userA);
    $queue->processDueEvents(100, $dingTalk);
    $changeOwner($t3, $userB, $userA);
    $queue->processDueEvents(100, $dingTalk);
    $events3 = $assignEventsFor($t3);
    $versions = array_unique(array_map(function ($e) { return (int)$e['stop_time']; }, $events3));
    nCheck(count($events3) === 3 && count($versions) === 3, 'bcb: 三次真实变更登记三条互不相同版本事件（同秒不合并）');
    $sentEvents3 = array_filter($events3, function ($e) { return $e['status'] === 'sent'; });
    nCheck(count($sentEvents3) === 3, 'bcb: 同秒 B→C→B 三次变更均收到通知（预期 3 条，含 B 两次）');
    $sentToB = 0;
    $sentToC = 0;
    foreach ($sentEvents3 as $e3) {
        if ((int)$e3['sent_user_id'] === $userB) $sentToB++;
        if ((int)$e3['sent_user_id'] === $userC) $sentToC++;
    }
    nCheck($sentToB === 2 && $sentToC === 1, 'bcb: B 收到 2 次、C 收到 1 次分配通知');

    // ===== 3b. 同负责人重复提交（B→B）：不递增版本、不登记、仅一次通知 =====
    $t3b = $mkTask($userA, 0, 1, 0, 0, 'NOOP');
    $queue->registerCreateEvent($t3b, $userA);
    $forceDue('create:' . $t3b);
    $queue->processDueEvents(100, $dingTalk);
    nCheck($evRow('create:' . $t3b)['status'] === 'sent', 'noop: 创建通知已发出');
    $changeOwner($t3b, $userB, $userA);   // 真实变更 A→B
    $queue->processDueEvents(100, $dingTalk);
    $verBefore = (int)Db::name('task')->where('task_id', $t3b)->value('owner_version');
    $changeOwner($t3b, $userB, $userA);   // 同负责人重复提交（真实入口）
    $verAfter = (int)Db::name('task')->where('task_id', $t3b)->value('owner_version');
    nCheck($verBefore === $verAfter, 'noop: 同负责人提交不递增变更版本');
    nCheck(count($assignEventsFor($t3b)) === 1, 'noop: 同负责人提交不登记新分配事件');
    $queue->processDueEvents(100, $dingTalk);
    $noopCalls = array_filter($callsFor($marker . '-NOOP'), function ($c) {
        return strpos($c['body']['markdown']['title'], '负责人变更') !== false;
    });
    nCheck(count($noopCalls) === 1, 'noop: 两次提交仅 1 次分配通知（仅一次真实变更）');

    // ===== 3c. 台账同步入口换负责人：相同通知登记规则 =====
    $t3c = $mkTask($userA, 0, 1, 0, 0, 'LSYNC');
    $queue->registerCreateEvent($t3c, $userA);
    $forceDue('create:' . $t3c);
    $queue->processDueEvents(100, $dingTalk);
    nCheck($evRow('create:' . $t3c)['status'] === 'sent', 'lsync: 创建通知已发出');
    // 任务先转给 B（真实任务入口），再由台账同步把处理人改为 C
    $changeOwner($t3c, $userB, $userA);
    $queue->processDueEvents(100, $dingTalk);
    nCheck(count($assignEventsFor($t3c)) === 1, 'lsync: 任务入口 B 接手登记 1 条');
    $ledgerSyncOwner($ledgerId, $t3c, $userC, $userA);
    $events3c = $assignEventsFor($t3c);
    nCheck(count($events3c) === 2, 'lsync: 台账同步换负责人按新版本登记分配事件');
    $queue->processDueEvents(100, $dingTalk);
    $sent3c = array_filter($assignEventsFor($t3c), function ($e) { return $e['status'] === 'sent'; });
    $sentToC3c = 0;
    foreach ($sent3c as $e3c) {
        if ((int)$e3c['sent_user_id'] === $userC) $sentToC3c++;
    }
    nCheck($sentToC3c === 1, 'lsync: C 通过台账同步入口收到分配通知（不再 0 通知）');
    // 台账同步在等待期内变更：合并进创建通知，不产生分配事件
    $t3d = $mkTask($userA, 0, 1, 0, 0, 'LSYNC2');
    $queue->registerCreateEvent($t3d, $userA); // 未发送（等待期）
    $ledgerSyncOwner($ledgerId, $t3d, $userC, $userA);
    nCheck(count($assignEventsFor($t3d)) === 0, 'lsync-wait: 等待期台账同步变更合并进创建通知');
    nCheck($queue->shouldMergeOwnerChange($t3d) === true, 'lsync-wait: 创建事件仍在合并期');
    $forceDue('create:' . $t3d);
    $queue->processDueEvents(100, $dingTalk);
    nCheck((int)$evRow('create:' . $t3d)['sent_user_id'] === $userC, 'lsync-wait: 创建通知发给台账同步后的最终负责人 C');
    $queue->processDueEvents(100, $dingTalk); // 清空本节 pending

    // ===== 4. 同一变更版本重复登记：任意状态幂等，不绕过重试、不重复通知 =====
    $t4 = $mkTask($userA, 0, 1, 0, 0, 'IDEM');
    $queue->registerCreateEvent($t4, $userA);
    $forceDue('create:' . $t4);
    $queue->processDueEvents(100, $dingTalk);
    nCheck($evRow('create:' . $t4)['status'] === 'sent', 'idem: 创建通知已发出');
    $changeOwner($t4, $userB, $userA); // 版本 v1 事件
    nCheck(count($assignEventsFor($t4)) === 1, 'idem: 登记一条 v1 事件');
    // pending 状态重复登记 → 幂等
    $queue->registerAssignEvent($t4, $userB, $userA);
    nCheck(count($assignEventsFor($t4)) === 1, 'idem: pending 状态同版本重复登记不新建');
    // 首次发送失败（可重试 failed）→ 同版本重复登记 → 幂等且不重置重试
    $transportFail = true;
    $queue->processDueEvents(100, $dingTalk);
    $ev4 = current($assignEventsFor($t4));
    nCheck($ev4['status'] === 'failed' && (int)$ev4['retry_count'] === 1, 'idem: 首次发送失败 rc=1');
    $queue->registerAssignEvent($t4, $userB, $userA);
    $after = current($assignEventsFor($t4));
    nCheck(count($assignEventsFor($t4)) === 1 && (int)$after['retry_count'] === 1, 'idem: failed(可重试) 同版本登记不新建不重置');
    // 恢复传输 → 恰好一条通知
    $transportFail = false;
    Db::name('task_notify_event')->where('id', $ev4['id'])->update(['next_attempt_time' => 0]);
    $queue->processDueEvents(100, $dingTalk);
    $ev4 = current($assignEventsFor($t4));
    nCheck($ev4['status'] === 'sent', 'idem: 恢复后原事件发送成功');
    nCheck(count($callsFor($marker . '-IDEM')) === 2, 'idem: 该任务仅创建+分配两条通知（无重复分配）');
    // sent 后同版本重复登记 → 幂等；真正再次接手（新版本）→ 新事件
    $queue->registerAssignEvent($t4, $userB, $userA);
    nCheck(count($assignEventsFor($t4)) === 1, 'idem: sent 后同版本登记幂等');
    $changeOwner($t4, $userC, $userA);
    nCheck(count($assignEventsFor($t4)) === 2, 'idem: 真正再次接手（新版本）产生新事件');
    $queue->processDueEvents(100, $dingTalk); // 清空本节 pending，避免影响后续小节的批处理边界

    // ===== 5. 耗尽后同版本登记不绕过重试上限；再次接手产生新事件 =====
    $t5 = $mkTask($userA, 0, 1, 0, 0, 'EX-IDEM');
    $queue->registerCreateEvent($t5, $userA);
    $forceDue('create:' . $t5);
    $queue->processDueEvents(100, $dingTalk);
    $transportFail = true;
    $changeOwner($t5, $userB, $userA); // v1
    $loopGuard = 0;
    while ($loopGuard++ < 10) {
        $queue->processDueEvents(100, $dingTalk);
        $ev5 = current($assignEventsFor($t5));
        if ($ev5['status'] === 'failed' && (int)$ev5['retry_count'] >= 4) {
            break;
        }
        Db::name('task_notify_event')->where('id', $ev5['id'])->update(['next_attempt_time' => 0]);
    }
    $ev5 = current($assignEventsFor($t5));
    nCheck($ev5['status'] === 'failed' && (int)$ev5['retry_count'] === 4, 'ex-idem: v1 事件 4 次尝试后耗尽');
    $queue->registerAssignEvent($t5, $userB, $userA); // 同版本登记
    nCheck(count($assignEventsFor($t5)) === 1 && current($assignEventsFor($t5))['retry_count'] === 4, 'ex-idem: 耗尽后同版本登记不新建不绕过上限');
    $transportFail = false;
    Db::name('task_notify_event')->where('id', $ev5['id'])->update(['next_attempt_time' => 0]);
    $queue->processDueEvents(100, $dingTalk);
    nCheck(current($assignEventsFor($t5))['status'] === 'failed', 'ex-idem: 耗尽事件不再发送');
    $changeOwner($t5, $userD, $userA); // 新版本
    nCheck(count($assignEventsFor($t5)) === 2, 'ex-idem: 耗尽后再次接手（新版本）产生新事件');
    $queue->processDueEvents(100, $dingTalk);
    $v2Ev = Db::name('task_notify_event')->where('dedup_key', 'like', 'assign:' . $t5 . ':%')->where('status', 'sent')->select();
    nCheck(count($v2Ev) === 1 && (int)$v2Ev[0]['sent_user_id'] === $userD, 'ex-idem: 新版本通知发送给新负责人 D');

    // ===== 6. 分配事件等待重试期间负责人再变：取消，不重试旧负责人 =====
    $t6 = $mkTask($userA, 0, 1, 0, 0, 'STALE-ASSIGN');
    $changeOwner($t6, $userB, $userA); // 真实变更 A→B（v1 事件）
    $ev6 = current($assignEventsFor($t6));
    nCheck($ev6 !== false, 'stale-assign: v1 事件已登记');
    $forceDue($ev6['dedup_key']);
    $changeOwner($t6, $userD, $userA); // v2：等待期间又换人
    $queue->processDueEvents(100, $dingTalk);
    nCheck(current($assignEventsFor($t6))['status'] === 'canceled', 'stale-assign: 负责人再变（版本更新）后取消旧分配通知');

    // ===== 7. 快照 CAS 与 claim_token 写回校验 =====
    $t7 = $mkTask($userA, 0, 1, 0, 0, 'CAS');
    $queue->registerCreateEvent($t7, $userA);
    $snapshot = $evRow('create:' . $t7);
    $token1 = $queue->claimEvent($snapshot);
    nCheck($token1 !== '', 'cas: 新鲜快照领取成功');
    Db::name('task_notify_event')->where('id', $snapshot['id'])->update([
        'status' => 'failed', 'retry_count' => 1, 'next_attempt_time' => 0, 'claim_token' => '', 'claim_time' => 0,
    ]);
    nCheck($queue->claimEvent($snapshot) === '', 'cas: 旧快照（retry_count=0）不能再次领取');
    $fresh = $evRow('create:' . $t7);
    $token2 = $queue->claimEvent($fresh);
    nCheck($token2 !== '' && $token2 !== $token1, 'cas: 刷新快照可领取且 token 轮换');
    $staleWrite = Db::name('task_notify_event')->where('id', $snapshot['id'])->where('claim_token', $token1)->where('status', 'sending')->update(['status' => 'sent']);
    nCheck((int)$staleWrite === 0 && $evRow('create:' . $t7)['status'] === 'sending', 'cas: 旧 token 写回被拒绝');
    $okWrite = Db::name('task_notify_event')->where('id', $snapshot['id'])->where('claim_token', $token2)->where('status', 'sending')->update(['status' => 'sent', 'claim_token' => '']);
    nCheck((int)$okWrite === 1, 'cas: 持有 token 可写回');

    // ===== 8. 失败重试与耗尽（1 次初始 + 3 次重试 = 4 次尝试）=====
    $t8 = $mkTask($userA, 0, 1, 0, 0, 'RETRY');
    $queue->registerCreateEvent($t8, $userA);
    $forceDue('create:' . $t8);
    $transportFail = true;
    $attempt = 0;
    while ($attempt < 10) {
        $queue->processDueEvents(100, $dingTalk);
        $ev8 = $evRow('create:' . $t8);
        if ($ev8['status'] === 'failed' && (int)$ev8['retry_count'] >= 4) {
            break;
        }
        Db::name('task_notify_event')->where('dedup_key', 'create:' . $t8)->update(['next_attempt_time' => 0]);
        $attempt++;
    }
    $ev8 = $evRow('create:' . $t8);
    nCheck($ev8['status'] === 'failed' && (int)$ev8['retry_count'] === 4, 'retry: 4 次尝试（初始+3 重试）后耗尽');
    nCheck(count($callsFor($marker . '-RETRY', false)) === 4, 'retry: 恰好 4 次发送尝试');
    Db::name('task_notify_event')->where('dedup_key', 'create:' . $t8)->update(['next_attempt_time' => 0]);
    $beforeCalls = count($callsFor($marker . '-RETRY', false));
    $queue->processDueEvents(100, $dingTalk);
    nCheck(count($callsFor($marker . '-RETRY', false)) === $beforeCalls, 'retry: 耗尽后不再发送');
    $transportFail = false;
    Db::name('task_notify_event')->where('dedup_key', 'create:' . $t8)->update(['next_attempt_time' => 0, 'retry_count' => 3]);
    $queue->processDueEvents(100, $dingTalk);
    nCheck($evRow('create:' . $t8)['status'] === 'sent', 'retry: 重试成功后标记 sent');

    // ===== 9. 耗尽窗口负责人回转：按最新接收人与当前负责人协调补登记 =====
    $t9 = $mkTask($userA, 0, 1, 0, 0, 'EX-RETURN');
    $queue->registerCreateEvent($t9, $userA);
    $forceDue('create:' . $t9);
    $transportFail = true;
    for ($i = 0; $i < 3; $i++) {
        $queue->processDueEvents(100, $dingTalk);
        Db::name('task_notify_event')->where('dedup_key', 'create:' . $t9)->update(['next_attempt_time' => 0]);
    }
    $ev9 = $evRow('create:' . $t9);
    nCheck($ev9['status'] === 'failed' && (int)$ev9['retry_count'] === 3 && (int)$ev9['sent_user_id'] === $userA, 'ex-return: 前 3 次失败接收人均为 A');
    // 第 4 次（最后一次）尝试：负责人已改为 B；发送期间又改回 A 且发送失败
    $changeOwner($t9, $userB, $userA);
    $transportSideEffect = function () use ($t9, $userA) {
        $taskModel = new \app\work\model\Task();
        $taskModel->updateDetTask([
            'task_id' => $t9,
            'type' => 'main_user_id',
            'main_user_id' => $userA,
            'create_user_id' => $userA,
            'work_id' => 0,
            'pid' => 0,
            'owner_user_id' => ',' . $userA . ',',
        ]);
    };
    $queue->processDueEvents(100, $dingTalk); // 耗尽并触发协调
    $transportSideEffect = null;
    $ev9 = $evRow('create:' . $t9);
    nCheck($ev9['status'] === 'failed' && (int)$ev9['retry_count'] === 4, 'ex-return: 第 4 次尝试后耗尽');
    nCheck((int)$ev9['sent_user_id'] === $userB, 'ex-return: 最后一次尝试实际接收人为 B（最新快照）');
    $assign9 = $assignEventsFor($t9);
    nCheck(count($assign9) === 1, 'ex-return: 耗尽后按当前负责人 A 补登记分配事件');
    $transportFail = false;
    $queue->processDueEvents(100, $dingTalk);
    $assign9 = $assignEventsFor($t9);
    nCheck($assign9[0]['status'] === 'sent' && (int)$assign9[0]['sent_user_id'] === $userA, 'ex-return: 补登记通知发送给 A');

    // ===== 10. 发送中换负责人：发送后协调补登记，不漏发 =====
    $t10 = $mkTask($userA, 0, 1, 0, 0, 'MIDSEND');
    $queue->registerCreateEvent($t10, $userA);
    $forceDue('create:' . $t10);
    $transportSideEffect = function () use ($t10, $userC, $userA) {
        // webhook 已发出、本地未标记 sent 前负责人被改为 C（真实入口）
        $taskModel = new \app\work\model\Task();
        $taskModel->updateDetTask([
            'task_id' => $t10,
            'type' => 'main_user_id',
            'main_user_id' => $userC,
            'create_user_id' => $userA,
            'work_id' => 0,
            'pid' => 0,
            'owner_user_id' => ',' . $userC . ',',
        ]);
    };
    $queue->processDueEvents(100, $dingTalk);
    $transportSideEffect = null;
    $rowCreate10 = $evRow('create:' . $t10);
    nCheck($rowCreate10['status'] === 'sent', 'mid-send: 创建事件标记 sent');
    $reconcile = $assignEventsFor($t10);
    nCheck(count($reconcile) === 1 && $reconcile[0]['status'] === 'pending', 'mid-send: 发送后协调补登记 C 的分配事件');
    $queue->processDueEvents(100, $dingTalk);
    $reconcile = $assignEventsFor($t10);
    nCheck($reconcile[0]['status'] === 'sent' && (int)$reconcile[0]['sent_user_id'] === $userC, 'mid-send: 分配通知补发给 C');

    // ===== 11. 超时扫描：排除、去重、版本变更、登记后状态变化、limit 分批不遗漏 =====
    $now = time();
    $scanIds = [];
    for ($i = 0; $i < 250; $i++) {
        $scanIds[] = $mkTask($userA, 1, 1, 0, 0, 'SCAN' . $i);
    }
    $exDone = $mkTask($userA, 1, 5, 0, 0, 'EX-DONE');
    $exHidden = $mkTask($userA, 1, 1, 1, 0, 'EX-HIDDEN');
    $exArch = $mkTask($userA, 1, 1, 0, 1, 'EX-ARCH');
    $exNoStop = $mkTask($userA, 0, 1, 0, 0, 'EX-NOSTOP');
    $exFuture = $mkTask($userA, $now + 86400, 1, 0, 0, 'EX-FUTURE');
    $exCancel = $mkTask($userA, 1, 1, 0, 0, 'EX-CANCEL');
    Db::name('task_workflow')->insert(['task_id' => $exCancel, 'main_status' => '处理中', 'aux_status' => '取消', 'version' => 1, 'update_time' => $now]);
    $exSuspend = $mkTask($userA, 1, 1, 0, 0, 'EX-SUSPEND');
    Db::name('task_workflow')->insert(['task_id' => $exSuspend, 'main_status' => '处理中', 'aux_status' => '暂缓', 'version' => 1, 'update_time' => $now]);

    $ourTimeoutCount = function () use ($scanIds) {
        return (int)Db::name('task_notify_event')->where('event_type', 'timeout')->where('task_id', 'in', $scanIds)->count();
    };
    $rounds = 0;
    while ($ourTimeoutCount() < 250 && $rounds < 10) {
        $queue->registerTimeoutEvents(100);
        $rounds++;
    }
    nCheck($ourTimeoutCount() === 250, 'scan: limit=100 多轮扫描 250 条全部登记（无固定前 N 占位）');
    $queue->registerTimeoutEvents(100);
    nCheck($ourTimeoutCount() === 250, 'scan: 已登记版本不再重复登记');
    $dupRows = Db::name('task_notify_event')->field('task_id, COUNT(*) c')->where('event_type', 'timeout')->where('task_id', 'in', $scanIds)->group('task_id')->having('c > 1')->select();
    nCheck(empty($dupRows), 'scan: 每个任务仅一个当前版本事件');
    foreach ([$exDone, $exHidden, $exArch, $exNoStop, $exFuture, $exCancel, $exSuspend] as $exId) {
        nCheck((int)Db::name('task_notify_event')->where('task_id', $exId)->where('event_type', 'timeout')->count() === 0, 'scan: 排除样本未登记 task=' . $exId);
    }

    // 登记后状态变化：辅助状态改取消/完成 → 发送前复查拦截
    $tAux = $mkTask($userA, 1, 1, 0, 0, 'POST-CANCEL');
    $auxEv = $scanUntil('timeout:' . $tAux . ':1');
    nCheck($auxEv && $auxEv['status'] === 'pending', 'post-cancel: 超时事件已登记');
    Db::name('task_workflow')->insert(['task_id' => $tAux, 'main_status' => '处理中', 'aux_status' => '取消', 'version' => 1, 'update_time' => time()]);
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('timeout:' . $tAux . ':1')['status'] === 'canceled', 'post-cancel: 登记后改取消，发送前复查拦截');
    nCheck(count($callsFor($marker . '-POST-CANCEL', false)) === 0, 'post-cancel: 未发送超时消息');
    $tDone = $mkTask($userA, 1, 1, 0, 0, 'POST-DONE');
    $doneEv = $scanUntil('timeout:' . $tDone . ':1');
    Db::name('task')->where('task_id', $tDone)->update(['status' => 5]);
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('timeout:' . $tDone . ':1')['status'] === 'canceled', 'post-done: 登记后完成，发送前拦截');

    // 版本变更：延期后旧提醒取消，仅新版本保留
    $tVer = $mkTask($userA, 1, 1, 0, 0, 'VER');
    $oldEv = $scanUntil('timeout:' . $tVer . ':1');
    nCheck($oldEv && $oldEv['status'] === 'pending', 'version: 旧版本事件已登记');
    Db::name('task')->where('task_id', $tVer)->update(['stop_time' => $now - 50]); // 延期后仍超期
    $newEv = $scanUntil('timeout:' . $tVer . ':' . ($now - 50));
    nCheck($newEv !== null, 'version: 新截止版本已登记');
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('timeout:' . $tVer . ':1')['status'] === 'canceled', 'version: 旧提醒因截止时间变更取消');

    // ===== 12. 基线：固定截止时刻、截止前全量抑制、截止后新增仍提醒 =====
    $cutoff = $now - 3600;
    $bOld = $mkTask($userA, 2, 1, 0, 0, 'BASE-OLD');
    $bNew = $mkTask($userA, $now - 60, 1, 0, 0, 'BASE-NEW');
    $dry = $queue->registerBaseline(true, $cutoff, 500);
    nCheck($dry['dry_run'] === true, 'baseline: dry-run 标识');
    nCheck((int)Db::name('task_notify_event')->where('task_id', $bOld)->where('event_type', 'timeout')->count() === 0, 'baseline: dry-run 不写入');
    $queue->registerBaseline(false, $cutoff, 500);
    $oldBase = Db::name('task_notify_event')->where('task_id', $bOld)->where('event_type', 'timeout')->find();
    nCheck($oldBase && $oldBase['status'] === 'suppressed', 'baseline: 截止前超期任务被抑制');
    nCheck((int)Db::name('task_notify_event')->where('task_id', $bNew)->where('event_type', 'timeout')->count() === 0, 'baseline: 截止后新增超期未被基线抑制');
    $newBaseEv = $scanUntil('timeout:' . $bNew . ':' . ($now - 60));
    nCheck($newBaseEv !== null, 'baseline: 截止后新增超期任务由扫描登记');
    nCheck((int)Db::name('task_notify_event')->where('task_id', $bOld)->where('event_type', 'timeout')->count() === 1, 'baseline: 抑制行不被扫描重复登记');
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('timeout:' . $bNew . ':' . ($now - 60))['status'] === 'sent', 'baseline: 截止后新增任务收到超时提醒');
    nCheck($evRow('timeout:' . $bOld . ':2')['status'] === 'suppressed', 'baseline: 历史积压不广播');

    // ===== 13. 到期前提醒（before_due）：窗口登记/幂等/发送前窗口与状态复查/与超时互不抵消/改期失效 =====
    $now2 = time();
    $bdFar = $mkTask($userA, $now2 + 3700, 1, 0, 0, 'BD-FAR');   // 未进入提前窗口
    $bdIn = $mkTask($userA, $now2 + 1800, 1, 0, 0, 'BD-IN');     // 窗口内
    $bdPast = $mkTask($userA, $now2 - 100, 1, 0, 0, 'BD-PAST');  // 已到期
    $bdDone = $mkTask($userA, $now2 + 1800, 5, 0, 0, 'BD-DONE'); // 已完成
    $queue->registerBeforeDueEvents(100);
    nCheck($evRow('before_due:' . $bdFar . ':' . ($now2 + 3700)) === null, 'before_due: 未进入提前一小时窗口不登记');
    $bdInEv = $evRow('before_due:' . $bdIn . ':' . ($now2 + 1800));
    nCheck($bdInEv && $bdInEv['status'] === 'pending', 'before_due: 窗口内任务登记为 pending');
    nCheck($evRow('before_due:' . $bdPast . ':' . ($now2 - 100)) === null, 'before_due: 已到期任务不登记（不补发过时提前提醒）');
    nCheck($evRow('before_due:' . $bdDone . ':' . ($now2 + 1800)) === null, 'before_due: 已完成任务排除');
    $queue->registerBeforeDueEvents(100);
    nCheck((int)Db::name('task_notify_event')->where('event_type', 'before_due')->where('task_id', $bdIn)->count() === 1, 'before_due: 重复扫描不重复登记');

    // 发送：消息为"任务即将到期"，不显示"已超期"
    $forceDue('before_due:' . $bdIn . ':' . ($now2 + 1800));
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('before_due:' . $bdIn . ':' . ($now2 + 1800))['status'] === 'sent', 'before_due: 窗口内事件发送成功');
    $bdInCalls = $callsFor($marker . '-BD-IN');
    nCheck(count($bdInCalls) === 1, 'before_due: 恰好一条到期前消息');
    nCheck(strpos($bdInCalls[0]['body']['markdown']['text'], '任务即将到期') !== false, 'before_due: 消息使用"任务即将到期"');
    nCheck(strpos($bdInCalls[0]['body']['markdown']['text'], '已超期') === false, 'before_due: 不得显示已超期');
    nCheck(strpos($bdInCalls[0]['body']['markdown']['text'], '距截止') !== false, 'before_due: 显示距截止时长');

    // 16:00 已提醒、16:30 完成 → 17:00 超期提醒发送前取消
    $bdC = $mkTask($userA, $now2 + 1800, 1, 0, 0, 'BD-COMPLETE');
    $queue->registerBeforeDueEvents(100);
    $forceDue('before_due:' . $bdC . ':' . ($now2 + 1800));
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('before_due:' . $bdC . ':' . ($now2 + 1800))['status'] === 'sent', 'bd→timeout: 到期前提醒已发出');
    Db::name('task')->where('task_id', $bdC)->update(['stop_time' => $now2 - 10]);
    $scanUntil('timeout:' . $bdC . ':' . ($now2 - 10));
    Db::name('task')->where('task_id', $bdC)->update(['status' => 5]);
    $forceDue('timeout:' . $bdC . ':' . ($now2 - 10));
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('timeout:' . $bdC . ':' . ($now2 - 10))['status'] === 'canceled', 'bd→timeout: 到期前提醒过又完成的任务，超期提醒取消');
    nCheck(count($callsFor($marker . '-BD-COMPLETE', false)) === 1, 'bd→timeout: 17:00 不再发超期消息');

    // 服务恢复后不补发过时的到期前提醒（发送前已到截止 → 取消）
    $bdStale = $mkTask($userA, $now2 + 60, 1, 0, 0, 'BD-STALE');
    $queue->registerBeforeDueEvents(100);
    Db::name('task')->where('task_id', $bdStale)->update(['stop_time' => $now2 - 5]);
    $forceDue('before_due:' . $bdStale . ':' . ($now2 + 60));
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('before_due:' . $bdStale . ':' . ($now2 + 60))['status'] === 'canceled', 'before_due: 发送前已到截止时间，过时提醒取消');
    nCheck(count($callsFor($marker . '-BD-STALE', false)) === 0, 'before_due: 过时提醒未发送');

    // 两类事件互不抵消：BD-IN 已发 before_due，到期后 timeout 正常登记并发送
    Db::name('task')->where('task_id', $bdIn)->update(['stop_time' => $now2 - 20]);
    $scanUntil('timeout:' . $bdIn . ':' . ($now2 - 20));
    $forceDue('timeout:' . $bdIn . ':' . ($now2 - 20));
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('timeout:' . $bdIn . ':' . ($now2 - 20))['status'] === 'sent', '双阶段: 到期前已提醒后超期提醒仍发送（互不抵消）');
    nCheck(count($callsFor($marker . '-BD-IN')) === 2, '双阶段: 先后两条消息（即将到期+超时提醒）');

    // 改期使旧版本 before_due 失效
    $bdRep = $mkTask($userA, $now2 + 1800, 1, 0, 0, 'BD-REP');
    $queue->registerBeforeDueEvents(100);
    Db::name('task')->where('task_id', $bdRep)->update(['stop_time' => $now2 + 86400]);
    $forceDue('before_due:' . $bdRep . ':' . ($now2 + 1800));
    $queue->processDueEvents(1000, $dingTalk);
    nCheck($evRow('before_due:' . $bdRep . ':' . ($now2 + 1800))['status'] === 'canceled', 'before_due: 改期后旧截止版本事件取消');

    Db::rollback();
} catch (Throwable $e) {
    Db::rollback();
    throw $e;
}

// ===== 回滚后无残留断言（配置与夹具均恢复/消失）=====
$configAfter = Db::name('crm_config')->where(['name' => 'dingtalk_task_notify'])->find();
if ($configSnapshot) {
    nCheck($configAfter && $configAfter['value'] === $configSnapshot['value'], 'residue: crm_config 已回滚为原值');
} else {
    nCheck($configAfter === null, 'residue: 原本无配置行，回滚后仍未新增');
}
nCheck((int)Db::name('admin_user')->where('username', 'like', $marker . '%')->count() === 0, 'residue: 无测试用户残留');
nCheck((int)Db::name('task')->where('name', 'like', $marker . '%')->count() === 0, 'residue: 无测试任务残留');
nCheck((int)Db::name('task_notify_event')->count() === 0, 'residue: 无事件残留');

// ===== webhook 应答严格校验（独立小节，事务内夹具与配置）=====
Db::startTrans();
try {
    if (!Db::name('crm_config')->where(['name' => 'dingtalk_task_notify'])->find()) {
        Db::name('crm_config')->insert(['name' => 'dingtalk_task_notify', 'value' => $mockConfigValue]);
    } else {
        Db::name('crm_config')->where(['name' => 'dingtalk_task_notify'])->update(['value' => $mockConfigValue]);
    }
    $tHttp = $mkTask($userA, 0, 1, 0, 0, 'HTTP');
    $matrix = [
        [502, '<html>Bad Gateway</html>', false, 'http 5xx 失败'],
        [200, '', false, '空应答失败'],
        [200, '<html>gateway</html>', false, 'HTML 应答失败'],
        [200, '{"errcode":310000,"errmsg":"sign not match"}', false, '业务错误码失败'],
        [200, '{"not":"errcode"}', false, '缺少 errcode 失败'],
        [200, '{"errcode":0,"errmsg":"ok"}', true, '正常成功'],
    ];
    foreach ($matrix as $case) {
        $dingTalk->setTransport(function () use ($case) {
            return [$case[0], $case[1]];
        });
        $got = $dingTalk->sendTaskNotify('任务创建', $tHttp, 0, []);
        nCheck($got === $case[2], 'http: ' . $case[3]);
    }
    Db::rollback();
} catch (Throwable $e) {
    Db::rollback();
    throw $e;
}

// 第末节配置也随回滚恢复（原本无行 → 仍无行）
nCheck(Db::name('crm_config')->where(['name' => 'dingtalk_task_notify'])->find() === null, 'residue: 末节配置已回滚');

fwrite(STDOUT, "TaskNotifyQueue behavior test passed ($checks assertions, db={$testDb}, owner_version=on)\n");
exit(0);
