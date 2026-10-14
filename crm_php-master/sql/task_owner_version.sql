-- ----------------------------------------------------------------------
-- 任务负责人变更版本（分配通知按“任务+变更版本”去重的版本来源）
-- 部署：在 CRM 数据库执行；幂等可重复执行。
-- 语义：owner_version 由负责人变更入口在同一 UPDATE 语句内原子递增
--   （Task::updateDetTask / Ledger::syncLedgerTaskOnUpdate），真实、单调、并发安全。
-- 未部署本列时通知功能退化为按 update_time 秒级版本（同一秒内多次变更合并为
-- 一次通知，仍通知最终负责人），部署本列后恢复逐次变更通知。
-- ----------------------------------------------------------------------
SET @has_owner_version := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = '5kcrm_task'
    AND COLUMN_NAME = 'owner_version'
);
SET @ddl := IF(
  @has_owner_version = 0,
  'ALTER TABLE `5kcrm_task` ADD COLUMN `owner_version` INT(11) NOT NULL DEFAULT 0 COMMENT ''负责人变更版本（与负责人变更同语句原子递增）'' AFTER `ishidden`',
  'SELECT ''owner_version already exists'''
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
