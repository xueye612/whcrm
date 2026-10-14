<?php
/**
 * create_notify_test_db 保护逻辑负例测试。
 *
 * 保护验证（不删除任何既有数据库）：
 *   - 业务库名 / 不合规命名 → 拒绝执行且业务库仍存在；
 *   - 已有库默认拒绝删除；--force 仅对带一次性标识的库放行；
 *   - 已有库无标识时 --force 仍拒绝；
 *   - 全新合规目标 → 创建并写入/验证标识；
 *   - CRM_TEST_DB_NAME 与目标不一致 → 拒绝。
 *
 * 隔离与清理：
 *   - 所有探测库均使用运行期唯一名称，且创建前确认不存在；
 *   - 每个库创建后立即记录所有权（断言失败也不遗漏清理）；
 *   - finally 统一清理本次创建的库；清理完成后验证本次探测库全部消失、
 *     既有库（开始时快照）全部仍在；成功输出在清理验证之后，任何清理
 *     失败/残留均以非零退出（不使用 try 内 exit 跳过 finally）。
 */

$base = dirname(__DIR__);
$config = require $base . '/config/database.php';
$businessDb = (string)$config['database'];
$php = PHP_BINARY;
$script = $base . '/tests/create_notify_test_db.php';

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8', $config['hostname'], $config['hostport']),
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$checks = 0;
function gCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}
function dbExists(PDO $pdo, $name) {
    return (bool)$pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $pdo->quote($name))->fetchColumn();
}
function allDatabases(PDO $pdo) {
    return $pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA")->fetchAll(PDO::FETCH_COLUMN);
}
function runTool($php, $script, $target, array $extra = [], $envDb = null) {
    $cmd = '"' . $php . '" "' . $script . '" ' . escapeshellarg($target);
    foreach ($extra as $e) {
        $cmd .= ' ' . $e;
    }
    $prevEnv = getenv('CRM_TEST_DB_NAME');
    // 非环境变量负例时清空 CRM_TEST_DB_NAME，避免继承外层环境导致工具误判“不一致”
    putenv('CRM_TEST_DB_NAME=' . ($envDb !== null ? $envDb : ''));
    exec($cmd . ' 2>&1', $out, $code);
    putenv('CRM_TEST_DB_NAME=' . ($prevEnv === false ? '' : $prevEnv));
    return [$code, implode("\n", $out)];
}

// 运行期唯一探测库名（创建前逐一确认不存在）
$suffix = strtolower(uniqid('g'));
$probeName = "crm_probe_{$suffix}_test";
$noMarkerName = "crm_nomarker_{$suffix}_test";
$freshName = "crm_fresh_{$suffix}_test";
$envMismatchName = "crm_env_{$suffix}_test";
foreach ([$probeName, $noMarkerName, $freshName, $envMismatchName] as $n) {
    if (dbExists($pdo, $n)) {
        fwrite(STDERR, "探测库 {$n} 已存在，拒绝复用，终止测试\n");
        exit(1);
    }
}
$createdByThisRun = [];
$registerCreated = function ($name) use (&$createdByThisRun) {
    $createdByThisRun[] = $name;
};

$preDatabases = allDatabases($pdo);
$failure = null;

