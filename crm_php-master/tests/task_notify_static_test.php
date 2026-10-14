<?php
/**
 * 任务通知/收支权限/详情页优化 静态回归测试。
 *
 * 覆盖：
 *   1. 台账新建零通知（创建/新建附带分配通知移除，EVENT_CREATED 清理干净）；
 *   2. 任务创建通知统一登记到延迟队列（含回滚保护、Excel 导入跳过）；
 *   3. 等待期负责人变更合并（shouldMergeOwnerChange + 分配事件登记）；
 *   4. 后台命令注册与队列表迁移脚本齐备；扫描/基线/处理命令失败时返回非零；
 *   5. 钉钉通知不再 @所有人，定向目标从绑定字段解析；
 *   6. 收支编辑使用独立编辑授权（auth 读写等级 + finance_auth，主路径不继承）；
 *   7. 前端：台账任务图标列、详情页收支展示模式（限合同/客户）。
 *
 * 注：行为验证（扫描、授权、竞态、重试、事务回滚）见 tests/task_notify_behavior_test.php
 *     与 tests/finance_edit_auth_behavior_test.php（需 PHP + 测试库运行）。
 */

$base = dirname(__DIR__); // crm_php-master
$failed = 0;
function ok($condition, $message)
{
    global $failed;
    if ($condition) {
        echo "[PASS] {$message}\n";
    } else {
        $failed++;
        echo "[FAIL] {$message}\n";
    }
}

$ledger = file_get_contents($base . '/application/ledger/controller/Ledger.php');
$notifyService = file_get_contents($base . '/application/ledger/logic/NotifyService.php');
$taskModel = file_get_contents($base . '/application/work/model/Task.php');
$taskController = file_get_contents($base . '/application/work/controller/Task.php');
$dingTalk = file_get_contents($base . '/application/admin/logic/DingTalkLogic.php');
$queueFile = $base . '/application/work/logic/TaskNotifyQueue.php';
$queue = file_get_contents($queueFile);
$commandPhp = file_get_contents($base . '/application/command.php');
$financeRecordModel = file_get_contents($base . '/application/finance/model/FinanceRecord.php');
$financeRecordController = file_get_contents($base . '/application/finance/controller/Record.php');
$sql = file_get_contents($base . '/sql/task_notify_event.sql');
$relativeLedger = file_get_contents($base . '/../crm_web-master/src/views/crm/components/RelativeLedger.vue');
$relativeFinance = file_get_contents($base . '/../crm_web-master/src/views/crm/components/RelativeFinance.vue');
$financeVue = file_get_contents($base . '/../crm_web-master/src/views/finance/Record.vue');
$queueBehavior = file_get_contents($base . '/tests/task_notify_behavior_test.php');
$financeBehavior = file_get_contents($base . '/tests/finance_edit_auth_behavior_test.php');
$taskNotifyCtl = file_get_contents($base . '/application/work/controller/TaskNotify.php');
$routeWork = file_get_contents($base . '/config/route_work.php');
$keyExample = file_get_contents($base . '/config/task_notify_key.local.example.php');
$gitignore = file_get_contents($base . '/../.gitignore');
$httpTest = file_get_contents($base . '/tests/task_notify_url_http_test.php');

// ---- 1. 台账新建零通知 ----
$saveMethod = substr($ledger, strpos($ledger, 'public function save()'), strpos($ledger, 'public function update()') - strpos($ledger, 'public function save()'));
ok(strpos($saveMethod, 'EVENT_CREATED') === false, '台账 save() 不再发送创建通知');
ok(strpos($saveMethod, 'EVENT_ASSIGNED') === false, '台账 save() 不再通过分配通知变相发通知（新建附带）');
ok(strpos($saveMethod, 'NotifyService') === false, '台账 save() 不实例化 NotifyService');
ok(strpos($notifyService, 'EVENT_CREATED') === false && strpos($notifyService, 'ledger_created') === false, 'NotifyService 清理 EVENT_CREATED 常量与分支');
$updateMethod = substr($ledger, strpos($ledger, 'public function update()'), 9000);
ok(strpos($updateMethod, 'EVENT_ASSIGNED') !== false, '台账 update() 保留分配通知（后续通知沿用现有规则）');

