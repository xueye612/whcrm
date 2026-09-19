-- =====================================================================
-- r4 数据库发布入口 2/3：forward（按安全依赖顺序汇总全部幂等迁移）
-- =====================================================================
-- 覆盖 r4 全部 6 组迁移（语句与 deployment/sql/detail/ 明细脚本逐字一致，仅合并入口）：
--   1. 20260915_work_user_unique_member   项目成员去重 + (work_id,user_id) 唯一索引
--   2. 20260919_reward_update_rule        奖惩"编辑候选/发放确认"权限规则行
--   3. 20260919_reward_issue_confirm      奖惩发放确认四字段（表尾追加，无 AFTER）
--   4. 20260812_ledger_demo_extension     台账"扩展到演示版本"字段（表尾追加，无 AFTER）
--   5. 20260919_cooperation_stage_contacted 合作阶段枚举插入"已联系"
--   6. 20260902_reward_occurred_time_backfill 历史奖惩 occurred_time 回填（唯一数据回写项，最后执行）
--
-- 执行方式：MySQL 5.7 客户端或数据库管理工具直接整文件执行（utf8）。
--
-- 【使用规则】
--   1. 必须已完成数据库全量备份（见部署说明"零"）；
--   2. 必须先执行 r4_precheck.sql 且 precheck_result = 'OK'，否则禁止执行本文件；
--   3. 本文件幂等，可整体重复执行：生产已执行过的 r2/r3 迁移（第 1/2/3/5 组）
--      会自动跳过，不重复造字段、不改动既有数据；
--   4. 任一语句报错（非"skip/already exists"提示）时停止，排查修复后可整体重跑；
--   5. 执行完成后必须运行 r4_verify.sql，r4_verify_result = 'OK' 才允许部署代码。
--
-- 顺序说明：先结构与约束（去重+索引），再权限规则与字段，再枚举配置，
-- 数据回填（不可精确按行回退）放最后。
-- =====================================================================

-- #####################################################################
-- 组 1/6：项目成员唯一约束（20260915_work_user_unique_member）
-- #####################################################################
SET SESSION group_concat_max_len := 1048576;

DELETE wu FROM `5kcrm_work_user` wu
JOIN (
  SELECT t.`work_id`, t.`user_id`,
         SUBSTRING_INDEX(GROUP_CONCAT(t.`id` ORDER BY t.`types` DESC, t.`id` ASC), ',', 1) AS keep_id
  FROM `5kcrm_work_user` t
  GROUP BY t.`work_id`, t.`user_id`
  HAVING COUNT(*) > 1
) d ON d.`work_id` = wu.`work_id` AND d.`user_id` = wu.`user_id` AND d.`keep_id` <> wu.`id`;

SET @idx_exists := (
  SELECT COUNT(DISTINCT `index_name`)
  FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = '5kcrm_work_user'
    AND `index_name` = 'uk_work_user_work_user'
);
SET @ddl := IF(@idx_exists = 0,
  'ALTER TABLE `5kcrm_work_user` ADD UNIQUE INDEX `uk_work_user_work_user` (`work_id`, `user_id`)',
  'SELECT ''index already exists'' AS info');
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT IF((
  SELECT COUNT(DISTINCT `index_name`)
  FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = '5kcrm_work_user'
    AND `index_name` = 'uk_work_user_work_user'
) = 1, 'OK', 'BLOCKED_INDEX_NOT_CREATED') AS migration_result_group1;

-- #####################################################################
-- 组 2/6：奖惩“编辑候选/发放确认”权限规则（20260919_reward_update_rule）
-- #####################################################################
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

SELECT IF(@reward_parent_id IS NULL, 'BLOCKED_REWARD_PARENT_NOT_FOUND', 'OK') AS migration_result_group2;

