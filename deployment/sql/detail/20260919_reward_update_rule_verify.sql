-- =====================================================================
-- 奖惩“编辑候选/发放确认”权限规则：verify（只读校验）
-- =====================================================================

-- expected: cnt = 1 且 status = 1
SELECT COUNT(*) AS update_rule_created
  FROM `5kcrm_admin_rule`
 WHERE `types` = 2 AND `name` = 'update' AND `level` = 3 AND `status` = 1
   AND `pid` = (SELECT `id` FROM `5kcrm_admin_rule` WHERE `types` = 2 AND `name` = 'reward' AND `status` = 1 ORDER BY `id` ASC LIMIT 1);

-- 已获授权的角色数（信息性：0 表示尚无角色勾选，超级管理员不受影响）
SELECT COUNT(*) AS groups_with_update_rule
  FROM `5kcrm_admin_group`
 WHERE FIND_IN_SET((
         SELECT `id` FROM `5kcrm_admin_rule`
         WHERE `types` = 2 AND `name` = 'update' AND `level` = 3 AND `status` = 1
           AND `pid` = (SELECT `id` FROM `5kcrm_admin_rule` WHERE `types` = 2 AND `name` = 'reward' AND `status` = 1 ORDER BY `id` ASC LIMIT 1)
       ), TRIM(BOTH ',' FROM `rules`));