// ---- 2. 创建通知统一延迟登记 ----
ok(strpos($taskModel, 'TaskNotifyQueue())->registerCreateEvent') !== false, 'Task::createTask 统一登记创建通知事件');
ok(strpos($taskModel, '_skip_create_notify') !== false, 'createTask 支持批量导入跳过标记');
$createFn = substr($taskModel, strpos($taskModel, 'public function createTask'), 8000);
ok(strpos($createFn, 'registerCreateEvent') !== false && strpos($createFn, 'empty($param[\'pid\'])') !== false, '仅主任务登记创建通知');
ok(strpos($taskController, "sendTaskNotify('task_created'") === false, 'work save() 不再立即发送 task_created 钉钉通知');
ok(strpos($ledger, "sendTaskNotify('任务创建'") === false, '台账自动建任务不再立即发送任务创建通知');
ok(strpos($ledger, 'convertToTask') !== false, '台账转任务入口存在（其创建通知由 createTask 统一登记）');
ok(strpos(file_get_contents($base . '/application/admin/model/Excel.php'), '_skip_create_notify') !== false, 'Excel 批量导入跳过创建通知');

// ---- 3. 等待期负责人变更合并 / 发送后登记分配事件 ----
$updateDet = substr($taskModel, strpos($taskModel, 'public function updateDetTask'), strpos($taskModel, 'public function getDataByStr') - strpos($taskModel, 'public function updateDetTask'));
ok(strpos($updateDet, 'shouldMergeOwnerChange') !== false, '负责人变更先判断是否合并进创建通知');
ok(strpos($updateDet, 'registerAssignEvent') !== false, '创建通知已发出后登记分配事件（统一队列重试）');
ok(strpos($updateDet, 'sendTaskNotify') === false, '负责人变更不再直接即时发送钉钉');
ok(strpos($queue, 'shouldMergeOwnerChange') !== false, '队列提供合并判断（pending/sending/failed-with-retry）');
ok(strpos($queue, 'registerAssignEvent') !== false, '队列提供分配事件登记');
ok(strpos($queue, "self::EVENT_ASSIGN . ':' . \$taskId . ':' . \$version") !== false, '分配事件按 任务+真实变更版本 登记去重');
ok(strpos($queue, 'ownerVersionColumnExists') !== false && strpos($queue, 'isReady') !== false, '就绪门槛（owner_version 为启用前置）');
ok(strpos($queue, '未就绪') !== false, '未就绪时报错并提示迁移脚本');
ok(strpos($queue, '同一变更任意状态幂等') !== false, '同版本登记在 pending/sending/failed/sent 全状态幂等');
ok(strpos($updateDet, '负责人未变化（重复提交/同负责人）') !== false, '同负责人重复提交不视为变更（不递增版本/不登记）');
ok(strpos($updateDet, '!== (int)$param[\'main_user_id\']') !== false || strpos($updateDet, '(int)$taskInfo[\'main_user_id\'] === (int)$param[\'main_user_id\']') !== false, 'updateDetTask 比较原负责人后才推进');
$ledgerSync = substr($ledger, strpos($ledger, 'function syncLedgerTaskOnUpdate'), 6000);
ok(strpos($ledgerSync, 'shouldMergeOwnerChange') !== false, '台账同步入口执行等待期合并判断');
ok(strpos($ledgerSync, 'registerAssignEvent') !== false, '台账同步入口按新版本登记分配通知');
ok(strpos($taskModel, "owner_version'] = ['inc', 1]") !== false, 'Task::updateDetTask 同语句原子递增 owner_version');
ok(strpos($ledger, "owner_version'] = ['inc', 1]") !== false, 'Ledger 同步负责人时同语句递增 owner_version');
ok(file_exists($base . '/sql/task_owner_version.sql'), 'owner_version 迁移脚本存在');
ok(strpos($queue, '发送成功后发现负责人变化补登记') !== false || strpos($queue, '补登记当前负责人的分配通知') !== false, '发送成功后发现负责人变化补登记');
ok(strpos($queue, '负责人已再次变更') !== false, '分配事件重试前按版本重读，禁止重试旧负责人');
ok(strpos($queue, '工作流最新状态为') !== false, '超时事件发送前复查工作流取消/暂缓（与扫描一致）');
ok(strpos($queue, '不使用领取时的旧快照') !== false, '耗尽协调使用最新事件行与当前负责人（非旧快照）');

