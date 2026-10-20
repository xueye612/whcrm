<?php
/**
 * 任务截止时间统一迁移工具：将活跃任务的截止时间从原日期任意时刻调整到
 * 该日 17:00:00（Asia/Shanghai），并衔接钉钉通知事件，避免重复/漏发提醒。
 *
 * 用法（在仓库根目录执行；连接 crm_php-master/config/database.php 指向的库）：
 *   php crm_php-master/tools/migrate_task_due_time.php                          # dry-run（默认）
 *   php crm_php-master/tools/migrate_task_due_time.php --execute [--executed-by=姓名]
 *   php crm_php-master/tools/migrate_task_due_time.php --verify   --batch=<batch_id>
 *   php crm_php-master/tools/migrate_task_due_time.php --rollback --batch=<batch_id>
 *
 * 候选条件：status<>5（未完成）、ishidden=0（未删除）、is_archive=0（未归档）、
 * stop_time>0；保持本地日期，改到该日 17:00。原本即 17:00 的行不重写。
 * 无截止时间不补日期；取消/暂缓任务的通知排除规则不受影响（迁移只改时间）。
 *
 * 执行保护：
 *   - 逐行条件更新（WHERE stop_time=旧值 AND 状态仍活跃），并发改期/完成的
 *     行不覆盖，进入冲突清单；
 *   - 逐任务事务 + 审计表 5kcrm_task_due_time_migration 持久化批次/旧新值/事件处置；
 *   - 通知衔接：新截止时间已过去的任务插入新版本 timeout suppressed 隔离事件
 *     （继承基线语义，避免“零点变 17:00”重复超期提醒）；旧版本 pending/failed
 *     事件不改动——发送前 stop_time 版本校验自然取消，回滚后自然恢复生效。
 *     新截止仍在未来的任务由既有扫描按新时间登记（before_due/timeout）。
 *   - 重复执行幂等：已迁移行不满足候选条件（17:00 被排除），审计表批次唯一。
 *
 * 执行前置（运维）：暂停通知扫描/处理调度（URL 或 CLI），确认无在途发送
 * （task_notify_event 无 sending 行），迁移完成后再恢复。本工具不访问网络、
 * 不发送任何通知。
 */

date_default_timezone_set('Asia/Shanghai');

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "仅允许 CLI 执行\n");
    exit(1);
}

$args = array_slice($argv, 1);
$mode = 'dry-run';
$batch = '';
$executedBy = '';
foreach ($args as $arg) {
    if ($arg === '--execute') $mode = 'execute';
    elseif ($arg === '--verify') $mode = 'verify';
    elseif ($arg === '--rollback') $mode = 'rollback';
    elseif (strpos($arg, '--batch=') === 0) $batch = trim(substr($arg, 8));
    elseif (strpos($arg, '--executed-by=') === 0) $executedBy = trim(substr($arg, 14));
    else { fwrite(STDERR, "未知参数：{$arg}\n"); exit(1); }
}
if (in_array($mode, ['verify', 'rollback'], true) && $batch === '') {
    fwrite(STDERR, "--verify/--rollback 需要 --batch=<batch_id>\n");
    exit(1);
}

$base = dirname(__DIR__);
$config = require $base . '/config/database.php';
// 环境变量可覆盖目标库（测试/指定实例）；默认使用 config/database.php 的业务库
$dbname = getenv('CRM_MIGRATE_DB_NAME') ?: (string)$config['database'];

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8', $config['hostname'], $config['hostport'], $dbname),
    $config['username'],
    $config['password'],
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
);

$tablePrefix = '5kcrm_';
$auditTable = $tablePrefix . 'task_due_time_migration';
$eventTable = $tablePrefix . 'task_notify_event';
$taskTable = $tablePrefix . 'task';

function tableExists(PDO $pdo, $name)
{
    return (bool)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . $pdo->quote($name))->fetchColumn();
}

$hasAudit = tableExists($pdo, $auditTable);
$hasEvent = tableExists($pdo, $eventTable);
if (!$hasAudit && $mode !== 'dry-run') {
    fwrite(STDERR, "拒绝：审计表 {$auditTable} 不存在，请先执行 deployment/sql/20261019_task_due_time_forward.sql\n");
    exit(1);
}
if (!$hasEvent && $mode === 'execute') {
    fwrite(STDERR, "警告：{$eventTable} 不存在（通知未启用），迁移将跳过通知事件衔接\n");
}

