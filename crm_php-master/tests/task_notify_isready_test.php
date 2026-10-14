<?php
/**
 * 任务通知就绪门槛（isReady）行为测试：隔离实例分别覆盖缺表、缺列、齐备。
 *
 * 父模式（无参数）：运行期唯一名创建两个一次性变体库（缺 owner_version 列 /
 * 缺队列表，均含标识），逐场景以子进程运行自身（避免静态缓存串档）断言输出；
 * finally 统一清理本次创建的库后报告结果（不在 try 内 exit）。
 * 子模式（--scenario=col|tab|ready --db=库名）：bootstrap 框架指向该库，
 * 输出检测结果行并以 0 退出（自身不做断言）。
 *
 * 前置：CRM_TEST_DB_NAME 指向已部署两条迁移的一次性测试库（含标识），
 *       由 tests/create_notify_test_db.php 创建。
 */

$base = dirname(__DIR__);
$php = PHP_BINARY;

/* ---- 子模式：单一场景检测，输出结果行 ---- */
if (isset($argv[1]) && strpos($argv[1], '--scenario=') === 0) {
    $scenario = substr($argv[1], strlen('--scenario='));
    $dbName = substr($argv[2], strlen('--db='));

    define('APP_PATH', $base . '/application/');
    define('CONF_PATH', $base . '/config/');
    define('RUNTIME_PATH', $base . '/runtime/');
    require $base . '/thinkphp/base.php';
    \think\Loader::addNamespace('app', APP_PATH);
    require THINK_PATH . 'helper.php';
    require APP_PATH . 'common.php';
    restore_error_handler();

    $wsDb = include $base . '/config/database.php';
    \think\Config::set(array_merge($wsDb, ['database' => $dbName]), 'database');

    $col = \app\work\logic\TaskNotifyQueue::ownerVersionColumnExists();
    $tab = \app\work\logic\TaskNotifyQueue::queueTableExists();
    $ready = \app\work\logic\TaskNotifyQueue::isReady();
    echo "structure col=" . ($col ? '1' : '0') . " tab=" . ($tab ? '1' : '0') . " ready=" . ($ready ? '1' : '0') . "\n";
    if ($ready) {
        // 齐备场景指向共享测试库：仅做只读结构断言，不执行登记/处理（避免写入）
        echo "skipped_behavioral=1\n";
        exit(0);
    }

    $queue = new \app\work\logic\TaskNotifyQueue();
    foreach (['process' => function () use ($queue) { $queue->processDueEvents(1); },
              'scan' => function () use ($queue) { $queue->registerTimeoutEvents(1); },
              'baseline' => function () use ($queue) { $queue->registerBaseline(true, time(), 10); }] as $name => $fn) {
        try {
            $fn();
            echo "throw_{$name}=0\n";
        } catch (\Exception $e) {
            echo "throw_{$name}=" . (strpos($e->getMessage(), '未就绪') !== false ? '1' : '0') . "\n";
        }
    }
    $regCreate = \app\work\logic\TaskNotifyQueue::registerCreateEvent(999999, 1);
    $regAssign = \app\work\logic\TaskNotifyQueue::registerAssignEvent(999999, 1, 1);
    echo "register_refused=" . (($regCreate === false && $regAssign === false) ? '1' : '0') . "\n";
    try {
        $rows = (int)\think\Db::name('task_notify_event')->count();
    } catch (\Exception $e) {
        $rows = -1; // 表不存在视为无写入
    }
    echo "event_rows={$rows}\n";
    exit(0);
}

