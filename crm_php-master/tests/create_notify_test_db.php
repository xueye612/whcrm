<?php
/**
 * 一键创建一次性通知/授权行为测试库（带一次性库标识，不触碰业务库）。
 *
 * 用法：php tests/create_notify_test_db.php <目标库名> [--force]
 *
 * 保护（拒绝执行而非删除）：
 *   - 库名必须匹配 ^crm_[a-z0-9_]*test[a-z0-9_]*$（受控测试命名）；
 *   - 目标等于 config/database.php 的业务库名 → 拒绝；
 *   - 目标库已存在：默认报错不删除；--force 仅当库内存在一次性标识表
 *     5kcrm_glm_test_marker 时才允许重建，无标识一律拒绝。
 * 创建后写入并回读验证标识表；行为测试会校验该标识后才允许运行。
 */

$argvFlags = isset($argv) ? $argv : [];
$target = isset($argvFlags[1]) ? trim($argvFlags[1]) : '';
$force = in_array('--force', $argvFlags, true);

if ($target === '' || $target === '--force') {
    fwrite(STDERR, "用法: php tests/create_notify_test_db.php <目标库名> [--force]\n");
    exit(1);
}
$base = dirname(__DIR__);
$config = require $base . '/config/database.php';
$businessDb = (string)$config['database'];
// 业务库优先拒绝（先于命名规则，给出明确原因）
if ($target === $businessDb) {
    fwrite(STDERR, "拒绝：目标库 {$target} 是配置中的业务库（config/database.php）\n");
    exit(1);
}
if (!preg_match('/^crm_[a-z0-9_]*test[a-z0-9_]*$/', $target)) {
    fwrite(STDERR, "拒绝：测试库名必须形如 crm_*test*（受控命名），收到 {$target}\n");
    exit(1);
}

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;charset=utf8', $config['hostname'], $config['hostport']),
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$envDb = getenv('CRM_TEST_DB_NAME');
if ($envDb && $envDb !== $target) {
    fwrite(STDERR, "拒绝：CRM_TEST_DB_NAME={$envDb} 与目标库 {$target} 不一致\n");
    exit(1);
}

// 已有库：默认报错不删除；--force 仅对带一次性标识的库放行
$exists = $pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = " . $pdo->quote($target))->fetchColumn();
if ($exists) {
    if (!$force) {
        fwrite(STDERR, "拒绝：库 {$target} 已存在，默认不删除。如确为一次性测试库，加 --force（仅当库内存在测试标识时生效）\n");
        exit(1);
    }
    $hasMarker = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = " . $pdo->quote($target) . " AND TABLE_NAME = '5kcrm_glm_test_marker'")->fetchColumn();
    if (!(int)$hasMarker) {
        fwrite(STDERR, "拒绝：库 {$target} 已存在且无一次性测试标识（5kcrm_glm_test_marker），不删除\n");
        exit(1);
    }
    $pdo->exec("DROP DATABASE `{$target}`");
}

$pdo->exec("CREATE DATABASE `{$target}` CHARACTER SET utf8");
$pdo->exec("USE `{$target}`");
$pdo->exec(file_get_contents($base . '/sql/crm180.sql'));

// 从 P0 迁移提取 task_workflow 建表语句（行为测试 join 依赖该表）
$p0 = file_get_contents(dirname($base) . '/deployment/sql/20260724_p0_forward_migration.sql');
if (!preg_match('/CREATE TABLE IF NOT EXISTS `5kcrm_task_workflow`.*?ENGINE=InnoDB[^;]*;/s', $p0, $m)) {
    fwrite(STDERR, "未能在 P0 迁移中找到 task_workflow 建表语句\n");
    exit(1);
}
$pdo->exec($m[0]);
$pdo->exec(file_get_contents($base . '/sql/task_notify_event.sql'));

// 负责人变更版本列（分配通知按变更版本去重的版本来源）
$hasOwnerVersion = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='5kcrm_task' AND COLUMN_NAME='owner_version'")->fetchColumn();
if (!(int)$hasOwnerVersion) {
    $pdo->exec("ALTER TABLE 5kcrm_task ADD COLUMN owner_version INT(11) NOT NULL DEFAULT 0 COMMENT '负责人变更版本（与负责人变更同语句原子递增）'");
}
// 财务授权维度：为 crm_team 增加 finance_auth 列（存在则跳过）
$hasFa = $pdo->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='5kcrm_crm_team' AND COLUMN_NAME='finance_auth'")->fetchColumn();
if (!(int)$hasFa) {
    $pdo->exec("ALTER TABLE 5kcrm_crm_team ADD COLUMN finance_auth tinyint(1) NOT NULL DEFAULT 0");
}

// 写入并回读验证一次性库标识
$pdo->exec("CREATE TABLE 5kcrm_glm_test_marker (id INT PRIMARY KEY, marker VARCHAR(50) NOT NULL, create_time INT NOT NULL)");
$pdo->exec("INSERT INTO 5kcrm_glm_test_marker (id, marker, create_time) VALUES (1, 'disposable-test-db', " . time() . ")");
$verified = $pdo->query("SELECT marker FROM 5kcrm_glm_test_marker WHERE id = 1")->fetchColumn();
if ($verified !== 'disposable-test-db') {
    fwrite(STDERR, "标识表写入后验证失败\n");
    exit(1);
}

echo "test db `{$target}` ready, tables=" . count($pdo->query("SHOW TABLES")->fetchAll()) . ", marker=verified\n";
