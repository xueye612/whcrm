-- =====================================================================
-- 奖惩记录“发放确认”字段：forward（幂等，可重复执行，MySQL 5.7 可执行）
-- 为 reward_candidate 增加独立发放字段；不修改现有 status / 审计 / 冲销结构，
-- 不回填历史数据（历史记录全部保持 issue_status=0 未发放）。
-- 兼容性：
--   - 不使用 AFTER 子句：不依赖 update_user_id 等可选扩展字段，
--     字段追加到表尾即可，物理顺序不是业务要求；
--   - MySQL 5.7 无 ADD COLUMN IF NOT EXISTS，用 information_schema 判断后动态执行；
--   - 前置：reward_candidate 与 reward_candidate_audit 表必须存在
--     （审计表缺失时请先执行 20260729_reward_audit_forward.sql）。
-- =====================================================================

-- issue_status：0 未发放，1 已发放
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issue_status'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issue_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT ''发放状态 0未发放 1已发放''',
  'SELECT ''issue_status already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- issued_time：发放确认时间
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issued_time'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issued_time` int(11) NOT NULL DEFAULT 0 COMMENT ''发放确认时间''',
  'SELECT ''issued_time already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- issued_user_id：确认操作人
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issued_user_id'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issued_user_id` int(11) NOT NULL DEFAULT 0 COMMENT ''发放确认操作人''',
  'SELECT ''issued_user_id already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- issue_note：发放备注
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issue_note'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issue_note` varchar(500) NOT NULL DEFAULT '''' COMMENT ''发放确认备注''',
  'SELECT ''issue_note already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 迁移结果：四列全部创建才输出 OK（不依赖审计表；审计表由前置迁移保证）
SELECT IF((
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = '5kcrm_reward_candidate'
    AND COLUMN_NAME IN ('issue_status', 'issued_time', 'issued_user_id', 'issue_note')
) = 4, 'OK', 'BLOCKED_ISSUE_COLUMNS_INCOMPLETE') AS migration_result;

-- 审计表缺失时显式警告，不静默声称部署成功
SELECT IF((
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = '5kcrm_reward_candidate_audit'
) = 1, 'AUDIT_TABLE_OK', 'AUDIT_TABLE_MISSING_RUN_20260729_REWARD_AUDIT_FORWARD') AS audit_table_check;

-- 历史记录保持“未发放”：默认值 0 已保证，不做任何 UPDATE 回填。
