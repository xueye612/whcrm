-- =====================================================================
-- 奖惩“编辑候选/发放确认”权限规则：precheck（只读检查，不做任何修改）
-- 背景：统一权限口径后，超级管理员之外的奖惩管理员通过 crm/reward/update 权限
--       获得“全量可见 + 编辑候选 + 发放确认”能力；当前规则树缺少该规则，
--       角色授权界面无从勾选，需要本迁移补充（超级管理员无需该规则）。
-- =====================================================================

-- 1) 奖惩规则父节点存在（expected: 1）
SELECT COUNT(*) AS reward_parent_exists
  FROM `5kcrm_admin_rule`
 WHERE `types` = 2 AND `name` = 'reward' AND `status` = 1;

-- 2) update 规则当前状态（expected: 0 = 尚未创建）
SELECT `id`, `name`, `status`
  FROM `5kcrm_admin_rule`
 WHERE `types` = 2 AND `name` = 'update'
   AND `pid` = (SELECT `id` FROM `5kcrm_admin_rule` WHERE `types` = 2 AND `name` = 'reward' AND `status` = 1 ORDER BY `id` ASC LIMIT 1);
