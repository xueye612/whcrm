-- =====================================================================
-- r4 数据库发布入口 1/3：precheck（只读汇总检查，不做任何修改）
-- =====================================================================
-- 覆盖 r4 全部 6 组迁移的前置检查（4 组 r2/r3 已执行迁移 + 2 组 Codex 基线迁移）。
-- 明细脚本见 deployment/sql/detail/，仅供审计与排障，生产不需要执行。
--
-- 执行方式：MySQL 5.7 客户端或数据库管理工具直接整文件执行（utf8）。
--
-- 【使用规则】
--   1. 先完成数据库全量备份，再执行本文件（本文件只读，但仍要求先备份）；
--   2. 最后一行结果集 precheck_result 必须为 'OK' 才允许执行 r4_forward.sql；
--      出现 'BLOCKED: ...' 时禁止执行 forward，按提示排查后重跑本文件；
--   3. 本文件全部语句只读（无 INSERT/UPDATE/DELETE/ALTER/CREATE/DROP）。
--
-- 判定口径：
--   阻断项（任一不符即 BLOCKED）：
--     customer_ledger / reward_candidate / reward_candidate_audit / work_user 表存在；
--     admin_field 存在 cooperation_stage 配置行；admin_rule 存在 crm reward 父规则；
--     reward_candidate 存在 occurred_time 与 create_time 列。
--   信息项（不阻断，用于判断幂等跳过状态）：发放四字段、演示扩展列、已联系枚举、
--     唯一索引、update 规则是否已存在，work_user 重复组数，待回填行数。
-- =====================================================================

-- ---------- 阻断项：基础表与前置条件 ----------
SET @p_ledger   := (SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_customer_ledger');
SET @p_cand     := (SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate');
SET @p_audit    := (SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate_audit');
SET @p_workuser := (SELECT COUNT(*) FROM information_schema.TABLES
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_work_user');
SET @p_field_cfg := (SELECT COUNT(*) FROM `5kcrm_admin_field`
                     WHERE `types` = 'crm_customer' AND `field` = 'cooperation_stage');
SET @p_reward_parent := (SELECT COUNT(*) FROM `5kcrm_admin_rule`
                         WHERE `types` = 2 AND `name` = 'reward' AND `status` = 1);
SET @p_occ_col  := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'occurred_time');
SET @p_cre_col  := (SELECT COUNT(*) FROM information_schema.COLUMNS
                    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate' AND COLUMN_NAME = 'create_time');

-- ---------- 信息项：各组幂等跳过状态 ----------
SET @i_issue_cols  := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_reward_candidate'
                         AND COLUMN_NAME IN ('issue_status','issued_time','issued_user_id','issue_note'));      -- 4=已执行(跳过) 0=未执行
SET @i_demo_col    := (SELECT COUNT(*) FROM information_schema.COLUMNS
                       WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_customer_ledger'
                         AND COLUMN_NAME = 'demo_extension_required');                                          -- 1=已执行(跳过) 0=未执行
SET @i_contacted   := (SELECT COUNT(*) FROM `5kcrm_admin_field`
                       WHERE `types` = 'crm_customer' AND `field` = 'cooperation_stage'
                         AND `setting` LIKE '%已联系%');                                                         -- 1=已执行(跳过)
SET @i_uniq_idx    := (SELECT COUNT(DISTINCT `index_name`) FROM `information_schema`.`statistics`
                       WHERE `table_schema` = DATABASE() AND `table_name` = '5kcrm_work_user'
                         AND `index_name` = 'uk_work_user_work_user');                                           -- 1=已执行(跳过)
SET @i_dup_groups  := (SELECT COUNT(*) FROM (SELECT `work_id`,`user_id` FROM `5kcrm_work_user`
                                             GROUP BY `work_id`,`user_id` HAVING COUNT(*) > 1) d);              -- forward 将自动去重
SET @i_update_rule := (SELECT COUNT(*) FROM `5kcrm_admin_rule`
                       WHERE `types` = 2 AND `name` = 'update' AND `level` = 3 AND `status` = 1
                         AND `pid` = (SELECT `id` FROM `5kcrm_admin_rule` WHERE `types` = 2 AND `name` = 'reward'
                                      AND `status` = 1 ORDER BY `id` ASC LIMIT 1));                             -- 1=已执行(跳过)
-- 待回填行数（列缺失时输出 -1，不执行查询本体，保证本文件任何时候可完整执行）
SET @g := IF(@p_occ_col = 1 AND @p_cre_col = 1,
  'SET @i_backfill_pending := (SELECT COUNT(*) FROM `5kcrm_reward_candidate` WHERE `occurred_time` = 0 AND `create_time` > 0)',
  'SET @i_backfill_pending := -1');
PREPARE stmt FROM @g; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------- 逐项展示（人工核对） ----------
SELECT @p_ledger AS customer_ledger_exists,          -- expected 1
       @p_cand AS reward_candidate_exists,           -- expected 1
       @p_audit AS reward_candidate_audit_exists,    -- expected 1
       @p_workuser AS work_user_exists,              -- expected 1
       @p_field_cfg AS cooperation_stage_config,     -- expected 1
       @p_reward_parent AS reward_parent_rule,       -- expected >=1
       @p_occ_col AS occurred_time_column,           -- expected 1
       @p_cre_col AS create_time_column;             -- expected 1

SELECT @i_issue_cols AS issue_columns,               -- 0 或 4
       @i_demo_col AS demo_extension_column,         -- 0 或 1
       @i_contacted AS contacted_in_setting,         -- 0 或 1
       @i_uniq_idx AS unique_index,                  -- 0 或 1
       @i_dup_groups AS work_user_dup_groups,        -- 0=无重复；>0 由 forward 去重
       @i_update_rule AS update_rule_created,        -- 0 或 1
       @i_backfill_pending AS rows_to_backfill;      -- >0 待回填；-1=列缺失(已计入阻断)

-- ---------- 统一判定（必须为 OK 才允许执行 r4_forward.sql） ----------
SELECT IF(@p_ledger = 1 AND @p_cand = 1 AND @p_audit = 1 AND @p_workuser = 1
          AND @p_field_cfg = 1 AND @p_reward_parent >= 1
          AND @p_occ_col = 1 AND @p_cre_col = 1 AND @i_backfill_pending >= 0,
        'OK',
        CONCAT('BLOCKED: ', TRIM(BOTH '; ' FROM CONCAT_WS('; ',
          IF(@p_ledger = 1, NULL, '5kcrm_customer_ledger 表缺失'),
          IF(@p_cand = 1, NULL, '5kcrm_reward_candidate 表缺失'),
          IF(@p_audit = 1, NULL, '5kcrm_reward_candidate_audit 表缺失（先执行 20260729_reward_audit_forward）'),
          IF(@p_workuser = 1, NULL, '5kcrm_work_user 表缺失'),
          IF(@p_field_cfg = 1, NULL, 'admin_field 缺少 cooperation_stage 配置（先执行 20260807 历史迁移）'),
          IF(@p_reward_parent >= 1, NULL, 'admin_rule 缺少 crm/reward 父规则'),
          IF(@p_occ_col = 1 AND @p_cre_col = 1, NULL, 'reward_candidate 缺少 occurred_time/create_time 列')
        )))) AS precheck_result;
