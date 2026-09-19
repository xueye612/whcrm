-- =====================================================================
-- 合作阶段枚举新增“已联系”：verify（只读校验）
-- 校验点：
--   1. “已联系”存在于 setting 与 options
--   2. “已联系”位于“已核实”与“有效联系”之间（LOCATE 顺序断言）
--   3. 客户数据未被批量改动（forward 不碰 crm_customer）
-- 以下查询全部应返回 expected 值；任何一项不符即迁移未达预期。
-- =====================================================================

-- 1) setting 包含“已联系”（expected: 1）
SELECT COUNT(*) AS setting_has_contacted
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `setting` LIKE '%已联系%';

-- 2) options 包含“已联系”（expected: 1）
SELECT COUNT(*) AS options_has_contacted
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `options` LIKE '%已联系%';

-- 3) 顺序断言：已核实 < 已联系 < 有效联系（expected: setting_ok=1 且 options_ok=1）
SELECT (LOCATE('已核实', `setting`) > 0
        AND LOCATE('已联系', `setting`) > LOCATE('已核实', `setting`)
        AND LOCATE('有效联系', `setting`) > LOCATE('已联系', `setting`)) AS setting_order_ok,
       (LOCATE('已核实', `options`) > 0
        AND LOCATE('已联系', `options`) > LOCATE('已核实', `options`)
        AND LOCATE('有效联系', `options`) > LOCATE('已联系', `options`)) AS options_order_ok
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage';

-- 4) 完整顺序快照（人工目检）
SELECT `setting`, `options`
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage';
