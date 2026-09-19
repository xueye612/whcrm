-- =====================================================================
-- 台账“扩展到演示版本”字段：precheck（只读检查，不做任何修改）
-- 目标：在执行 forward 前确认前置条件与当前列状态。
-- 背景：该迁移来自 codex/crm-cooperation-performance-20260807 基线（20260812），
--       生产库此前仅执行过 r2/r3 迁移，本列大概率尚未创建；执行前以此脚本确认，
--       不对生产数据库状态做任何推测。
-- 说明：forward 将字段追加到表尾（不使用 AFTER 子句，无其他列依赖）。
-- 停止条件：第 1 项不为 1（台账基础表缺失，先排查环境，勿执行 forward）。
-- =====================================================================

-- 1) customer_ledger 表存在性（expected: 1；为 0 时停止，排查环境）
SELECT COUNT(*) AS customer_ledger_exists
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_customer_ledger';

-- 2) demo_extension_required 列当前状态
--    （expected: 0 行 = 未创建，可执行 forward；1 行 = 已创建，forward 将跳过）
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT, IS_NULLABLE
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_customer_ledger'
   AND COLUMN_NAME = 'demo_extension_required';

-- 3) 信息性：当前已完成台账数量（迁移后这些行 demo_extension_required 保持 NULL=历史未选择）
SELECT COUNT(*) AS completed_ledgers
  FROM `5kcrm_customer_ledger`
 WHERE `status` = '已完成';
