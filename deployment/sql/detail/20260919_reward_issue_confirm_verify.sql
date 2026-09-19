-- =====================================================================
-- 奖惩记录“发放确认”字段：verify（只读校验）
-- 校验点：
--   1. 四列全部创建且定义正确（类型、默认值、非空）
--   2. reward_candidate_audit 表存在（发放审计写入目标）
--   3. 历史数据未被回填（issue_status=1 行数符合预期）
-- =====================================================================

-- 1) 列数量（expected: cnt = 4）
SELECT COUNT(*) AS issue_columns_created
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate'
   AND COLUMN_NAME IN ('issue_status', 'issued_time', 'issued_user_id', 'issue_note');

-- 2) 列定义逐项校验（expected 括号内注明；顺序固定便于对照）
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE,
       CASE COLUMN_NAME
         WHEN 'issue_status'   THEN IF(COLUMN_TYPE = 'tinyint(1)' AND COLUMN_DEFAULT = '0' AND IS_NULLABLE = 'NO', 'OK', 'MISMATCH')
         WHEN 'issued_time'    THEN IF(COLUMN_TYPE = 'int(11)' AND COLUMN_DEFAULT = '0' AND IS_NULLABLE = 'NO', 'OK', 'MISMATCH')
         WHEN 'issued_user_id' THEN IF(COLUMN_TYPE = 'int(11)' AND COLUMN_DEFAULT = '0' AND IS_NULLABLE = 'NO', 'OK', 'MISMATCH')
         WHEN 'issue_note'     THEN IF(COLUMN_TYPE = 'varchar(500)' AND COLUMN_DEFAULT = '' AND IS_NULLABLE = 'NO', 'OK', 'MISMATCH')
         ELSE 'UNEXPECTED_COLUMN'
       END AS definition_check
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate'
   AND COLUMN_NAME IN ('issue_status', 'issued_time', 'issued_user_id', 'issue_note')
 ORDER BY FIELD(COLUMN_NAME, 'issue_status', 'issued_time', 'issued_user_id', 'issue_note');

-- 3) reward_candidate_audit 存在（expected: 1；为 0 时 issueConfirm 的审计写入会失败）
SELECT COUNT(*) AS reward_candidate_audit_exists
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate_audit';

-- 4) 历史数据未被回填：迁移刚执行完应为 0；
--    上线后人工确认过发放的已发放行数属正常业务数据，需与操作日志核对。
SELECT COUNT(*) AS issued_rows
  FROM `5kcrm_reward_candidate`
 WHERE `issue_status` = 1;
