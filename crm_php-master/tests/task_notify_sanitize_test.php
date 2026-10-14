<?php
/**
 * 调度入口错误日志脱敏行为测试（模拟密钥，不读取真实密钥）。
 *
 * 子模式（--case=N --key=<模拟密钥>）：实例化控制器（无构造），对含密钥/URL/
 * 手机号的模拟异常消息调用 sanitizeForLog，输出处理结果（HEX 编码避免日志二次污染）。
 * 父模式：逐场景以子进程运行（方法内 static 缓存按进程隔离），断言完整密钥与
 * 可识别片段（字母前缀/后缀）均不出现在输出，URL/长数字串被通用脱敏。
 */

$base = dirname(__DIR__);

if (isset($argv[1]) && strpos($argv[1], '--case=') === 0) {
    $case = (int)substr($argv[1], strlen('--case='));
    $simKey = substr($argv[2], strlen('--key='));
    putenv('TASK_NOTIFY_URL_KEY=' . $simKey);

    define('APP_PATH', $base . '/application/');
    define('CONF_PATH', $base . '/config/');
    define('RUNTIME_PATH', $base . '/runtime/');
    require $base . '/thinkphp/base.php';
    \think\Loader::addNamespace('app', APP_PATH);
    require THINK_PATH . 'helper.php';
    require APP_PATH . 'common.php';
    restore_error_handler();

    $ref = new ReflectionClass(\app\work\controller\TaskNotify::class);
    $ctl = $ref->newInstanceWithoutConstructor();
    $m = $ref->getMethod('sanitizeForLog');
    $m->setAccessible(true);

    $messages = [
        'boom ' . $simKey . ' tail',
        'connect to https://oapi.dingtalk.com/robot/send?access_token=' . $simKey . ' failed',
        'phone 13812345678 and key tail ' . $simKey,
    ];
    foreach ($messages as $i => $msg) {
        $out = $m->invoke($ctl, new \Exception($msg));
        echo "case{$case}msg{$i}=" . bin2hex($out) . "\n";
    }
    exit(0);
}

$cases = [
    // 字母前缀 + 长数字段 + 字母后缀：修复前数字段先被替换导致完整密钥匹配失败、字母残留
    'abc' . str_repeat('9', 20) . 'xyz',
    // 纯字母密钥
    'zzsecretsecretzz',
    // 纯数字密钥
    str_repeat('7', 64),
];
$checks = 0;
$failure = null;
function sCheck($cond, $msg) { global $checks; if (!$cond) throw new RuntimeException('FAIL: ' . $msg); $checks++; }

try {
    foreach ($cases as $idx => $simKey) {
        $cmd = '"' . PHP_BINARY . '" "' . __FILE__ . '" --case=' . $idx . ' --key=' . escapeshellarg($simKey);
        exec($cmd . ' 2>&1', $out, $code);
        if ($code !== 0) {
            throw new RuntimeException("case {$idx} 子进程失败: " . implode("\n", $out));
        }
        $hexLines = [];
        foreach ($out as $line) {
            if (preg_match('/^case(\d+)msg(\d+)=([0-9a-f]+)$/', $line, $mm)) {
                $hexLines[(int)$mm[2]] = hex2bin($mm[3]);
            }
        }
        if (count($hexLines) !== 3) {
            throw new RuntimeException("case {$idx} 输出不完整");
        }
        foreach ($hexLines as $i => $sanitized) {
            sCheck(strpos($sanitized, $simKey) === false, "case{$idx}msg{$i}: 完整密钥不出现在日志");
            if (substr($simKey, 0, 3) === 'abc') {
                sCheck(strpos($sanitized, 'abc') === false, "case{$idx}msg{$i}: 字母前缀片段不残留");
                sCheck(strpos($sanitized, 'xyz') === false, "case{$idx}msg{$i}: 字母后缀片段不残留");
            }
            if (substr($simKey, 0, 2) === 'zz') {
                sCheck(strpos($sanitized, 'secret') === false, "case{$idx}msg{$i}: 纯字母密钥片段不残留");
            }
            if ($i === 1) {
                sCheck(strpos($sanitized, 'https://') === false && strpos($sanitized, 'oapi') === false, "case{$idx}msg{$i}: URL 被脱敏");
                sCheck(strpos($sanitized, '[url]') !== false, "case{$idx}msg{$i}: URL 替换为 [url]");
            }
            if ($i === 2) {
                sCheck(strpos($sanitized, '13812345678') === false, "case{$idx}msg{$i}: 手机号被脱敏");
                sCheck(strpos($sanitized, '[digits]') !== false, "case{$idx}msg{$i}: 长数字串替换为 [digits]");
            }
        }
    }
} catch (Throwable $e) {
    $failure = $e;
}

if ($failure !== null) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . "\n");
    exit(1);
}
fwrite(STDOUT, "TaskNotify sanitize test passed ($checks assertions, simulated keys only)\n");
exit(0);
