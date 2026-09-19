-- =====================================================================
-- r4 数据库发布入口 3/3：verify（只读汇总验证，统一输出 OK / BLOCKED）
-- =====================================================================
-- 覆盖 r4 全部 6 组迁移的执行后验证（明细见 deployment/sql/detail/）。
--
-- 执行方式：MySQL 5.7 客户端或数据库管理工具直接整文件执行（utf8）。
--
-- 【使用规则】
--   1. 本文件只读，可随时执行；
--   2. 最后一行结果集 r4_verify_result 必须为 'OK' 才允许部署代码；
--      出现 'BLOCKED: ...' 时【禁止部署代码】，保持数据库现状排查，
--      必要时按部署说明“五、回滚”恢复备份；
--   3. 判定口径（全部满足才 OK）：
--        发放四字段齐备且定义正确；审计表存在；
--        演示扩展列存在且定义正确；
--        work_user 无重复组且唯一索引存在；
--        setting/options 均含“已联系”且顺序正确（已核实 < 已联系 < 有效联系）；
--        update 规则存在且启用；
--        occurred_time 待回填行数为 0。
--   4. 所有查询均已做存在性防护（列缺失时输出 -1 并计入 BLOCKED），
--      保证本文件在任何库状态下都能完整执行并输出最终判定。
-- =====================================================================

-- ---------- 判定变量（全部走 information_schema / 常驻表，无直接列引用风险） ----------
SET @v_issue_cols := (SELECT COUNT(*) FROM information_schema.COLUMNS
                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate'
                        AND COLUMN_NAME IN ('issue_status','issued_time','issued_user_id','issue_note'));
SET @v_issue_def_ok := (SELECT COUNT(*) FROM information_schema.COLUMNS
                        WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate'
                          AND ((COLUMN_NAME = 'issue_status'   AND COLUMN_TYPE = 'tinyint(1)'  AND COLUMN_DEFAULT = '0' AND IS_NULLABLE = 'NO')
                            OR (COLUMN_NAME = 'issued_time'    AND COLUMN_TYPE = 'int(11)'     AND COLUMN_DEFAULT = '0' AND IS_NULLABLE = 'NO')
                            OR (COLUMN_NAME = 'issued_user_id' AND COLUMN_TYPE = 'int(11)'     AND COLUMN_DEFAULT = '0' AND IS_NULLABLE = 'NO')
                            OR (COLUMN_NAME = 'issue_note'     AND COLUMN_TYPE = 'varchar(500)' AND COLUMN_DEFAULT = '' AND IS_NULLABLE = 'NO')));
SET @v_audit := (SELECT COUNT(*) FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate_audit');

SET @v_demo_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_customer_ledger'
                      AND COLUMN_NAME = 'demo_extension_required');
SET @v_demo_def_ok := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_customer_ledger'
                         AND COLUMN_NAME = 'demo_extension_required'
                         AND COLUMN_TYPE = 'tinyint(1)' AND COLUMN_DEFAULT IS NULL AND IS_NULLABLE = 'YES');

SET @v_dup := (SELECT COUNT(*) FROM (SELECT `work_id`,`user_id` FROM `5kcrm_work_user`
                                     GROUP BY `work_id`,`user_id` HAVING COUNT(*) > 1) d);
SET @v_uniq := (SELECT COUNT(DISTINCT `index_name`) FROM `information_schema`.`statistics`
                WHERE `table_schema` = DATABASE() AND `table_name` = '5kcrm_work_user'
                  AND `index_name` = 'uk_work_user_work_user');

SET @v_contacted_setting := (SELECT COUNT(*) FROM `5kcrm_admin_field`
                             WHERE `types` = 'crm_customer' AND `field` = 'cooperation_stage'
                               AND `setting` LIKE '%已联系%');
SET @v_contacted_options := (SELECT COUNT(*) FROM `5kcrm_admin_field`
                             WHERE `types` = 'crm_customer' AND `field` = 'cooperation_stage'
                               AND `options` LIKE '%已联系%');
SET @v_contacted_order := (SELECT COUNT(*) FROM `5kcrm_admin_field`
                           WHERE `types` = 'crm_customer' AND `field` = 'cooperation_stage'
                             AND LOCATE('已核实', `setting`) > 0
                             AND LOCATE('已联系', `setting`) > LOCATE('已核实', `setting`)
                             AND LOCATE('有效联系', `setting`) > LOCATE('已联系', `setting`)
                             AND LOCATE('已核实', `options`) > 0
                             AND LOCATE('已联系', `options`) > LOCATE('已核实', `options`)
                             AND LOCATE('有效联系', `options`) > LOCATE('已联系', `options`));

SET @v_rule := (SELECT COUNT(*) FROM `5kcrm_admin_rule`
                WHERE `types` = 2 AND `name` = 'update' AND `level` = 3 AND `status` = 1
                  AND `pid` = (SELECT `id` FROM `5kcrm_admin_rule` WHERE `types` = 2 AND `name` = 'reward'
                               AND `status` = 1 ORDER BY `id` ASC LIMIT 1));