// ---- 4. 队列与命令 ----
ok(strpos($queue, 'const CREATE_DELAY = 60') !== false, '创建通知延迟 60 秒');
ok(strpos($queue, 'leftJoin') === false, '不使用 leftJoin（本框架 Query 不支持）');
ok(substr_count($queue, "', 'LEFT')") >= 2, '超时/基线查询使用 join(..., LEFT)');
ok(strpos($queue, 'ev.event_type') !== false && strpos($queue, "'null'") !== false, '扫描在限制数量前排除已登记的 (task_id, stop_time) 版本');
ok(strpos($queue, 'BASELINE_BATCH') !== false && strpos($queue, 't.task_id', 0) !== false, '基线按 task_id 游标分页遍历');
ok(strpos($queue, 'claim_token') !== false, '领取写入唯一 claim_token');
ok(strpos($queue, "where('retry_count', (int)\$event['retry_count'])") !== false, 'CAS 快照包含重试版本与应发时间');
ok(strpos($queue, "where('claim_token', \$token)") !== false, '完成/失败写回校验 claim_token');
ok(strpos($queue, 'CLAIM_STALE_SECONDS') !== false && strpos($queue, 'MAX_RETRY = 3') !== false && strpos($queue, '不含首次发送') !== false, '僵死回收与重试语义（1+3 次尝试）');
ok(strpos($queue, '!== (int)$event[' . "'stop_time']") !== false, '超时事件发送前校验截止时间版本（延期不发旧提醒）');
ok(strpos($queue, 'STATUS_SUPPRESSED') !== false, '支持历史积压基线抑制');
ok(strpos($sql, 'uk_dedup_key') !== false && strpos($sql, 'CREATE TABLE IF NOT EXISTS') !== false, '队列表迁移脚本含唯一去重键且幂等');
ok(strpos($sql, 'claim_token') !== false && strpos($sql, 'sent_user_id') !== false, '队列表含 claim_token 与 sent_user_id 列');
ok(strpos($sql, 'idx_status_due') !== false, '队列表含状态+到期时间索引');
ok(strpos($commandPhp, 'TaskNotifyProcessCommand::class') !== false
    && strpos($commandPhp, 'TaskNotifyScanCommand::class') !== false
    && strpos($commandPhp, 'TaskNotifyBaselineCommand::class') !== false, '三个后台命令已注册');
