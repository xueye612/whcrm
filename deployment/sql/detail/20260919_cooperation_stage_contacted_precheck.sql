-- =====================================================================
-- 合作阶段枚举新增“已联系”：precheck（只读检查，不做任何修改）
-- 目标：在执行 forward 前确认前置条件与当前枚举状态
-- 业务口径：主流程调整为 初筛 → 已核实 → 已联系 → 有效联系 → 洽谈中 → 已合作
--   - “已联系”只表示已经发生联系尝试或初步联系，不等于“有效联系”
--   - 不批量修改任何客户数据；不反向恢复历史“已联系”数据（已无法可靠区分）
-- =====================================================================

-- 1) 配置表存在性
SELECT COUNT(*) AS admin_field_table_exists
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_admin_field';

-- 2) cooperation_stage 字段配置存在
SELECT field_id, `field`, `setting`, `options`
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage';

-- 3) 当前是否已包含“已联系”（已包含则 forward 将跳过，天然幂等）
SELECT COUNT(*) AS already_has_contacted
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `setting` LIKE '%已联系%';

-- 4) 相邻模式检查：forward 依赖“已核实”与“有效联系”相邻（\n 连接）
SELECT COUNT(*) AS adjacency_setting_ok
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `setting` LIKE '%已核实\n有效联系%';

SELECT COUNT(*) AS adjacency_options_ok
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `options` LIKE '%已核实,有效联系%';

-- 5) 提示：若 2 无记录（旧库尚未拥有该字段配置），需先执行历史迁移 20260807 再执行本次 forward；
--    若 4 无记录且 3 无记录，说明枚举顺序与预期不符，请人工核对后再执行。
