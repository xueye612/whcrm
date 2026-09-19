-- =====================================================================
-- 合作阶段枚举新增“已联系”：forward（幂等，可重复执行）
-- 目标顺序：初筛、已核实、已联系、有效联系、洽谈中、已合作、暂缓、不适合、无法联系
-- 约束：
--   1. 只更新 crm_customer 自定义字段配置（admin_field.setting / options）
--   2. 不批量修改任何客户数据（cooperation_stage 保持原值）
--   3. 不尝试反向恢复历史上被 20260807 归并为“已核实”的“已联系”数据
--   4. 幂等：REPLACE 的匹配模式在已插入“已联系”后不再命中，重复执行无副作用
-- =====================================================================

-- setting 为换行分隔：已核实\n有效联系 → 已核实\n已联系\n有效联系
UPDATE `5kcrm_admin_field`
   SET `setting` = REPLACE(`setting`, '已核实\n有效联系', '已核实\n已联系\n有效联系'),
       `update_time` = UNIX_TIMESTAMP()
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `setting` LIKE '%已核实\n有效联系%';

-- options 为逗号分隔：已核实,有效联系 → 已核实,已联系,有效联系
UPDATE `5kcrm_admin_field`
   SET `options` = REPLACE(`options`, '已核实,有效联系', '已核实,已联系,有效联系'),
       `update_time` = UNIX_TIMESTAMP()
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `options` LIKE '%已核实,有效联系%';