-- #####################################################################
-- 组 3/6：奖惩发放确认字段（20260919_reward_issue_confirm）
-- 注：字段追加表尾，不使用 AFTER 子句；历史记录保持 issue_status=0 不回填。
-- #####################################################################
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issue_status'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issue_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT ''发放状态 0未发放 1已发放''',
  'SELECT ''issue_status already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issued_time'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issued_time` int(11) NOT NULL DEFAULT 0 COMMENT ''发放确认时间''',
  'SELECT ''issued_time already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issued_user_id'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issued_user_id` int(11) NOT NULL DEFAULT 0 COMMENT ''发放确认操作人''',
  'SELECT ''issued_user_id already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'issue_note'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `5kcrm_reward_candidate` ADD COLUMN `issue_note` varchar(500) NOT NULL DEFAULT '''' COMMENT ''发放确认备注''',
  'SELECT ''issue_note already exists'' AS info');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SELECT IF((
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = '5kcrm_reward_candidate'
    AND COLUMN_NAME IN ('issue_status', 'issued_time', 'issued_user_id', 'issue_note')
) = 4, 'OK', 'BLOCKED_ISSUE_COLUMNS_INCOMPLETE') AS migration_result_group3;

SELECT IF((
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = '5kcrm_reward_candidate_audit'
) = 1, 'AUDIT_TABLE_OK', 'AUDIT_TABLE_MISSING_RUN_20260729_REWARD_AUDIT_FORWARD') AS audit_table_check;

-- #####################################################################
-- 组 4/6：台账“扩展到演示版本”字段（20260812_ledger_demo_extension）
-- 注：字段追加表尾，不使用 AFTER 子句（物理顺序不是业务要求，
--     且 AFTER 依赖目标列存在，表结构差异会导致执行失败）。
-- #####################################################################
SET @db_name = DATABASE();
SET @has_col = (
  SELECT COUNT(1)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = @db_name
    AND TABLE_NAME = '5kcrm_customer_ledger'
    AND COLUMN_NAME = 'demo_extension_required'
);

SET @ddl = IF(
  @has_col = 0,
  'ALTER TABLE `5kcrm_customer_ledger` ADD COLUMN `demo_extension_required` TINYINT(1) NULL DEFAULT NULL COMMENT ''完成后是否需要扩展到演示版本：1需要，0不需要，NULL历史未选择'';',
  'SELECT ''skip: demo_extension_required already exists'';'
);

PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SELECT IF((
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = '5kcrm_customer_ledger'
    AND COLUMN_NAME = 'demo_extension_required') = 1,
  'OK', 'BLOCKED_COLUMN_MISSING') AS migration_result_group4;

-- #####################################################################
-- 组 5/6：合作阶段枚举新增“已联系”（20260919_cooperation_stage_contacted）
-- 注：只改 admin_field 配置（setting/options）；不批量修改客户数据；
--     REPLACE 匹配模式在已插入后不再命中，重复执行无副作用。
-- #####################################################################
UPDATE `5kcrm_admin_field`
   SET `setting` = REPLACE(`setting`, '已核实\n有效联系', '已核实\n已联系\n有效联系'),
       `update_time` = UNIX_TIMESTAMP()
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `setting` LIKE '%已核实\n有效联系%';

UPDATE `5kcrm_admin_field`
   SET `options` = REPLACE(`options`, '已核实,有效联系', '已核实,已联系,有效联系'),
       `update_time` = UNIX_TIMESTAMP()
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage'
   AND `options` LIKE '%已核实,有效联系%';

SELECT IF((SELECT COUNT(*) FROM `5kcrm_admin_field`
            WHERE `types` = 'crm_customer' AND `field` = 'cooperation_stage'
              AND `setting` LIKE '%已联系%') = 1, 'OK', 'BLOCKED_STAGE_NOT_INSERTED') AS migration_result_group5;

-- #####################################################################
-- 组 6/6：奖惩候选 occurred_time 回填（20260902_reward_occurred_time_backfill）
-- 注：唯一数据回写项，放在最后；幂等（仅更新 occurred_time=0 的行）。
-- #####################################################################
UPDATE `5kcrm_reward_candidate`
SET `occurred_time` = `create_time`
WHERE `occurred_time` = 0 AND `create_time` > 0;

SELECT '20260902_reward_occurred_time_backfill completed' AS migration_result_group6;

-- ---------------------------------------------------------------------
-- 全部组执行完毕：请运行 r4_verify.sql，r4_verify_result = 'OK' 后方可部署代码。
-- ---------------------------------------------------------------------