foreach (['TaskNotifyProcessCommand.php', 'TaskNotifyScanCommand.php', 'TaskNotifyBaselineCommand.php'] as $f) {
    ok(file_exists($base . '/application/common/command/' . $f), "命令文件存在: {$f}");
}
$processCmd = file_get_contents($base . '/application/common/command/TaskNotifyProcessCommand.php');
ok(strpos($processCmd, 'return 1') !== false && strpos($processCmd, 'catch') !== false, '处理命令失败返回非零');
$scanCmd = file_get_contents($base . '/application/common/command/TaskNotifyScanCommand.php');
ok(strpos($scanCmd, 'return 1') !== false && strpos($scanCmd, 'catch') !== false, '扫描命令失败返回非零（不伪装零任务）');
$baselineCmd = file_get_contents($base . '/application/common/command/TaskNotifyBaselineCommand.php');
ok(strpos($baselineCmd, 'dry-run') !== false && strpos($baselineCmd, '--execute') !== false, '基线命令默认 dry-run 且需显式执行');
ok(strpos($baselineCmd, 'return 1') !== false, '基线命令失败返回非零');
$mkdb = file_get_contents($base . '/tests/create_notify_test_db.php');
ok(strpos($mkdb, '受控命名') !== false && strpos($mkdb, '业务库') !== false, '建库工具受控命名并拒绝业务库');
ok(strpos($mkdb, '默认不删除') !== false && strpos($mkdb, '无一次性测试标识') !== false, '建库工具已有库默认拒绝、无标识 force 仍拒绝');
ok(strpos($mkdb, '5kcrm_glm_test_marker') !== false, '建库工具写入并验证一次性标识');
ok(strpos($guardTestFile = file_get_contents($base . '/tests/create_notify_test_db_guard_test.php'), 'uniqid') !== false, '保护测试使用运行期唯一库名');
ok(strpos($guardTestFile, 'finally') !== false && strpos($guardTestFile, 'createdByThisRun') !== false, '保护测试仅清理本次创建的库（finally 兜底）');
ok(strpos($queueBehavior, '缺少一次性测试标识') !== false, '行为测试校验一次性库标识');
ok(strpos($financeBehavior, '缺少一次性测试标识') !== false, '授权测试校验一次性库标识');
ok(file_exists($base . '/tests/create_notify_test_db_guard_test.php'), '建库工具保护负例测试存在');

// ---- 5. 钉钉定向提醒 ----
ok(strpos($dingTalk, 'resolveAtTargets') !== false, '钉钉 @ 目标从绑定字段解析');
ok(strpos($dingTalk, 'dingtalk_userid') !== false, '优先解析 dingtalk_userid 绑定');
ok(strpos($dingTalk, "'isAtAll' => false") !== false && strpos($dingTalk, 'isAtAll\' => $event') === false, '任务/台账通知不再 @所有人');
ok(strpos($dingTalk, 'atMobiles') !== false && strpos($dingTalk, 'atUserIds') !== false, '支持 atMobiles/atUserIds 定向');
ok(strpos($dingTalk, '未绑定钉钉身份') !== false, '未绑定时记录原因并普通发送');
ok(strpos($dingTalk, 'CURLINFO_HTTP_CODE') !== false, '校验 HTTP 状态码');
ok(strpos($dingTalk, 'errcode') !== false && strpos($dingTalk, 'invalid response') !== false, '空应答/非法 JSON/非零 errcode 均失败');
ok(strpos($dingTalk, 'setTransport') !== false, '可注入传输层用于行为测试');

// ---- 6. 收支编辑授权 ----
ok(strpos($financeRecordModel, 'isRecordEditable') !== false, '模型提供独立编辑口径 isRecordEditable');
ok(strpos($financeRecordModel, 'isRecordEditableByPrimaryPath') !== false, '编辑按主关联路径判定（合同>商机>客户，无跨路径继承）');
ok(strpos($financeRecordModel, 'isTeamFinanceEditable') !== false && strpos($financeRecordModel, "=== 2") !== false, '团队成员编辑要求 auth=2（读写）');
ok(strpos($financeRecordModel, "getTableInfo('', 'fields')") !== false, '字段探测使用正确签名（getTableInfo 空表名 + fields）');
ok(strpos($financeRecordModel, 'isRelationTargetEditable') !== false, '提供关联目标对象编辑授权校验');
ok(strpos($financeRecordModel, 'isRecordVisibleByAnyPath') === false, '不使用任一路径可见代替可编辑');
$updateFn = substr($financeRecordController, strpos($financeRecordController, 'public function update()'), 4000);
ok(strpos($updateFn, 'isRecordEditable') !== false, 'update() 使用编辑口径');
$deleteFn = substr($financeRecordController, strpos($financeRecordController, 'public function delete()'), 1600);
ok(strpos($deleteFn, 'isRecordAccessible') !== false && strpos($deleteFn, 'isRecordEditable') === false, 'delete() 沿用原可见口径（未放开删除）');
ok(strpos($updateFn, 'isRelationTargetEditable') !== false, 'update() 修改关联时校验目标对象编辑授权');
ok(file_exists($base . '/scripts/finance_record_diagnose.php'), '只读诊断脚本存在');
$diag = file_get_contents($base . '/scripts/finance_record_diagnose.php');
ok(strpos($diag, 'record-id') !== false && strpos($diag, '18668960636') !== false, '诊断脚本默认记录800/账号18668960636且参数可覆盖');
ok(strpos($diag, 'g.rules') !== false || strpos($diag, 'rules') !== false, '诊断脚本读取角色规则字段');
ok(strpos($diag, 'auth') !== false && strpos($diag, 'finance_auth') !== false, '诊断脚本核对读写等级与 finance_auth（动态列）');

