-- =====================================================================
-- 奖惩“编辑候选/发放确认”权限规则：forward（幂等，可重复执行）
-- 在 crm/reward 规则树下新增 update（编辑候选）规则，供角色授权勾选。
-- 超级管理员无需该规则；授予该规则的角色将获得奖惩全量可见、编辑候选与发放确认能力
-- （数据范围由角色 type 决定，与现有权限体系一致）。不修改任何角色已有授权。
-- =====================================================================

SET @reward_parent_id := (
  SELECT `id` FROM `5kcrm_admin_rule`
  WHERE `types`=2 AND `name`='reward' AND `status`=1
  ORDER BY `id` ASC LIMIT 1
);

INSERT INTO `5kcrm_admin_rule` (`types`,`title`,`name`,`level`,`pid`,`status`)
SELECT 2,'编辑候选','update',3,@reward_parent_id,1
FROM DUAL
WHERE @reward_parent_id IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM `5kcrm_admin_rule`
    WHERE `types`=2 AND `pid`=@reward_parent_id AND `name`='update'
  );

SELECT IF(@reward_parent_id IS NULL, 'BLOCKED_REWARD_PARENT_NOT_FOUND', 'OK') AS migration_result;
