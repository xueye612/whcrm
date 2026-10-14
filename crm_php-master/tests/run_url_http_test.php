<?php
/**
 * HTTP 调度入口验证编排器：一键构建独立实例并运行 tests/task_notify_url_http_test.php。
 *
 * 用法：php tests/run_url_http_test.php   （可选 CRM_TEST_DB_NAME：仅作只读快照对照，
 *       绝不作为请求目标；未设置时跳过既有库对照断言）
 *
 * 隔离与所有权：
 *   - 本次运行独占新建带标识的专用库（crm_url_ready_<uniqid>_test）作为就绪应用
 *     目标，不复用传入库；创建成功立即登记所有权，ALTER/构建/断言失败均清理；
 *   - 未就绪库同样独占新建（缺 owner_version）；
 *   - 独立应用实例（各自 config/key/runtime），不修改工作区任何文件；
 *   - 断言脚本在任何可执行请求前先设置 mock webhook；
 *   - 既有库（调用方 CRM_TEST_DB_NAME）在运行前后只读快照对比，数据/配置必须不变；
 *   - finally 终止服务、销毁专用库与临时目录，并核验清理结果（端口关闭、目录与库
 *     均不存在），清理失败以非零退出。
 */

$base = dirname(__DIR__);
$php = PHP_BINARY;
$win = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

$wsDb = include $base . '/config/database.php';
$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8', $wsDb['hostname'], $wsDb['hostport']),
    $wsDb['username'], $wsDb['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

function dbExists(PDO $pdo, $name) {
    return (bool)$pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $pdo->quote($name))->fetchColumn();
}
/** 只读快照：指定库的事件数/任务数/webhook 配置值（表缺失返回 null） */
function snapshotDb(PDO $pdo, $name) {
    try {
        $events = (int)$pdo->query("SELECT COUNT(*) FROM `{$name}`.`5kcrm_task_notify_event`")->fetchColumn();
        $tasks = (int)$pdo->query("SELECT COUNT(*) FROM `{$name}`.`5kcrm_task`")->fetchColumn();
        $cfg = $pdo->query("SELECT value FROM `{$name}`.`5kcrm_crm_config` WHERE name='dingtalk_task_notify'")->fetchColumn();
        return ['events' => $events, 'tasks' => $tasks, 'cfg' => $cfg === false ? null : $cfg];
    } catch (Exception $e) {
        return null;
    }
}
/** 独占新建带标识库（清空继承 CRM_TEST_DB_NAME 避免建库工具“不一致”拒绝） */
function createOwnedDb(PDO $pdo, $php, $base, $name) {
    if (dbExists($pdo, $name)) {
        throw new RuntimeException("专用库名冲突: {$name}");
    }
    $prev = getenv('CRM_TEST_DB_NAME');
    putenv('CRM_TEST_DB_NAME=');
    exec('"' . $php . '" "' . $base . '/tests/create_notify_test_db.php" ' . escapeshellarg($name) . ' 2>&1', $o, $c);
    putenv('CRM_TEST_DB_NAME=' . ($prev === false ? '' : $prev));
    if ($c !== 0) {
        throw new RuntimeException("创建专用库失败({$name}): " . implode("\n", $o));
    }
    return $name;
}
/** 构建独立应用实例，返回 [docroot, key] */
function buildInstance($php, $base, $dir, $dbName) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    exec('"' . $php . '" "' . $base . '/tests/url_http_setup.php" ' . escapeshellarg($dir) . ' ' . escapeshellarg($dbName) . ' 2>&1', $o, $c);
    if ($c !== 0) {
        throw new RuntimeException('构建独立实例失败: ' . implode("\n", $o));
    }
    $info = json_decode(end($o), true);
    if (!is_array($info) || empty($info['docroot']) || empty($info['key'])) {
        throw new RuntimeException('构建实例输出异常: ' . implode("\n", $o));
    }
    return [$info['docroot'], $info['key']];
}
function startServer($php, $args, $logFile) {
    $exe = (strpos($php, ' ') === false && strpos($php, '"') === false) ? $php : escapeshellarg($php);
    $cmd = $exe . ' ' . $args;
    $null = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN' ? 'NUL' : '/dev/null';
    $descriptors = [0 => ['file', $null, 'r'], 1 => ['file', $logFile, 'w'], 2 => ['file', $logFile, 'w']];
    // bypass_shell：pid 直接对应 php 进程，保证终止与清理可验证
    $proc = proc_open($cmd, $descriptors, $pipes, null, null, ['bypass_shell' => true]);
    if (!is_resource($proc)) {
        throw new RuntimeException('启动服务失败: ' . $cmd);
    }
    return $proc;
}
function stopServer($proc) {
    if (!is_resource($proc)) {
        return;
    }
    $status = proc_get_status($proc);
    $pid = isset($status['pid']) ? (int)$status['pid'] : 0;
    proc_terminate($proc);
    if ($pid > 0 && strtoupper(substr(PHP_OS, 0, 3)) === 'WIN') {
        exec("taskkill /F /T /PID {$pid} 2>nul");
    } else if ($pid > 0) {
        exec("kill -9 {$pid} 2>/dev/null");
    }
    proc_close($proc);
}
function waitPort($port, $timeoutSec = 20, $expectOpen = true) {
    $deadline = microtime(true) + $timeoutSec;
    while (microtime(true) < $deadline) {
        $probe = @fsockopen('127.0.0.1', $port, $errno, $errstr, 1);
        $open = $probe !== false;
        if ($probe) {
            fclose($probe);
        }
        if ($open === $expectOpen) {
            return true;
        }
        usleep(250000);
    }
    return false;
}
function rrmdir($dir) {
    if (!is_dir($dir)) return;
    $items = array_diff(scandir($dir), ['.', '..']);
    foreach ($items as $item) {
        $path = $dir . DIRECTORY_SEPARATOR . $item;
        is_dir($path) && !is_link($path) ? rrmdir($path) : @unlink($path);
    }
    @rmdir($dir);
}

