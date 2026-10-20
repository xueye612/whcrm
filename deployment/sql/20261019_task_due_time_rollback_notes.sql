-- ----------------------------------------------------------------------
-- 任务截止时间 17:00 迁移：回滚说明
-- ----------------------------------------------------------------------

回滚入口（推荐）：使用迁移工具的回滚命令，仅处理"截止时间仍为本批次写入值"
的任务，已被后续业务改期的任务进入冲突清单、不会回滚：

    php crm_php-master/tools/migrate_task_due_time.php --rollback --batch=<batch_id>

回滚行为：
1. 条件更新：UPDATE 5kcrm_task SET stop_time = old_stop_time
   WHERE task_id = ? AND stop_time = new_stop_time（仅本批次审计行）；
   不满足条件的行进入冲突清单（用户迁移后主动修改不得被撤销）。
2. 通知事件清理：删除本批次插入且仍为 suppressed 的新版本 timeout 隔离事件
   （event_action='suppressed_inserted'）；旧版本事件在迁移中未被改动，
   回滚后旧 stop_time 恢复，扫描/发送前校验自然重新生效。
3. 审计表保留（回滚不删除审计行；工具以批次状态标记 rollback）。

人工回滚（不推荐，仅工具不可用时）：
1. 按审计表逐行条件还原 stop_time（严禁无条件批量 UPDATE）；
2. 删除本批次插入的 suppressed 事件：
   DELETE e FROM 5kcrm_task_notify_event e
   JOIN 5kcrm_task_due_time_migration m
     ON e.dedup_key = CONCAT('timeout:', m.task_id, ':', m.new_stop_time)
   WHERE m.batch_id = '<batch_id>' AND m.event_action = 'suppressed_inserted'
     AND e.status = 'suppressed';
3. 如确认彻底放弃迁移功能，可 DROP TABLE 5kcrm_task_due_time_migration。

回滚前置：与执行时相同——暂停通知扫描/处理调度，确认无在途发送。
