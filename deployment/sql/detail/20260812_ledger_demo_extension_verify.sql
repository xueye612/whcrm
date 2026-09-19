-- =====================================================================
-- 台账“扩展到演示版本”字段：verify（forward 执行后验证）
-- 期望：migration_result = OK；列定义 TINYINT(1)、NULLABLE=YES、DEFAULT=NULL。
-- 停止条件：migration_result 不为 OK（列未创建）时禁止部署代码，
--           回到 forward 排查（forward 幂等，可修复后重试）。
-- 说明：字段位于表尾（无 AFTER 定位），不校验物理列顺序。
-- =====================================================================

SELECT IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = '5kcrm_customer_ledger'
      AND COLUMN_NAME = 'demo_extension_required') = 1,
  'OK', 'BLOCKED_COLUMN_MISSING') AS migration_result;

-- 列定义细节（期望 TINYINT(1)、NULLABLE=YES、DEFAULT=NULL）
SELECT COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_customer_ledger'
   AND COLUMN_NAME = 'demo_extension_required';

-- 信息性：历史已完成台账保持 NULL（未选择），新完成台账应为 0/1
SELECT
  (SELECT COUNT(*) FROM `5kcrm_customer_ledger` WHERE `demo_extension_required` IS NULL) AS null_rows,
  (SELECT COUNT(*) FROM `5kcrm_customer_ledger` WHERE `demo_extension_required` = 1) AS required_yes,
  (SELECT COUNT(*) FROM `5kcrm_customer_ledger` WHERE `demo_extension_required` = 0) AS required_no;