$suffix = strtolower(uniqid('h'));
$portApp = (int)(getenv('URL_TEST_PORT_APP') ?: 8753);
$portMock = (int)(getenv('URL_TEST_PORT_MOCK') ?: 8754);
$portNotReady = (int)(getenv('URL_TEST_PORT_NOTREADY') ?: 8755);
foreach ([$portApp, $portMock, $portNotReady] as $p) {
    if (@fsockopen('127.0.0.1', $p, $errno, $errstr, 1) !== false) {
        fwrite(STDERR, "拒绝：端口 {$p} 已被占用\n");
        exit(1);
    }
}

// 既有库只读快照（如有）：本次运行绝不将其作为请求目标
$prevDbName = getenv('CRM_TEST_DB_NAME') ?: null;
$prevDbSnapshot = null;
if ($prevDbName && $prevDbName !== $wsDb['database'] && dbExists($pdo, $prevDbName)) {
    $prevDbSnapshot = snapshotDb($pdo, $prevDbName);
}

$tmpRoot = sys_get_temp_dir() . '/crm_url_http_' . $suffix;
$ownedDbs = [];
$docA = $docB = null;
$procs = [];
$failure = null;

try {
    // 1) 本次运行独占专用库（就绪目标）与未就绪库，创建即登记所有权
    $readyDb = createOwnedDb($pdo, $php, $base, "crm_url_ready_{$suffix}_test");
    $ownedDbs[] = $readyDb;
    $notReadyDb = createOwnedDb($pdo, $php, $base, "crm_url_notready_{$suffix}_test");
    $ownedDbs[] = $notReadyDb;
    $pdo->exec("ALTER TABLE `{$notReadyDb}`.`5kcrm_task` DROP COLUMN owner_version");

    // 2) 独立应用实例（副本配置指向各自专用库）
    list($docA, $keyA) = buildInstance($php, $base, $tmpRoot . '/app_ready', $readyDb);
    list($docB, $keyB) = buildInstance($php, $base, $tmpRoot . '/app_notready', $notReadyDb);

    // 3) 三台本地服务（应用进程不注入 TASK_NOTIFY_URL_KEY，密钥来自各自密钥文件）
    $procs['app'] = startServer($php, '-S 127.0.0.1:' . $portApp . ' -t ' . escapeshellarg($docA), $tmpRoot . '/server_app.log');
    $procs['notready'] = startServer($php, '-S 127.0.0.1:' . $portNotReady . ' -t ' . escapeshellarg($docB), $tmpRoot . '/server_notready.log');
    $mockLog = $tmpRoot . '/mock_webhook.log';
    putenv('MOCK_LOG=' . $mockLog);
    $procs['mock'] = startServer($php, '-S 127.0.0.1:' . $portMock . ' ' . escapeshellarg($base . '/tests/mock_webhook.php'), $tmpRoot . '/server_mock.log');

    foreach ([$portApp => 'app', $portNotReady => 'notready', $portMock => 'mock'] as $port => $name) {
        if (!waitPort($port)) {
            throw new RuntimeException("服务 {$name} 未在端口 {$port} 就绪");
        }
    }

    // 4) 断言脚本环境变量（目标=本次专用库；凭据由工作区配置派生，不硬编码）
    $envMap = [
        'APP_BASE_URL' => "http://127.0.0.1:{$portApp}/index.php/work/task_notify",
        'APP_NOTREADY_URL' => "http://127.0.0.1:{$portNotReady}/index.php/work/task_notify",
        'TASK_NOTIFY_URL_KEY' => $keyA,
        'KEY_NOTREADY' => $keyB,
        'KEY_FILE' => $docA . '/config/task_notify_key.local.php',
        'MOCK_LOG' => $mockLog,
        'MOCK_URL' => "http://127.0.0.1:{$portMock}/mock",
        'CRM_TEST_DB_NAME' => $readyDb,
        'CRM_TEST_DB_HOST' => $wsDb['hostname'],
        'CRM_TEST_DB_PORT' => $wsDb['hostport'],
        'CRM_TEST_DB_USER' => $wsDb['username'],
        'CRM_TEST_DB_PASS' => $wsDb['password'],
    ];
    $prevEnv = [];
    foreach ($envMap as $k => $v) {
        $prevEnv[$k] = getenv($k);
        putenv($k . '=' . $v);
    }
    exec('"' . $php . '" "' . $base . '/tests/task_notify_url_http_test.php" 2>&1', $testOut, $testExit);
    foreach ($envMap as $k => $v) {
        putenv($k . '=' . ($prevEnv[$k] === false ? '' : $prevEnv[$k]));
    }
    echo implode("\n", $testOut), "\n";
    if ($testExit !== 0) {
        throw new RuntimeException('HTTP 断言脚本失败（exit ' . $testExit . '）');
    }

    // 5) 既有库只读对照：数据与配置必须不变
    if ($prevDbSnapshot !== null) {
        $after = snapshotDb($pdo, $prevDbName);
        if ($after !== $prevDbSnapshot) {
            throw new RuntimeException('既有库快照对比失败：' . json_encode(['before' => $prevDbSnapshot, 'after' => $after]));
        }
        echo "prev-db-unchanged=1\n";
    } else {
        echo "prev-db-unchanged=skipped\n";
    }
} catch (Throwable $e) {
    $failure = $e;
}