-- 回填剩余行（列缺失时输出 -1，不执行查询本体，保证文件可完整执行）
SET @v_occ_col := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'occurred_time');
SET @g := IF(@v_occ_col = 1,
  'SET @v_backfill_left := (SELECT COUNT(*) FROM `5kcrm_reward_candidate` WHERE `occurred_time` = 0 AND `create_time` > 0)',
  'SET @v_backfill_left := -1');
PREPARE stmt FROM @g; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------- 明细结果集（逐组核对） ----------
-- 组 3：发放四字段定义逐项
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

-- 组 1：work_user 行数 vs 去重组合数（应相等）
SELECT (SELECT COUNT(*) FROM `5kcrm_work_user`) AS row_count,
       (SELECT COUNT(*) FROM (SELECT DISTINCT `work_id`, `user_id` FROM `5kcrm_work_user`) x) AS distinct_count;

-- 组 4：演示扩展列使用分布（信息性；列缺失时输出 -1）
SET @g := IF(@v_demo_col = 1,
  'SELECT (SELECT COUNT(*) FROM `5kcrm_customer_ledger` WHERE `demo_extension_required` IS NULL) AS null_rows, (SELECT COUNT(*) FROM `5kcrm_customer_ledger` WHERE `demo_extension_required` = 1) AS required_yes, (SELECT COUNT(*) FROM `5kcrm_customer_ledger` WHERE `demo_extension_required` = 0) AS required_no',
  'SELECT -1 AS null_rows, -1 AS required_yes, -1 AS required_no');
PREPARE stmt FROM @g; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 组 5：枚举完整快照（人工目检）
SELECT `setting`, `options`
  FROM `5kcrm_admin_field`
 WHERE `types` = 'crm_customer'
   AND `field` = 'cooperation_stage';

-- 组 2：已获授权角色数（信息性：0 表示尚无角色勾选，超级管理员不受影响）
SELECT COUNT(*) AS groups_with_update_rule
  FROM `5kcrm_admin_group`
  WHERE FIND_IN_SET((
          SELECT `id` FROM `5kcrm_admin_rule`
          WHERE `types` = 2 AND `name` = 'update' AND `level` = 3 AND `status` = 1
            AND `pid` = (SELECT `id` FROM `5kcrm_admin_rule` WHERE `types` = 2 AND `name` = 'reward' AND `status` = 1 ORDER BY `id` ASC LIMIT 1)
        ), TRIM(BOTH ',' FROM `rules`));

-- ---------- 统一判定（必须为 OK 才允许部署代码） ----------
SELECT @v_issue_cols AS issue_columns,        -- expected 4
       @v_issue_def_ok AS issue_defs_ok,      -- expected 4
       @v_audit AS audit_table,               -- expected 1
       @v_demo_col AS demo_column,            -- expected 1
       @v_demo_def_ok AS demo_def_ok,         -- expected 1
       @v_dup AS dup_groups,                  -- expected 0
       @v_uniq AS unique_index,               -- expected 1
       @v_contacted_setting AS setting_has_contacted,   -- expected 1
       @v_contacted_options AS options_has_contacted,   -- expected 1
       @v_contacted_order AS stage_order_ok,  -- expected 1
       @v_rule AS update_rule,                -- expected 1
       @v_backfill_left AS backfill_remaining, -- expected 0
       IF(@v_issue_cols = 4 AND @v_issue_def_ok = 4 AND @v_audit = 1
          AND @v_demo_col = 1 AND @v_demo_def_ok = 1
          AND @v_dup = 0 AND @v_uniq = 1
          AND @v_contacted_setting = 1 AND @v_contacted_options = 1 AND @v_contacted_order = 1
          AND @v_rule = 1 AND @v_backfill_left = 0,
        'OK',
        CONCAT('BLOCKED: ', TRIM(BOTH '; ' FROM CONCAT_WS('; ',
          IF(@v_issue_cols = 4, NULL, '发放字段未齐备'),
          IF(@v_issue_def_ok = 4, NULL, '发放字段定义不符'),
          IF(@v_audit = 1, NULL, 'reward_candidate_audit 缺失'),
          IF(@v_demo_col = 1, NULL, 'demo_extension_required 未创建'),
          IF(@v_demo_def_ok = 1, NULL, 'demo_extension_required 定义不符'),
          IF(@v_dup = 0, NULL, 'work_user 仍有重复组'),
          IF(@v_uniq = 1, NULL, '唯一索引未创建'),
          IF(@v_contacted_setting = 1 AND @v_contacted_options = 1, NULL, '枚举缺少已联系'),
          IF(@v_contacted_order = 1, NULL, '枚举顺序不符'),
          IF(@v_rule = 1, NULL, '权限规则“update”未创建'),
          IF(@v_backfill_left = 0, NULL, CONCAT('回填剩余 ', @v_backfill_left, ' 行'))
        )))) AS r4_verify_result;