function newStopTime($oldTs)
{
    return strtotime(date('Y-m-d', $oldTs) . ' 17:00:00');
}

function isDefaultTime($ts)
{
    return date('H:i:s', $ts) === '17:00:00';
}

/** 旧 stop_time 版本是否存在 timeout 事件（任意状态） */
function hasOldTimeoutEvent(PDO $pdo, $eventTable, $taskId, $oldTs)
{
    $stmt = $pdo->prepare("SELECT id FROM {$eventTable} WHERE event_type='timeout' AND task_id=? AND stop_time=? LIMIT 1");
    $stmt->execute([$taskId, $oldTs]);
    return (bool)$stmt->fetchColumn();
}

if ($mode === 'dry-run') {
    echo "=== 截止时间 17:00 迁移 dry-run（库：{$dbname}）===\n";
    $rows = $pdo->query("SELECT task_id, stop_time, status FROM {$taskTable}
        WHERE status <> 5 AND ishidden = 0 AND is_archive = 0 AND stop_time > 0
        ORDER BY stop_time ASC")->fetchAll(PDO::FETCH_ASSOC);
    $candidates = [];
    foreach ($rows as $r) {
        if (isDefaultTime((int)$r['stop_time'])) continue; // 已是 17:00 无需改写
        $candidates[] = $r;
    }
    $now = time();
    $dist = [];
    $pastWithEvent = 0; $pastNoEvent = 0; $futureCnt = 0; $inWindowToday = 0;
    $samples = [];
    foreach ($candidates as $r) {
        $old = (int)$r['stop_time'];
        $new = newStopTime($old);
        $day = date('Y-m-d', $old);
        $dist[$day] = ($dist[$day] ?? 0) + 1;
        if ($new > $now) {
            $futureCnt++;
            // 当天 16:00–17:00 窗口内（迁移后可在下一轮扫描收到到期前提醒）
            if (date('Y-m-d', $new) === date('Y-m-d', $now) && $new - $now <= 3600 && $new > $now) {
                $inWindowToday++;
            }
        } else {
            if ($hasEvent && hasOldTimeoutEvent($pdo, $eventTable, (int)$r['task_id'], $old)) $pastWithEvent++;
            else $pastNoEvent++;
        }
    }
    ksort($dist);
    echo "候选任务总数（活跃且有截止、非 17:00）: " . count($candidates) . "\n";
    echo "其中：新截止时间仍在未来 = {$futureCnt}；新截止时间已过去 = " . ($pastWithEvent + $pastNoEvent) . "\n";
    echo "  - 新截止已过去且旧版本已有 timeout 事件（继承隔离，不重复提醒）: {$pastWithEvent}\n";
    echo "  - 新截止已过去且无旧版本事件（按基线隔离处理，不补发历史积压）: {$pastNoEvent}\n";
    echo "当天 16:00–17:00 窗口内未到期任务（迁移后下一轮扫描发到期前提醒）: {$inWindowToday}\n";
    echo "\n原截止日期分布（Top 15，另含每日数量）：\n";
    arsort($dist);
    $i = 0;
    foreach ($dist as $day => $cnt) {
        echo "  {$day}: {$cnt}\n";
        if (++$i >= 15) break;
    }
    echo "\n脱敏样本（前 8 条：task_id / 旧→新，不含任务名称）：\n";
    foreach (array_slice($candidates, 0, 8) as $r) {
        $old = (int)$r['stop_time'];
        printf("  #%d  %s → %s\n", $r['task_id'], date('Y-m-d H:i', $old), date('Y-m-d H:i:s', newStopTime($old)));
    }
    echo "\ndry-run 不写库。执行：php " . $argv[0] . " --execute\n";
    echo "执行前请暂停通知扫描/处理调度并确认无在途发送（{$eventTable} 无 sending 行）。\n";
    exit(0);
}

if ($mode === 'execute') {
    echo "=== 截止时间 17:00 迁移执行（库：{$dbname}）===\n";
    $sending = $hasEvent ? (int)$pdo->query("SELECT COUNT(*) FROM {$eventTable} WHERE status='sending'")->fetchColumn() : 0;
    if ($sending > 0) {
        fwrite(STDERR, "拒绝：{$eventTable} 存在 {$sending} 条 sending 在途事件，请先暂停调度并等待处理完成\n");
        exit(1);
    }
    $batchId = date('YmdHis') . '-' . substr(bin2hex(random_bytes(4)), 0, 8);
    $now = time();
    echo "批次：{$batchId}\n";

    $rows = $pdo->query("SELECT task_id, stop_time, status FROM {$taskTable}
        WHERE status <> 5 AND ishidden = 0 AND is_archive = 0 AND stop_time > 0
        ORDER BY task_id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $migrated = 0; $conflicts = 0; $suppressed = 0; $skipped = 0; $noEventTable = 0;
    $conflictSamples = [];

    $upd = $pdo->prepare("UPDATE {$taskTable} SET stop_time = ? WHERE task_id = ? AND stop_time = ? AND status <> 5 AND ishidden = 0 AND is_archive = 0");
    $insAudit = $pdo->prepare("INSERT INTO {$auditTable} (batch_id, task_id, old_stop_time, new_stop_time, event_action, executed_by, create_time) VALUES (?,?,?,?,?,?,?)");
    $insEvent = $hasEvent ? $pdo->prepare("INSERT INTO {$eventTable}
        (dedup_key, event_type, task_id, stop_time, operator_user_id, status, due_time, retry_count, next_attempt_time, claim_time, claim_token, sent_user_id, last_error, sent_time, create_time, update_time)
        VALUES (?, 'timeout', ?, ?, 0, 'suppressed', ?, 0, 0, 0, '', 0, ?, 0, ?, ?)") : null;

    foreach ($rows as $r) {
        $taskId = (int)$r['task_id'];
        $old = (int)$r['stop_time'];
        if (isDefaultTime($old)) { $skipped++; continue; } // 已 17:00 幂等跳过
        $new = newStopTime($old);
        $pdo->beginTransaction();
        try {
            $upd->execute([$new, $taskId, $old]);
            if ($upd->rowCount() !== 1) {
                $pdo->rollBack();
                $conflicts++;
                if (count($conflictSamples) < 8) $conflictSamples[] = $taskId;
                continue;
            }
            $eventAction = 'none';
            // 新截止已过去 → 插入新版本隔离事件（suppressed），避免扫描按新时间重复发超期提醒
            if ($new <= $now) {
                if ($insEvent) {
                    try {
                        $insEvent->execute([
                            'timeout:' . $taskId . ':' . $new, $taskId, $new, $now,
                            '截止时间17点迁移批次' . $batchId . ' 隔离（防重复超期提醒）', $now, $now
                        ]);
                        $eventAction = 'suppressed_inserted';
                        $suppressed++;
                    } catch (\PDOException $dup) {
                        if ($dup->getCode() === '23000') {
                            // 已存在同版本事件：保留既有事件，回滚时不得误删
                            $eventAction = 'suppressed_existing';
                        } else {
                            throw $dup;
                        }
                    }
                } else {
                    $noEventTable++;
                }
            }
            $insAudit->execute([$batchId, $taskId, $old, $new, $eventAction, $executedBy, $now]);
            $pdo->commit();
            $migrated++;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $e;
        }
    }

    echo "完成：迁移 {$migrated} 条（通知隔离事件插入 {$suppressed} 条），冲突跳过 {$conflicts} 条，原本 17:00 跳过 {$skipped} 条\n";
    if ($noEventTable > 0) echo "警告：{$noEventTable} 条新截止已过去的任务因通知表未部署未做事件隔离\n";
    if ($conflicts > 0) echo "冲突样本（并发变更，未覆盖）：" . implode(', ', $conflictSamples) . "\n";
    echo "核验：php " . $argv[0] . " --verify --batch={$batchId}\n";
    echo "回滚：php " . $argv[0] . " --rollback --batch={$batchId}\n";
    exit(0);
}

if ($mode === 'verify') {
    echo "=== 截止时间 17:00 迁移核验（批次：{$batch}，库：{$dbname}）===\n";
    $cnt = (int)$pdo->query("SELECT COUNT(*) FROM {$auditTable} WHERE batch_id = " . $pdo->quote($batch))->fetchColumn();
    if ($cnt === 0) { fwrite(STDERR, "批次不存在或无记录\n"); exit(1); }
    $intact = (int)$pdo->query("SELECT COUNT(*) FROM {$auditTable} m JOIN {$taskTable} t ON t.task_id = m.task_id
        WHERE m.batch_id = " . $pdo->quote($batch) . " AND t.stop_time = m.new_stop_time")->fetchColumn();
    $drift = $cnt - $intact;
    $sup = $hasEvent ? (int)$pdo->query("SELECT COUNT(*) FROM {$auditTable} m JOIN {$eventTable} e
        ON e.dedup_key = CONCAT('timeout:', m.task_id, ':', m.new_stop_time)
        WHERE m.batch_id = " . $pdo->quote($batch) . " AND m.event_action = 'suppressed_inserted' AND e.status = 'suppressed'")->fetchColumn() : 0;
    $supMarked = (int)$pdo->query("SELECT COUNT(*) FROM {$auditTable} WHERE batch_id = " . $pdo->quote($batch) . " AND event_action = 'suppressed_inserted'")->fetchColumn();
    echo "批次登记：{$cnt}；任务表截止仍为批次写入值：{$intact}；已被后续业务改期：{$drift}\n";
    echo "隔离事件仍为 suppressed：{$sup} / 标记插入 {$supMarked}\n";
    echo $drift === 0 ? "核验通过：无漂移\n" : "注意：存在漂移记录（迁移后用户主动修改，属正常业务变更，回滚时进入冲突清单）\n";
    exit(0);
}

// rollback
echo "=== 截止时间 17:00 迁移回滚（批次：{$batch}，库：{$dbname}）===\n";
$cnt = (int)$pdo->query("SELECT COUNT(*) FROM {$auditTable} WHERE batch_id = " . $pdo->quote($batch))->fetchColumn();
if ($cnt === 0) { fwrite(STDERR, "批次不存在或无记录\n"); exit(1); }
$sending = $hasEvent ? (int)$pdo->query("SELECT COUNT(*) FROM {$eventTable} WHERE status='sending'")->fetchColumn() : 0;
if ($sending > 0) {
    fwrite(STDERR, "拒绝：存在 {$sending} 条 sending 在途事件，请先暂停调度并等待处理完成\n");
    exit(1);
}
$rollbackRows = $pdo->prepare("SELECT m.task_id, m.old_stop_time, m.new_stop_time, m.event_action
    FROM {$auditTable} m WHERE m.batch_id = ? ORDER BY m.id ASC");
$rollbackRows->execute([$batch]);
$rolled = 0; $rollbackConflicts = 0; $rolledTaskIds = [];
$rollbackUpdate = $pdo->prepare("UPDATE {$taskTable} SET stop_time = ?
    WHERE task_id = ? AND stop_time = ? AND status <> 5 AND ishidden = 0 AND is_archive = 0");
foreach ($rollbackRows->fetchAll(PDO::FETCH_ASSOC) as $m) {
    $pdo->beginTransaction();
    try {
        $rollbackUpdate->execute([(int)$m['old_stop_time'], (int)$m['task_id'], (int)$m['new_stop_time']]);
        if ($rollbackUpdate->rowCount() !== 1) {
            $pdo->rollBack();
            $rollbackConflicts++;
            continue;
        }
        if ($hasEvent && $m['event_action'] === 'suppressed_inserted') {
            $delOne = $pdo->prepare("DELETE FROM {$eventTable} WHERE dedup_key = ? AND status = 'suppressed'");
            $delOne->execute(['timeout:' . (int)$m['task_id'] . ':' . (int)$m['new_stop_time']]);
        }
        $pdo->commit();
        $rolled++;
        $rolledTaskIds[] = (int)$m['task_id'];
    } catch (\Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
$delEvent = 0;
echo "回滚完成：还原截止时间 {$rolled} 条；删除本批次未发送的隔离事件按成功还原任务处理；冲突（已改期/已完成/已归档）未回滚 {$rollbackConflicts} 条\n";
echo "审计行保留（工具批次可追溯）。恢复调度前请核验：--verify --batch={$batch}\n";
exit(0);
