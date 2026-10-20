<?php
/**
 * 任务通知调度 HTTP 入口真实请求验证（独立实例 + 隔离库 + mock webhook）。
 *
 * 由 tests/run_url_http_test.php 编排调用（其负责：独立应用实例与 mock 服务器、
 * 未就绪实例、端口与环境变量）。本脚本只做夹具与断言：
 *   - 三入口路由/鉴权（无密钥、错误密钥、空配置、正确密钥）与 JSON 纯净性；
 *   - 鉴权拒绝前后业务数据不变（事件/任务/配置/mock 日志）；
 *   - 重复访问不重复发送、创建等待期最终负责人、未到 due_time 不发送；
 *   - 超时扫描与处理、baseline dry-run 不写/execute 抑制/写开关 403；
 *   - 未迁移实例（缺 owner_version）三入口 503。
 *
 * 隔离：CRM_TEST_DB_NAME + 一次性库标识校验；夹具仅限本脚本 marker 数据，
 *       webhook 配置快照并在 finally 恢复；密钥文件改动全部恢复。
 * 必需环境变量：APP_BASE_URL、APP_NOTREADY_URL、TASK_NOTIFY_URL_KEY、
 *   KEY_NOTREADY、KEY_FILE、MOCK_LOG、MOCK_URL、CRM_TEST_DB_NAME 及
 *   CRM_TEST_DB_HOST/USER/PASS/PORT（由编排方从工作区配置派生，避免硬编码）。
 */

$requiredEnv = ['APP_BASE_URL', 'APP_NOTREADY_URL', 'TASK_NOTIFY_URL_KEY', 'KEY_NOTREADY', 'KEY_FILE', 'MOCK_LOG', 'MOCK_URL', 'CRM_TEST_DB_NAME', 'CRM_TEST_DB_HOST', 'CRM_TEST_DB_USER', 'CRM_TEST_DB_PASS', 'CRM_TEST_DB_PORT'];
foreach ($requiredEnv as $e) {
    if (getenv($e) === false || getenv($e) === '') {
        fwrite(STDERR, "SKIP: 缺少环境变量 {$e}。请通过 php tests/run_url_http_test.php 编排运行。\n");
        exit(2);
    }
}
$appBase = getenv('APP_BASE_URL');
$notReadyBase = getenv('APP_NOTREADY_URL');
$keyReady = getenv('TASK_NOTIFY_URL_KEY');
$keyNotReady = getenv('KEY_NOTREADY');
$keyFile = getenv('KEY_FILE');
$mockLog = getenv('MOCK_LOG');
$mockUrl = getenv('MOCK_URL');

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8', getenv('CRM_TEST_DB_HOST'), getenv('CRM_TEST_DB_PORT'), getenv('CRM_TEST_DB_NAME')),
    getenv('CRM_TEST_DB_USER'),
    getenv('CRM_TEST_DB_PASS'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

// 一次性库标识校验：无标识（含误指业务库）即拒绝写入
try {
    $markerOk = $pdo->query("SELECT marker FROM 5kcrm_glm_test_marker WHERE id=1")->fetchColumn() === 'disposable-test-db';
} catch (\Throwable $e) {
    $markerOk = false;
}
if (!$markerOk) {
    fwrite(STDERR, "SKIP: 目标库缺少一次性测试标识（5kcrm_glm_test_marker），拒绝执行。\n");
    exit(2);
}

$checks = 0;
function uCheck($cond, $msg) { global $checks; if (!$cond) throw new RuntimeException('FAIL: ' . $msg); $checks++; }

/**
 * HTTP GET：检查传输错误；返回 [code, body]。不做任何前置字节剥离——
 * 响应必须是纯净 JSON（首字节 '{'），由调用方断言。
 */
function http($url) {
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    $body = curl_exec($ch);
    if ($body === false) {
        throw new RuntimeException('传输错误: ' . curl_error($ch) . ' @ ' . $url);
    }
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $body];
}
function jsonBody($body, $msg) {
    $data = json_decode($body, true);
    if (!is_array($data) || (isset($body[0]) && $body[0] !== '{')) {
        throw new RuntimeException("FAIL: {$msg}（响应非纯净 JSON）: " . substr($body, 0, 80));
    }
    return $data;
}
function mockCount($log, $substr) {
    if (!is_file($log)) return 0;
    $c = 0;
    foreach (file($log) as $line) {
        if (strpos($line, $substr) !== false) $c++;
    }
    return $c;
}
function setKeyFile($path, $urlKey, $allowWrite) {
    $content = "<?php\n// 临时验证配置（独立实例）\nreturn ['url_key' => '" . $urlKey . "', 'baseline_allow_write' => " . ($allowWrite ? 'true' : 'false') . "];\n";
    file_put_contents($path, $content);
}