/* ---- 父模式：创建变体库并逐场景断言，finally 清理 ---- */
$testDb = getenv('CRM_TEST_DB_NAME');
if (!$testDb) {
    fwrite(STDERR, "SKIP: 未设置 CRM_TEST_DB_NAME（一次性测试库，先运行 tests/create_notify_test_db.php）\n");
    exit(2);
}
$wsDb = include $base . '/config/database.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8', $wsDb['hostname'], $wsDb['hostport']),
    $wsDb['username'], $wsDb['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);
// 一次性测试库标识校验（与行为测试一致）
try {
    $ok = $pdo->query("SELECT marker FROM `{$testDb}`.`5kcrm_glm_test_marker` WHERE id=1")->fetchColumn() === 'disposable-test-db';
} catch (Exception $e) {
    $ok = false;
}
if (!$ok) {
    fwrite(STDERR, "SKIP: 目标库 {$testDb} 缺少一次性测试标识，拒绝执行\n");
    exit(2);
}

$suffix = strtolower(uniqid('r'));
$created = [];
$checks = 0;
$failure = null;

function iCheck($cond, $msg) { global $checks; if (!$cond) throw new RuntimeException('FAIL: ' . $msg); $checks++; }
function dbExists(PDO $pdo, $name) {
    return (bool)$pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $pdo->quote($name))->fetchColumn();
}
function childRun($php, $script, $scenario, $db) {
    $cmd = '"' . $php . '" "' . $script . '" --scenario=' . escapeshellarg($scenario) . ' --db=' . escapeshellarg($db);
    exec($cmd . ' 2>&1', $out, $code);
    return [$code, implode("\n", $out)];
}
// 运行期唯一名变体库：完整结构后按场景拆除一个结构
function buildVariant(PDO $pdo, $php, $name, $dropWhat, $base) {
    // 清空 CRM_TEST_DB_NAME，避免建库工具因继承环境变量判定“不一致”而拒绝
    $prev = getenv('CRM_TEST_DB_NAME');
    putenv('CRM_TEST_DB_NAME=');
    exec('"' . $php . '" "' . $base . '/tests/create_notify_test_db.php" ' . escapeshellarg($name) . ' 2>&1', $o, $c);
    putenv('CRM_TEST_DB_NAME=' . ($prev === false ? '' : $prev));
    if ($c !== 0) {
        throw new RuntimeException('create variant db failed: ' . implode("\n", $o));
    }
    if ($dropWhat === 'column') {
        $pdo->exec("ALTER TABLE `{$name}`.`5kcrm_task` DROP COLUMN owner_version");
    } elseif ($dropWhat === 'table') {
        $pdo->exec("DROP TABLE `{$name}`.`5kcrm_task_notify_event`");
    }
}

try {
    // 1) 缺 owner_version 列（队列表存在）
    $colDb = "crm_isready_col_{$suffix}_test";
    iCheck(!dbExists($pdo, $colDb), '缺列场景库名无冲突');
    buildVariant($pdo, $php, $colDb, 'column', $base);
    $created[] = $colDb;
    list($code, $out) = childRun($php, __FILE__, 'col', $colDb);
    iCheck($code === 0, '缺列场景子进程退出 0');
    iCheck(strpos($out, 'col=0 tab=1 ready=0') !== false, '缺列：owner_version false、队列表 true、isReady false');
    iCheck(strpos($out, 'throw_process=1') !== false && strpos($out, 'throw_scan=1') !== false && strpos($out, 'throw_baseline=1') !== false, '缺列：处理/扫描/基线均报未就绪');
    iCheck(strpos($out, 'register_refused=1') !== false, '缺列：登记接口拒绝');
    iCheck(strpos($out, 'event_rows=0') !== false, '缺列：无事件写入');

    // 2) 缺队列表（列存在）
    $tabDb = "crm_isready_tab_{$suffix}_test";
    iCheck(!dbExists($pdo, $tabDb), '缺表场景库名无冲突');
    buildVariant($pdo, $php, $tabDb, 'table', $base);
    $created[] = $tabDb;
    list($code, $out) = childRun($php, __FILE__, 'tab', $tabDb);
    iCheck($code === 0, '缺表场景子进程退出 0');
    iCheck(strpos($out, 'col=1 tab=0 ready=0') !== false, '缺表：owner_version true、队列表 false、isReady false');
    iCheck(strpos($out, 'throw_process=1') !== false && strpos($out, 'throw_scan=1') !== false && strpos($out, 'throw_baseline=1') !== false, '缺表：处理/扫描/基线均报未就绪（不再进入执行后 500）');
    iCheck(strpos($out, 'register_refused=1') !== false, '缺表：登记接口拒绝');

    // 3) 两条迁移齐备（复用 CRM_TEST_DB_NAME，只读断言 isReady）
    list($code, $out) = childRun($php, __FILE__, 'ready', $testDb);
    iCheck($code === 0, '齐备场景子进程退出 0');
    iCheck(strpos($out, 'col=1 tab=1 ready=1') !== false, '齐备：isReady true');
} catch (Throwable $e) {
    $failure = $e;
}

// finally 语义：统一清理本次创建的变体库（不在 try 内 exit）
$cleanupErrors = [];
foreach ($created as $db) {
    try {
        if (dbExists($pdo, $db)) {
            $pdo->exec("DROP DATABASE `{$db}`");
        }
    } catch (Throwable $e) {
        $cleanupErrors[] = $db . ': ' . $e->getMessage();
    }
}

if ($failure !== null) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . "\n");
    exit(1);
}
if (!empty($cleanupErrors)) {
    fwrite(STDERR, "CLEANUP-FAIL: " . implode('; ', $cleanupErrors) . "\n");
    exit(1);
}

fwrite(STDOUT, "TaskNotify isReady test passed ($checks assertions, variant dbs cleaned)\n");
exit(0);
