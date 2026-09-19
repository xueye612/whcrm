-- =====================================================================
-- 奖惩记录“发放确认”字段：precheck（只读检查，不做任何修改）
-- 目标：为 reward_candidate 增加独立发放字段（不改动现有 status 业务状态）：
--   issue_status    0 未发放 / 1 已发放
--   issued_time     发放确认时间（unix 秒，0=未确认）
--   issued_user_id  确认操作人（0=未确认）
--   issue_note      发放备注（可空串）
-- 前置依赖：
--   1. reward_candidate 表必须存在（P5 奖惩基础迁移）。
--   2. reward_candidate_audit 表必须存在（20260729_reward_audit_forward.sql）。
--      发放确认的审计日志写入该表，缺失时 issueConfirm 会在事务中失败。
--   3. 不依赖 update_user_id 等可选扩展字段：forward 不使用 AFTER 子句，
--      字段物理顺序不是业务要求（旧库缺少这些扩展列时同样可执行）。
-- =====================================================================

-- 1) reward_candidate 表存在性（expected: 1；为 0 时先执行 P5 奖惩基础迁移，不要执行本 forward）
SELECT COUNT(*) AS reward_candidate_exists
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate';

-- 2) reward_candidate_audit 表存在性
--    （expected: 1；为 0 时必须先执行 20260729_reward_audit_forward.sql 再回来执行本迁移）
SELECT COUNT(*) AS reward_candidate_audit_exists
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate_audit';

-- 3) 4 个发放字段当前状态（expected: 0 行 = 四列均未创建；存在部分列时 forward 会逐列补齐）
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate'
   AND COLUMN_NAME IN ('issue_status', 'issued_time', 'issued_user_id', 'issue_note')
 ORDER BY FIELD(COLUMN_NAME, 'issue_status', 'issued_time', 'issued_user_id', 'issue_note');

-- 4) 既有奖惩扩展字段状态（信息性：本迁移不依赖它们，无论是否存在均可执行）
SELECT COLUMN_NAME
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate'
   AND COLUMN_NAME IN ('rule_id', 'stage_name', 'manual_rule_id', 'update_user_id');