// ---- 7. 前端 ----
ok(strpos($relativeLedger, '任务转换') === false, '台账列表不再使用130px任务转换文字列');
ok(strpos($relativeLedger, 'label="任务" width="56"') !== false, '改为56px任务图标列');
ok(strpos($relativeLedger, '已转任务 #${scope.row.task_id}') !== false, 'tooltip 显示状态与任务ID');
ok(strpos($relativeLedger, 'aria-label') !== false, '图标具备可访问名称');
ok(strpos($relativeLedger, '@click.stop="openTaskById') !== false, '已转图标可打开任务且阻止行点击冒泡');
ok(strpos($relativeLedger, 'min-width="236"') !== false && strpos($relativeLedger, 'min-width="318"') !== false, '释放宽度与图标列回收平衡（130-56=74=36+38）');
ok(strpos($relativeLedger, '.slice(0, 80)') === false, '问题描述不再预截断（tooltip 可看全文）');
ok(strpos($relativeFinance, "crmType === 'business' ? 'default' : 'embedded'") !== false, '展示模式限定合同/客户，商机回退默认');
ok(strpos($financeVue, 'embeddedMode') !== false && strpos($financeVue, '事宜 / 备注') !== false, '展示模式列替换为事宜/备注');
ok(strpos($financeVue, 'v-if="!embeddedMode" label="备注"') !== false, '展示模式移除重复备注列');
ok(strpos($financeVue, 'embedded-remark-text') !== false, '备注省略样式存在');
ok(strpos($financeVue, 'embeddedRemarkTooltip') !== false && strpos($financeVue, 'relationMatchesContext') !== false, '混合关联保留次级提示');

