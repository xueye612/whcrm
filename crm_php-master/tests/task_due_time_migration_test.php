<?php
/**
 * 截止时间 17:00 迁移工具行为测试（一次性测试库 + 子进程真实调用工具）。
 *
 * 隔离：CRM_MIGRATE_DB_NAME 指向一次性测试库（含 5kcrm_glm_test_marker 标识），
 * 工具通过该环境变量连测试库；业务库不受影响。工具不发送任何通知。
 *
 * 样本覆盖：未完成/已完成、无截止、原本 17:00、跨日期（过去与未来）、
 * 旧版本 timeout 已 sent/suppressed/pending、并发改期（冲突）、重复执行幂等、
 * 带冲突回滚。
 *
 * 运行：CRM_TEST_DB_NAME=crm_notify_test php crm_php-master/tests/task_due_time_migration_test.php
 */

define('APP_PATH', dirname(__DIR__) . '/application/');
define('CONF_PATH', dirname(__DIR__) . '/config/');
define('RUNTIME_PATH', dirname(__DIR__) . '/runtime/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\Loader::addNamespace('app', APP_PATH);
require THINK_PATH . 'helper.php';

$testDb = getenv('CRM_TEST_DB_NAME');
if (!$testDb) {
    fwrite(STDERR, "SKIP: 未设置 CRM_TEST_DB_NAME。请先用 `php tests/create_notify_test_db.php crm_notify_test` 创建一次性测试库。\n");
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

date_default_timezone_set('Asia/Shanghai');

use think\Db;

$checks = 0;
function mCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

restore_error_handler();

try {
    $markerVerified = Db::name('glm_test_marker')->where('id', 1)->value('marker') === 'disposable-test-db';
} catch (\Throwable $e) {
    $markerVerified = false;
}
if (!$markerVerified) {
    fwrite(STDERR, "SKIP: 目标库 {$testDb} 缺少一次性测试标识，拒绝执行。\n");
    exit(2);
}

// 审计表前置（迁移 SQL，幂等）
$auditSql = file_get_contents(dirname(__DIR__) . '/../deployment/sql/20261019_task_due_time_forward.sql');
Db::execute($auditSql);
mCheck(true, '前置：审计表已就绪');

// 清理历史残留（重复运行测试）
Db::execute('DELETE FROM 5kcrm_task_due_time_migration');
Db::execute("DELETE e FROM 5kcrm_task_notify_event e LEFT JOIN 5kcrm_task t ON t.task_id = e.task_id WHERE t.task_id IS NULL OR t.name LIKE 'MIG-%'");
Db::execute("DELETE FROM 5kcrm_task WHERE name LIKE 'MIG-%'");

$marker = 'MIG-' . time() . '-' . rand(1000, 9999);
$mkTask = function ($stopTime, $status = 1, $nameSuffix = 'T') use ($marker) {
    return (int)Db::name('task')->insertGetId([
        'name' => $marker . '-' . $nameSuffix,
        'create_user_id' => 1, 'main_user_id' => 1,
        'create_time' => time(), 'update_time' => time(),
        'status' => $status, 'ishidden' => 0, 'is_archive' => 0,
        'stop_time' => $stopTime,
    ]);
};

$day = strtotime(date('Y-m-d 17:00:00'));
$pastDay1 = strtotime('-10 days 09:23');   // 过去日期 09:23
$pastDay2 = strtotime('-5 days 23:59:59'); // 过去日期 23:59:59（旧默认日末）
$pastDone = strtotime('-8 days 12:00');
$pastAlready17 = strtotime('-3 days 17:00:00'); // 已是 17:00
$futureDay = strtotime('+3 days 08:00');
$noStop = 0;

$tPast1 = $mkTask($pastDay1);
$tPast2 = $mkTask($pastDay2);
$tDone = $mkTask($pastDone, 5, 'DONE');        // 已完成：不迁移
$tAlready = $mkTask($pastAlready17, 1, 'A17'); // 已 17:00：不重写
$tFuture = $mkTask($futureDay, 1, 'FUT');      // 未来：迁移后由扫描按新时间提醒
$tNoStop = $mkTask($noStop, 1, 'NOSTOP');      // 无截止：不补
$tConflict = $mkTask($pastDay1, 1, 'CONF');    // 执行前被并发完成 → 条件更新保护，不迁移

// 旧版本事件：tPast1 已 sent、tPast2 已 suppressed（历史积压已隔离）
Db::name('task_notify_event')->insert(['dedup_key' => 'timeout:' . $tPast1 . ':' . $pastDay1, 'event_type' => 'timeout', 'task_id' => $tPast1, 'stop_time' => $pastDay1, 'status' => 'sent', 'due_time' => $pastDay1, 'create_time' => time(), 'update_time' => time()]);
Db::name('task_notify_event')->insert(['dedup_key' => 'timeout:' . $tPast2 . ':' . $pastDay2, 'event_type' => 'timeout', 'task_id' => $tPast2, 'stop_time' => $pastDay2, 'status' => 'suppressed', 'due_time' => $pastDay2, 'create_time' => time(), 'update_time' => time()]);

// 子进程调用工具（putenv 设置 CRM_MIGRATE_DB_NAME，子进程继承；跨平台）
$phpBin = PHP_BINARY;
$tool = dirname(__DIR__) . '/tools/migrate_task_due_time.php';
$runTool = function ($args) use ($phpBin, $tool, $testDb) {
    putenv('CRM_MIGRATE_DB_NAME=' . $testDb);
    $full = escapeshellarg($phpBin) . ' ' . escapeshellarg($tool) . ' ' . $args . ' 2>&1';
    exec($full, $out, $rc);
    return [$rc, implode("\n", $out)];
};

// ===== dry-run =====
list($rc, $out) = $runTool('');
mCheck($rc === 0, 'dry-run: 退出码 0');
mCheck(strpos($out, 'dry-run') !== false, 'dry-run: 标识输出');
mCheck(strpos($out, '候选任务总数') !== false && strpos($out, '新截止时间已过去') !== false, 'dry-run: 候选与过去统计输出');
mCheck(strpos($out, '原截止日期分布') !== false, 'dry-run: 日期分布输出');
mCheck((int)Db::name('task_due_time_migration')->count() === 0, 'dry-run: 不写审计表');
mCheck((int)Db::name('task')->where('task_id', $tPast1)->value('stop_time') === $pastDay1, 'dry-run: 不改任务数据');

// dry-run 后、execute 前：并发完成 tConflict（模拟迁移窗口内状态变更）
Db::name('task')->where('task_id', $tConflict)->update(['status' => 5]);

// ===== execute =====
list($rc, $out) = $runTool('--execute --executed-by=migration-test');
mCheck($rc === 0, 'execute: 退出码 0');
mCheck((int)Db::name('task')->where('task_id', $tPast1)->value('stop_time') === strtotime(date('Y-m-d', $pastDay1) . ' 17:00:00'), 'execute: 过去任务迁移到当日 17:00');
mCheck((int)Db::name('task')->where('task_id', $tPast2)->value('stop_time') === strtotime(date('Y-m-d', $pastDay2) . ' 17:00:00'), 'execute: 日末 23:59:59 迁移到 17:00');
mCheck((int)Db::name('task')->where('task_id', $tFuture)->value('stop_time') === strtotime(date('Y-m-d', $futureDay) . ' 17:00:00'), 'execute: 未来任务迁移到当日 17:00');
mCheck((int)Db::name('task')->where('task_id', $tDone)->value('stop_time') === $pastDone, 'execute: 已完成任务不迁移');
mCheck((int)Db::name('task')->where('task_id', $tAlready)->value('stop_time') === $pastAlready17, 'execute: 原本 17:00 不重写');
mCheck((int)Db::name('task')->where('task_id', $tNoStop)->value('stop_time') === 0, 'execute: 无截止不补日期');
mCheck((int)Db::name('task')->where('task_id', $tConflict)->value('stop_time') === $pastDay1, 'execute: 执行前被完成的任务不被覆盖（条件更新保护）');

// 通知事件衔接：新截止已过去 → 插入新版本 suppressed
$newPast1 = strtotime(date('Y-m-d', $pastDay1) . ' 17:00:00');
$ev = Db::name('task_notify_event')->where('dedup_key', 'timeout:' . $tPast1 . ':' . $newPast1)->find();
mCheck($ev && $ev['status'] === 'suppressed', 'events: 新截止已过去任务插入 suppressed 隔离事件');
mCheck($ev && strpos($ev['last_error'], '迁移批次') !== false, 'events: 隔离事件带批次审计原因');
$oldSent = Db::name('task_notify_event')->where('dedup_key', 'timeout:' . $tPast1 . ':' . $pastDay1)->find();
mCheck($oldSent && $oldSent['status'] === 'sent', 'events: 旧版本 sent 历史保留不删除');
// 未来任务：不插隔离事件（由扫描按新时间登记）
mCheck(Db::name('task_notify_event')->where('task_id', $tFuture)->count() === 0, 'events: 新截止在未来的任务不预插事件');

$batchId = (string)Db::name('task_due_time_migration')->order('id asc')->value('batch_id');
mCheck($batchId !== '', 'audit: 批次已持久化');
mCheck((int)Db::name('task_due_time_migration')->where(['batch_id' => $batchId, 'task_id' => $tPast1])->count() === 1, 'audit: 任务旧新值已记录');
mCheck((string)Db::name('task_due_time_migration')->where(['batch_id' => $batchId, 'task_id' => $tPast1])->value('executed_by') === 'migration-test', 'audit: 执行人已记录');

// ===== 重复执行幂等 =====
list($rc, $out) = $runTool('--execute --executed-by=second-run');
mCheck($rc === 0, 'repeat: 退出码 0');
mCheck(strpos($out, '原本 17:00 跳过') !== false, 'repeat: 已迁移行按 17:00 幂等跳过');
mCheck((int)Db::name('task')->where('task_id', $tPast1)->value('stop_time') === $newPast1, 'repeat: 重复执行不重复变更');

// ===== verify =====
list($rc, $out) = $runTool('--verify --batch=' . $batchId);
mCheck($rc === 0, 'verify: 退出码 0');
mCheck(strpos($out, '核验通过') !== false, 'verify: 通过输出');

// ===== rollback（含冲突）=====
// 模拟迁移后用户主动修改：tFuture 被改期 → 回滚进入冲突清单
Db::name('task')->where('task_id', $tFuture)->update(['stop_time' => strtotime('+30 days 10:00')]);
list($rc, $out) = $runTool('--rollback --batch=' . $batchId);
mCheck($rc === 0, 'rollback: 退出码 0');
mCheck((int)Db::name('task')->where('task_id', $tPast1)->value('stop_time') === $pastDay1, 'rollback: 未被改期任务还原旧截止时间');
mCheck((int)Db::name('task')->where('task_id', $tFuture)->value('stop_time') === strtotime('+30 days 10:00'), 'rollback: 迁移后用户改期不被撤销');
mCheck(strpos($out, '冲突') !== false, 'rollback: 冲突清单输出');
$evAfter = Db::name('task_notify_event')->where('dedup_key', 'timeout:' . $tPast1 . ':' . $newPast1)->find();
mCheck($evAfter === false || $evAfter['status'] !== 'suppressed', 'rollback: 本批次未发送的隔离事件被清理');

// ===== 清理 =====
Db::execute("DELETE FROM 5kcrm_task_notify_event WHERE task_id IN (SELECT task_id FROM 5kcrm_task WHERE name LIKE " . Db::quote($marker . '-%') . ")");
Db::execute('DELETE FROM 5kcrm_task_due_time_migration');
Db::execute("DELETE FROM 5kcrm_task WHERE name LIKE " . Db::quote($marker . '-%'));

fwrite(STDOUT, "Task due-time migration test passed ($checks assertions, db={$testDb})\n");
exit(0);
