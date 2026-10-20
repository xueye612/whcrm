-- ----------------------------------------------------------------------
-- 任务截止时间 17:00 迁移：核验查询（配合 crm_php-master/tools/migrate_task_due_time.php --verify）
-- 以下查询均为只读；将 <batch_id> 替换为目标批次。
-- ----------------------------------------------------------------------

-- 1. 批次概览：登记数量与事件处置分布
SELECT batch_id, COUNT(*) AS migrated,
       SUM(event_action = 'suppressed_inserted') AS suppressed_inserted,
       MIN(FROM_UNIXTIME(old_stop_time)) AS oldest_old,
       MAX(FROM_UNIXTIME(new_stop_time)) AS latest_new
FROM 5kcrm_task_due_time_migration
WHERE batch_id = '<batch_id>';

-- 2. 核对结果：任务表当前截止时间与批次写入值一致的行数（未漂移）
SELECT COUNT(*) AS intact
FROM 5kcrm_task_due_time_migration m
JOIN 5kcrm_task t ON t.task_id = m.task_id
WHERE m.batch_id = '<batch_id>' AND t.stop_time = m.new_stop_time;

-- 3. 漂移清单：迁移后被业务再次改期的任务（回滚时将进入冲突清单，不会回滚）
SELECT m.task_id, FROM_UNIXTIME(m.new_stop_time) AS batch_written,
       FROM_UNIXTIME(t.stop_time) AS current_value
FROM 5kcrm_task_due_time_migration m
JOIN 5kcrm_task t ON t.task_id = m.task_id
WHERE m.batch_id = '<batch_id>' AND t.stop_time <> m.new_stop_time;

-- 4. 通知事件衔接核对：本批次插入的新版本隔离事件仍为 suppressed（未发送）
SELECT COUNT(*) AS still_suppressed
FROM 5kcrm_task_due_time_migration m
JOIN 5kcrm_task_notify_event e ON e.dedup_key = CONCAT('timeout:', m.task_id, ':', m.new_stop_time)
WHERE m.batch_id = '<batch_id>' AND m.event_action = 'suppressed_inserted' AND e.status = 'suppressed';

-- 5. 残余候选：仍存在未迁移到 17:00 且活跃的任务（应为 0）
SELECT COUNT(*) AS remaining_candidates
FROM 5kcrm_task
WHERE status <> 5 AND ishidden = 0 AND is_archive = 0 AND stop_time > 0
  AND FROM_UNIXTIME(stop_time + 0) IS NOT NULL
  AND DATE_FORMAT(FROM_UNIXTIME(stop_time), '%H:%i:%s') <> '17:00:00';