// ---- 8. 宝塔 URL 调度入口 ----
ok(strpos($routeWork, "'work/task_notify/process'") !== false && strpos($routeWork, "'work/task_notify/scan'") !== false && strpos($routeWork, "'work/task_notify/baseline'") !== false, 'route_work 注册三个调度路由（GET）');
ok(strpos($taskNotifyCtl, 'class TaskNotify') !== false, '调度控制器存在');
ok(strpos($taskNotifyCtl, 'class TaskNotify extends Controller') !== false, '控制器继承 think\Controller（_initialize 实际执行）');
ok(strpos($taskNotifyCtl, 'function process()') !== false && strpos($taskNotifyCtl, 'function scan()') !== false && strpos($taskNotifyCtl, 'function baseline()') !== false, '三个动作方法存在');
ok(strpos($taskNotifyCtl, 'hash_equals') !== false, '密钥用 hash_equals 常量时间比较');
ok(strpos($taskNotifyCtl, "loadUrlKey()") !== false && strpos($taskNotifyCtl, "expected === ''") !== false, '空配置禁用');
ok(strpos($taskNotifyCtl, 'TaskNotifyQueue::isReady()') !== false && strpos($taskNotifyCtl, '503') !== false, '未迁移返回 503 未就绪');
ok(strpos($taskNotifyCtl, 'baselineWriteAllowed') !== false && strpos($taskNotifyCtl, 'execute') !== false, 'baseline execute 受写入开关保护');
ok(strpos($taskNotifyCtl, 'Response::create($payload, \'json\', $code)') !== false, '返回标准框架 JSON Response');
ok(strpos($taskNotifyCtl, 'getContent()') !== false && strpos($taskNotifyCtl, 'Content-Length') !== false, '按缓存内容设准确 Content-Length');
ok(strpos($taskNotifyCtl, 'exit;') === false && strpos($taskNotifyCtl, 'echo $') === false, '不用 exit/echo 绕开框架收尾');
ok(strpos($taskNotifyCtl, 'ob_clean') !== false, '丢弃前置输出（不回显 BOM/调试内容）');
ok(strpos($taskNotifyCtl, 'sanitizeForLog') !== false, '错误日志脱敏（URL/长数字/密钥）');
ok(strpos($taskNotifyCtl, '完整密钥优先替换') !== false, '脱敏顺序：完整密钥先于数字串（避免密钥含数字段时匹配失败）');
$runHttp = file_get_contents($base . '/tests/run_url_http_test.php');
ok(strpos($runHttp, 'crm_url_ready_') !== false && strpos($runHttp, 'ownedDbs') !== false, '编排器独占新建专用库并登记所有权');
ok(strpos($runHttp, 'prev-db-unchanged') !== false, '编排器对既有库做只读快照对照');
ok(strpos($runHttp, 'CLEANUP-FAIL') !== false, '编排器核验清理结果（端口/目录/库）');
ok(file_exists($base . '/tests/task_notify_sanitize_test.php'), '脱敏行为测试存在（模拟密钥）');
ok(strpos($taskNotifyCtl, 'processDueEvents(20)') !== false && strpos($taskNotifyCtl, 'registerTimeoutEvents(200)') !== false && strpos($taskNotifyCtl, 'registerBaseline') !== false, '复用队列固定参数（不接受调用方控制）');
ok(strpos($taskNotifyCtl, 'TASK_NOTIFY_URL_KEY') !== false && strpos($taskNotifyCtl, 'task_notify_key.local.php') !== false, '密钥从 env/本地文件读取');
ok(strpos($queue, 'queueTableExists') !== false && strpos($queue, 'isReady') !== false && strpos($queue, 'ownerVersionColumnExists() && self::queueTableExists()') !== false, '就绪门槛统一检测两条迁移（列+表）');
ok(strpos($keyExample, 'url_key') !== false && strpos($keyExample, 'baseline_allow_write') !== false, '密钥配置模板含 url_key 与写入开关');
ok(strpos($gitignore, 'task_notify_key.local.php') !== false, '本地密钥文件已 gitignore');
ok(file_exists($base . '/tests/task_notify_url_http_test.php'), 'HTTP 入口真实请求验证脚本存在');
ok(file_exists($base . '/tests/run_url_http_test.php'), 'HTTP 验证编排器存在（独立实例+服务生命周期）');
ok(file_exists($base . '/tests/url_http_setup.php'), '独立实例构建脚本存在');
ok(file_exists($base . '/tests/task_notify_isready_test.php'), '就绪门槛隔离实例测试存在');
ok(strpos($httpTest, 'curl_error') !== false, 'HTTP 验证检查传输错误');
ok(strpos($httpTest, '!== \'{\'') !== false || strpos($httpTest, "!== '{'") !== false, 'HTTP 验证要求响应为纯净 JSON（不剥离前置字节）');
ok(strpos($httpTest, '5kcrm_glm_test_marker') !== false, 'HTTP 验证校验一次性库标识');
ok(strpos($httpTest, 'due_time') !== false && strpos($httpTest, 'suppressed') !== false, 'HTTP 验证覆盖未到 due_time 与基线抑制');

echo $failed === 0 ? "\n全部断言通过\n" : "\n存在 {$failed} 个失败\n";
exit($failed === 0 ? 0 : 1);
