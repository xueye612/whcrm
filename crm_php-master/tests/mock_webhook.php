<?php
/**
 * mock 钉钉 webhook（HTTP 入口验证用）：记录 POST body，返回 errcode=0。不向真实群发送。
 * 日志路径：env MOCK_LOG 优先，否则 系统临时目录/mock_webhook.log。
 *
 * 用法：MOCK_LOG=... php -S 127.0.0.1:8754 tests/mock_webhook.php
 */
$log = getenv('MOCK_LOG') ?: sys_get_temp_dir() . '/mock_webhook.log';
$body = file_get_contents('php://input');
file_put_contents($log, date('c') . ' ' . strlen($body) . 'b ' . $body . "\n", FILE_APPEND);
$resp = '{"errcode":0,"errmsg":"ok"}';
header('Content-Type: application/json; charset=utf-8');
header('Content-Length: ' . strlen($resp));
header('Connection: close');
echo $resp;
