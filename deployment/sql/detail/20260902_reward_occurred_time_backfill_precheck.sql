-- =====================================================================
-- 奖惩候选 occurred_time 回填：precheck（只读检查，不做任何修改）
-- 目标：在执行 forward 前确认前置条件与待回填量级。
-- 背景：该迁移来自 codex/crm-cooperation-performance-20260807 基线（20260902），
--       生产库此前仅执行过 r2/r3 迁移，本回填大概率尚未执行；执行前以此脚本确认，
--       不对生产数据库状态做任何推测。forward 幂等，重复执行无副作用。
-- =====================================================================

-- 1) reward_candidate 表存在性（expected: 1）
SELECT COUNT(*) AS reward_candidate_exists
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate';

-- 2) occurred_time / create_time 列存在性（expected: 各 1）
SELECT COLUMN_NAME, COLUMN_TYPE, COLUMN_DEFAULT
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = '5kcrm_reward_candidate'
   AND COLUMN_NAME IN ('occurred_time', 'create_time');

-- 3) 待回填行数（occurred_time=0 且 create_time>0）
--    expected: >0 = 尚未回填，forward 将处理；=0 = 已回填或无历史行，forward 空转
SELECT COUNT(*) AS rows_to_backfill
  FROM `5kcrm_reward_candidate`
 WHERE `occurred_time` = 0 AND `create_time` > 0;

-- 4) 信息性：occurred_time=0 且 create_time=0 的异常行（forward 不处理，需人工核对）
SELECT COUNT(*) AS abnormal_rows
  FROM `5kcrm_reward_candidate`
 WHERE `occurred_time` = 0 AND `create_time` = 0;
