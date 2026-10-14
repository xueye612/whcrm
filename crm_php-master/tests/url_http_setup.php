<?php
/**
 * 构建独立的 CRM 应用实例目录（HTTP 调度入口验证用）。
 *
 * 用法：php tests/url_http_setup.php <目标docroot目录> <目标库名>
 * 输出：JSON {docroot, key}（key 为生成的调度密钥，仅本进程持有）
 *
 * 隔离：目标目录为空/不存在的新目录；复制工作区 config/*.php 后仅改写
 * 副本中的 database.name 与 cache.type（本地无 redis 扩展时用 file）；
 * 写入独立密钥文件（url_key 随机 64 hex、baseline_allow_write=true）；
 * index.php 固定 APP_PATH/RUNTIME_PATH 指向临时目录、CONF_PATH 指向副本，
 * 加载工作区 thinkphp/start.php。不修改工作区任何文件。
 */

$base = dirname(__DIR__);
if ($argc < 3) {
    fwrite(STDERR, "用法: php tests/url_http_setup.php <docroot> <dbname>\n");
    exit(1);
}
list(, $docroot, $dbName) = $argv;
if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "拒绝：非法库名 {$dbName}\n");
    exit(1);
}
if (is_dir($docroot) && glob($docroot . '/*')) {
    fwrite(STDERR, "拒绝：目标目录非空 {$docroot}\n");
    exit(1);
}
@mkdir($docroot . '/config', 0755, true);
@mkdir($docroot . '/runtime', 0755, true);
if (!is_dir($docroot . '/config') || !is_dir($docroot . '/runtime')) {
    fwrite(STDERR, "无法创建目录 {$docroot}\n");
    exit(1);
}

// 1) 复制工作区全部配置到副本（路由等保持一致）
foreach (glob($base . '/config/*.php') as $cfgFile) {
    copy($cfgFile, $docroot . '/config/' . basename($cfgFile));
}

// 2) 副本 database.php 指向目标库（二进制安全替换，避免编码破坏）
$dbFile = $docroot . '/config/database.php';
$dbContent = file_get_contents($dbFile);
$dbPatched = preg_replace('/([\'"]database[\'"]\s*=>\s*[\'"])[^\'"]*([\'"])/', '${1}' . $dbName . '${2}', $dbContent, 1);
if ($dbPatched === null || $dbPatched === $dbContent) {
    fwrite(STDERR, "database.php 副本改写失败\n");
    exit(1);
}
file_put_contents($dbFile, $dbPatched);

// 3) 副本 config.php：cache 改 file（验证环境无 redis 扩展），debug 开
$cfgFile = $docroot . '/config/config.php';
$cfgContent = file_get_contents($cfgFile);
$cfgPatched = preg_replace("/([\'\"]type[\'\"]\s*=>\s*[\'\"])(redis|file)([\'\"])/", '${1}file${3}', $cfgContent, 1, $count);
if ($cfgPatched === null || $count < 1) {
    fwrite(STDERR, "config.php 副本改写失败\n");
    exit(1);
}
file_put_contents($cfgFile, $cfgPatched);

// 4) 独立密钥文件（不入工作区；url_key 随机，baseline 写入开关默认开启供验证）
$key = bin2hex(random_bytes(32));
$keyFileContent = "<?php\n// 临时验证配置（独立实例）\nreturn ['url_key' => '{$key}', 'baseline_allow_write' => true];\n";
file_put_contents($docroot . '/config/task_notify_key.local.php', $keyFileContent);

// 5) 独立入口：APP_PATH 指向真实应用代码，CONF/RUNTIME 指向临时目录
$appPath = str_replace('\\', '/', $base) . '/application/';
$thinkPath = str_replace('\\', '/', $base) . '/thinkphp/start.php';
$indexContent = "<?php\n"
    . "define('APP_PATH', '{$appPath}');\n"
    . "define('CONF_PATH', __DIR__ . '/config/');\n"
    . "define('RUNTIME_PATH', __DIR__ . '/runtime/');\n"
    . "require '{$thinkPath}';\n";
file_put_contents($docroot . '/index.php', $indexContent);

// 6) 自检：副本语法有效
foreach (['database.php', 'config.php', 'task_notify_key.local.php'] as $f) {
    exec('"' . PHP_BINARY . '" -l ' . escapeshellarg($docroot . '/config/' . $f) . ' 2>&1', $o, $c);
    if ($c !== 0) {
        fwrite(STDERR, "副本 {$f} 语法错误: " . implode("\n", $o) . "\n");
        exit(1);
    }
}

echo json_encode(['docroot' => str_replace('\\', '/', $docroot), 'key' => $key], JSON_UNESCAPED_SLASHES), "\n";
exit(0);