try {
    // 1. 业务库名 → 拒绝且业务库仍在（不发生任何删除）
    list($code, $out) = runTool($php, $script, $businessDb);
    gCheck($code === 1 && strpos($out, '业务库') !== false, 'guard: 业务库名被拒绝（exit 1）');
    gCheck(dbExists($pdo, $businessDb), 'guard: 业务库仍存在（未被删除）');

    // 2. 不合规命名（无 test 字样）→ 拒绝（命名检查先于任何创建动作）
    list($code, $out) = runTool($php, $script, 'crm_prod_backup');
    gCheck($code === 1 && strpos($out, '受控命名') !== false, 'guard: 不合规命名被拒绝');

    // 3. 已有库默认拒绝删除；带标识 + --force 才允许重建（探测库由本脚本创建）
    $pdo->exec("CREATE DATABASE `{$probeName}` CHARACTER SET utf8");
    $registerCreated($probeName); // 创建即记录所有权
    $pdo->exec("USE `{$probeName}`");
    $pdo->exec("CREATE TABLE 5kcrm_glm_test_marker (id INT PRIMARY KEY, marker VARCHAR(50) NOT NULL, create_time INT NOT NULL)");
    $pdo->exec("INSERT INTO 5kcrm_glm_test_marker VALUES (1, 'disposable-test-db', 0)");
    list($code, $out) = runTool($php, $script, $probeName);
    gCheck($code === 1 && strpos($out, '默认不删除') !== false, 'guard: 已有库默认拒绝删除');
    gCheck(dbExists($pdo, $probeName), 'guard: 已有库未被删除');
    list($code, $out) = runTool($php, $script, $probeName, ['--force']);
    gCheck($code === 0 && strpos($out, 'marker=verified') !== false, 'guard: 带标识库 --force 可重建并验证标识');

    // 4. 已有库无标识 → --force 仍拒绝（探测库由本脚本创建，不含标识）
    $pdo->exec("CREATE DATABASE `{$noMarkerName}` CHARACTER SET utf8");
    $registerCreated($noMarkerName); // 创建即记录所有权
    list($code, $out) = runTool($php, $script, $noMarkerName, ['--force']);
    gCheck($code === 1 && strpos($out, '无一次性测试标识') !== false, 'guard: 无标识库 --force 仍拒绝');
    gCheck(dbExists($pdo, $noMarkerName), 'guard: 无标识库未被删除');

    // 5. 全新合规目标（已确认不存在）→ 创建并验证标识（创建成功即记录所有权）
    list($code, $out) = runTool($php, $script, $freshName);
    gCheck($code === 0, 'guard: 全新合规目标创建成功');
    $registerCreated($freshName); // 断言前记录，失败也不遗漏清理
    gCheck(strpos($out, 'marker=verified') !== false, 'guard: 建库输出包含标识验证');
    gCheck(dbExists($pdo, $freshName), 'guard: 全新目标库存在');
    $markerVal = $pdo->query("SELECT marker FROM `{$freshName}`.`5kcrm_glm_test_marker` WHERE id=1")->fetchColumn();
    gCheck($markerVal === 'disposable-test-db', 'guard: 标识表内容正确');

    // 6. CRM_TEST_DB_NAME 与目标不一致 → 拒绝（拒绝发生在任何创建动作之前）
    list($code, $out) = runTool($php, $script, $envMismatchName, [], 'crm_other_test');
    gCheck($code === 1 && strpos($out, '不一致') !== false, 'guard: 环境变量与目标不一致被拒绝');
    gCheck(!dbExists($pdo, $envMismatchName), 'guard: 拒绝路径未创建任何库');
} catch (Throwable $e) {
    $failure = $e;
}

// finally 语义：无论成败统一清理本次创建的探测库
$cleanupErrors = [];
foreach ($createdByThisRun as $db) {
    try {
        if (dbExists($pdo, $db)) {
            $pdo->exec("DROP DATABASE `{$db}`");
        }
    } catch (Throwable $e) {
        $cleanupErrors[] = $db . ': ' . $e->getMessage();
    }
}

// 清理后核验：本次探测库全部不存在，既有库（开始时快照）全部仍在
$leftover = [];
foreach ($createdByThisRun as $db) {
    if (dbExists($pdo, $db)) {
        $leftover[] = $db;
    }
}
$missingPre = array_diff($preDatabases, allDatabases($pdo));

if ($failure !== null) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . "\n");
    exit(1);
}
if (!empty($cleanupErrors) || !empty($leftover) || !empty($missingPre)) {
    if ($cleanupErrors) {
        fwrite(STDERR, 'CLEANUP-FAIL: ' . implode('; ', $cleanupErrors) . "\n");
    }
    if ($leftover) {
        fwrite(STDERR, 'CLEANUP-LEFTOVER: ' . implode(', ', $leftover) . "\n");
    }
    if ($missingPre) {
        fwrite(STDERR, 'PREEXISTING-MISSING: ' . implode(', ', $missingPre) . "\n");
    }
    exit(1);
}

fwrite(STDOUT, "create_notify_test_db guard test passed ($checks assertions, cleanup verified: " . count($createdByThisRun) . " probe dbs removed, " . count($preDatabases) . " preexisting dbs intact)\n");
exit(0);