// finally 语义：终止服务、销毁专用库与临时目录，并核验清理结果（不在 try 内 exit）
foreach ($procs as $proc) {
    stopServer($proc);
}
foreach ($ownedDbs as $db) {
    try {
        $pdo->exec("DROP DATABASE IF EXISTS `{$db}`");
    } catch (Throwable $e) {
        fwrite(STDERR, "清理专用库 {$db} 失败: " . $e->getMessage() . "\n");
        $failure = $failure ?: new RuntimeException('db cleanup failed');
    }
}
rrmdir($tmpRoot);

// 清理结果核验：端口全部关闭、临时目录与专用库均不存在
$cleanupProblems = [];
foreach ([$portApp, $portMock, $portNotReady] as $p) {
    if (!waitPort($p, 5, false)) {
        $cleanupProblems[] = "端口 {$p} 未关闭";
    }
}
if (is_dir($tmpRoot)) {
    $cleanupProblems[] = "临时目录未删除 {$tmpRoot}";
}
foreach ($ownedDbs as $db) {
    if (dbExists($pdo, $db)) {
        $cleanupProblems[] = "专用库未删除 {$db}";
    }
}

if ($failure !== null) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . "\n");
    exit(1);
}
if (!empty($cleanupProblems)) {
    fwrite(STDERR, "CLEANUP-FAIL: " . implode('; ', $cleanupProblems) . "\n");
    exit(1);
}
fwrite(STDOUT, "run_url_http_test: all stages passed (dedicated dbs destroyed, cleanup verified)\n");
exit(0);