$marker = 'URL-' . time() . '-' . rand(1000, 9999);
$origKeyFile = file_get_contents($keyFile);
$configSnapshot = $pdo->query("SELECT value FROM 5kcrm_crm_config WHERE name='dingtalk_task_notify'")->fetchColumn();
$webhookValue = json_encode(['webhook_url' => $mockUrl, 'secret' => '']);
$failure = null;

try {
    // 夹具（仅本 marker 数据；不改他人数据）
    $mkUser = function ($s) use ($pdo, $marker) {
        $pdo->prepare("INSERT INTO 5kcrm_admin_user (username,password,salt,realname,status,type,create_time) VALUES (?,?,?,?,'1','1',?)")
            ->execute([$marker . '-' . $s, 'x', 'x', '用户' . $s, time()]);
        return (int)$pdo->lastInsertId();
    };
    $mkTask = function ($mainUser, $stop = 0) use ($pdo, $marker) {
        $pdo->prepare("INSERT INTO 5kcrm_task (name,create_user_id,main_user_id,create_time,update_time,status,ishidden,is_archive,stop_time) VALUES (?,?,?,?,?,1,0,0,?)")
            ->execute([$marker . '-T', $mainUser, $mainUser, time(), time(), $stop]);
        return (int)$pdo->lastInsertId();
    };
    $createEvent = function ($taskId, $operator, $dueTime) use ($pdo) {
        $now = time();
        $cols = 'dedup_key,event_type,task_id,stop_time,operator_user_id,status,due_time,retry_count,next_attempt_time,claim_time,claim_token,sent_user_id,last_error,sent_time,create_time,update_time';
        $ph = implode(',', array_fill(0, 16, '?'));
        $pdo->prepare("INSERT INTO 5kcrm_task_notify_event ($cols) VALUES ($ph)")
            ->execute(['create:' . $taskId, 'create', $taskId, 0, $operator, 'pending', $dueTime, 0, 0, 0, '', 0, '', 0, $now, $now]);
    };
    $evRow = function ($dedupKey) use ($pdo) {
        return $pdo->query("SELECT status,sent_user_id FROM 5kcrm_task_notify_event WHERE dedup_key=" . $pdo->quote($dedupKey))->fetch(PDO::FETCH_ASSOC);
    };
    $taskEventCount = function () use ($pdo, $marker) {
        return (int)$pdo->query("SELECT COUNT(*) FROM 5kcrm_task_notify_event e JOIN 5kcrm_task t ON t.task_id=e.task_id WHERE t.name LIKE " . $pdo->quote($marker . '-T%'))->fetchColumn();
    };

    $ua = $mkUser('A');
    $ub = $mkUser('B');
    $uc = $mkUser('C');

    // ===== 0. 任何可执行请求前：webhook 指向 mock（快照原值供 finally 恢复）=====
    if ($configSnapshot === false) {
        $pdo->prepare("INSERT INTO 5kcrm_crm_config (name,value,description) VALUES ('dingtalk_task_notify',?,'测试')")->execute([$webhookValue]);
    } else {
        $pdo->prepare("UPDATE 5kcrm_crm_config SET value=? WHERE name='dingtalk_task_notify'")->execute([$webhookValue]);
    }
    @unlink($mockLog);

    // ===== A. 鉴权与路由（含 403 无副作用、空配置禁用、JSON 纯净）=====
    $snapEvents = (int)$pdo->query("SELECT COUNT(*) FROM 5kcrm_task_notify_event")->fetchColumn();
    $snapTasks = (int)$pdo->query("SELECT COUNT(*) FROM 5kcrm_task WHERE name LIKE " . $pdo->quote($marker . '-T%'))->fetchColumn();
    $snapMock = is_file($mockLog) ? filesize($mockLog) : 0;    list($code, $body) = http($appBase . '/process');
    uCheck($code === 403 && jsonBody($body, '无密钥')['code'] === 403, 'A: 无密钥 403');
    list($code, $body) = http($appBase . '/process?key=wrong');
    $j = jsonBody($body, '错误密钥');
    uCheck($code === 403 && $j['code'] === 403, 'A: 错误密钥 403');
    // 空配置禁用（改写独立实例密钥文件 → 403 未配置 → 恢复）
    setKeyFile($keyFile, '', true);
    list($code, $body) = http($appBase . '/process?key=anything');
    $j = jsonBody($body, '空配置');
    uCheck($code === 403 && strpos($j['msg'], '未配置') !== false, 'A: 空配置禁用 403');
    file_put_contents($keyFile, $origKeyFile);
    // 403 无副作用：事件/任务/配置/mock 均未变化
    uCheck((int)$pdo->query("SELECT COUNT(*) FROM 5kcrm_task_notify_event")->fetchColumn() === $snapEvents, 'A: 403 未写事件');
    uCheck((int)$pdo->query("SELECT COUNT(*) FROM 5kcrm_task WHERE name LIKE " . $pdo->quote($marker . '-T%'))->fetchColumn() === $snapTasks, 'A: 403 未写任务');
    uCheck($pdo->query("SELECT value FROM 5kcrm_crm_config WHERE name='dingtalk_task_notify'")->fetchColumn() === $webhookValue, 'A: 403 未改配置');
    uCheck((is_file($mockLog) ? filesize($mockLog) : 0) === $snapMock, 'A: 403 无 webhook 调用');
    // 正确密钥 + 多余参数（不接受调用方控制）
    list($code, $body) = http($appBase . '/process?key=' . $keyReady . '&limit=999&type=assign&to=5&user_id=1');
    $j = jsonBody($body, '正确密钥');
    uCheck($code === 200 && $j['code'] === 0 && isset($j['data']['process']['claimed']), 'A: 正确密钥 200 且返回统计');
    uCheck(isset($j['data']['scan_timeout']['registered']) && isset($j['data']['scan_before_due']['registered']), 'A: process 先完成两类扫描并返回统计');

    // ===== B. 重复访问不重复发送 =====
    $t1 = $mkTask($ua);
    $createEvent($t1, $ua, time() - 1);
    http($appBase . '/process?key=' . $keyReady);
    http($appBase . '/process?key=' . $keyReady);
    $ev1 = $evRow('create:' . $t1);
    uCheck($ev1['status'] === 'sent', 'B: 创建事件发送');
    uCheck(mockCount($mockLog, $marker . '-T') === 1, 'B: 两次 process 仅一次通知');

    // ===== C. 创建等待期最终负责人 =====
    $t2 = $mkTask($ua);
    $createEvent($t2, $ua, time() - 1);
    $pdo->prepare("UPDATE 5kcrm_task SET main_user_id=?, owner_version=owner_version+1, update_time=? WHERE task_id=?")
        ->execute([$uc, time(), $t2]);
    http($appBase . '/process?key=' . $keyReady);
    $ev2 = $evRow('create:' . $t2);
    uCheck($ev2['status'] === 'sent' && (int)$ev2['sent_user_id'] === $uc, 'C: 等待期最终负责人收到创建通知');

    // ===== C2. 未到 due_time 不发送 =====
    $t3 = $mkTask($ua);
    $createEvent($t3, $ua, time() + 300);
    http($appBase . '/process?key=' . $keyReady);
    $ev3 = $evRow('create:' . $t3);
    uCheck($ev3['status'] === 'pending', 'C2: 未到 due_time 保持 pending');
    uCheck(mockCount($mockLog, $marker . '-T') === 2, 'C2: 未到 due_time 不发送（仍只有 B/C 两条）');

    // ===== D. 截止扫描与处理（超时 + 到期前）=====
    $overdueStop = time() - 3600;
    $overdue = $mkTask($ua, $overdueStop);
    $beforeDueStop = time() + 1800; // 窗口内（30 分钟后截止）
    $beforeDueTask = $mkTask($ua, $beforeDueStop);
    list($code, $body) = http($appBase . '/scan?key=' . $keyReady);
    $j = jsonBody($body, 'scan');
    uCheck($code === 200 && ($j['data']['timeout']['registered'] ?? 0) >= 1, 'D: scan 登记超时事件');
    uCheck($evRow('timeout:' . $overdue . ':' . $overdueStop)['status'] === 'pending', 'D: 超时事件 pending');
    uCheck($evRow('before_due:' . $beforeDueTask . ':' . $beforeDueStop)['status'] === 'pending', 'D: scan 登记窗口内到期前事件');
    http($appBase . '/process?key=' . $keyReady);
    uCheck($evRow('timeout:' . $overdue . ':' . $overdueStop)['status'] === 'sent', 'D: process 发送超时通知');
    uCheck($evRow('before_due:' . $beforeDueTask . ':' . $beforeDueStop)['status'] === 'sent', 'D: process 发送到期前通知');
    $before = mockCount($mockLog, $marker . '-T');
    http($appBase . '/scan?key=' . $keyReady);
    http($appBase . '/process?key=' . $keyReady);
    uCheck(mockCount($mockLog, $marker . '-T') === $before, 'D: 重复 scan+process 不重复发送');

    // ===== E. baseline：dry-run 不写、execute 抑制、写开关 403（放最后避免抑制影响 D）=====
    $bStop = time() - 7200;
    $bTask = $mkTask($ua, $bStop);
    list($code, $body) = http($appBase . '/baseline?key=' . $keyReady);
    $j = jsonBody($body, 'baseline dry-run');
    uCheck($code === 200 && $j['data']['dry_run'] === true && $j['data']['registered'] >= 1, 'E: dry-run 统计但不写');
    uCheck($evRow('timeout:' . $bTask . ':' . $bStop) === false, 'E: dry-run 未写事件');
    list($code, $body) = http($appBase . '/baseline?key=' . $keyReady . '&execute=1');
    $j = jsonBody($body, 'baseline execute');
    uCheck($code === 200 && $j['data']['dry_run'] === false, 'E: execute=1 写入');
    $bev = $evRow('timeout:' . $bTask . ':' . $bStop);
    uCheck($bev !== false && $bev['status'] === 'suppressed', 'E: 历史超时样本被抑制（suppressed）');
    http($appBase . '/process?key=' . $keyReady);
    uCheck($evRow('timeout:' . $bTask . ':' . $bStop)['status'] === 'suppressed', 'E: 抑制事件不被发送');
    // 写开关关闭 → execute=1 403
    setKeyFile($keyFile, $keyReady, false);
    list($code, $body) = http($appBase . '/baseline?key=' . $keyReady . '&execute=1');
    $j = jsonBody($body, 'baseline locked');
    uCheck($code === 403 && strpos($j['msg'], '已关闭') !== false, 'E: 写开关关闭时 execute=1 403');
    file_put_contents($keyFile, $origKeyFile);

    // ===== F. 未迁移实例（缺 owner_version）：三入口 503，鉴权仍生效 =====
    list($code, $body) = http($notReadyBase . '/process');
    uCheck($code === 403, 'F: 未迁移实例无密钥仍 403');
    foreach (['process', 'scan', 'baseline'] as $act) {
        list($code, $body) = http($notReadyBase . '/' . $act . '?key=' . $keyNotReady);
        $j = jsonBody($body, "未迁移 {$act}");
        uCheck($code === 503 && $j['code'] === 503 && strpos($j['msg'], '未就绪') !== false, "F: 未迁移 {$act} 503 未就绪");
    }
} catch (Throwable $e) {
    $failure = $e;
}

// finally 语义：恢复配置与密钥文件、清理本 marker 夹具（不在 try 内 exit）
$cleanupErr = [];
try {
    if ($pdo->query("SELECT value FROM 5kcrm_crm_config WHERE name='dingtalk_task_notify'")->fetchColumn() === $webhookValue) {
        $st = $pdo->prepare("UPDATE 5kcrm_crm_config SET value=? WHERE name='dingtalk_task_notify'");
        $st->execute([$configSnapshot === false ? '' : $configSnapshot]);
        if ($configSnapshot === false) {
            // 原本无行则删除测试写入的行
            $pdo->exec("DELETE FROM 5kcrm_crm_config WHERE name='dingtalk_task_notify'");
        }
    }
} catch (Throwable $e) {
    $cleanupErr[] = 'config: ' . $e->getMessage();
}
try {
    if (file_get_contents($keyFile) !== $origKeyFile) {
        file_put_contents($keyFile, $origKeyFile);
    }
} catch (Throwable $e) {
    $cleanupErr[] = 'keyfile: ' . $e->getMessage();
}
try {
    $ids = $pdo->query("SELECT task_id FROM 5kcrm_task WHERE name LIKE " . $pdo->quote($marker . '-T%'))->fetchAll(PDO::FETCH_COLUMN);
    if ($ids) {
        $in = implode(',', array_map('intval', $ids));
        $pdo->exec("DELETE FROM 5kcrm_task_notify_event WHERE task_id IN ($in)");
        $pdo->exec("DELETE FROM 5kcrm_task WHERE task_id IN ($in)");
    }
    $pdo->exec("DELETE FROM 5kcrm_admin_user WHERE username LIKE " . $pdo->quote($marker . '-%'));
} catch (Throwable $e) {
    $cleanupErr[] = 'fixtures: ' . $e->getMessage();
}

if ($failure !== null) {
    fwrite(STDERR, 'FAIL: ' . $failure->getMessage() . "\n");
    exit(1);
}
if (!empty($cleanupErr)) {
    fwrite(STDERR, 'CLEANUP-FAIL: ' . implode('; ', $cleanupErr) . "\n");
    exit(1);
}
fwrite(STDOUT, "TaskNotify URL http test passed ($checks assertions, fixtures cleaned)\n");
exit(0);
