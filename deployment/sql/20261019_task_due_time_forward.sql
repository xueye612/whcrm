-- ----------------------------------------------------------------------
-- 任务截止时间统一到当日 17:00：迁移审计表
-- 用途：crm_php-master/tools/migrate_task_due_time.php 迁移工具持久化
--   批次、任务 ID、旧/新截止时间及事件处置，保证可追溯、可核验、可回滚。
-- 该表仅记录迁移动作，不修改既有业务表结构。
-- 前置：无。通知事件衔接需要 5kcrm_task_notify_event 表已部署
--   （sql/task_notify_event.sql）；未部署时迁移仍可执行，仅跳过事件处置。
-- ----------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `5kcrm_task_due_time_migration` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键',
  `batch_id` varchar(40) NOT NULL COMMENT '迁移批次标识（执行时生成，dry-run 不写入）',
  `task_id` int(11) NOT NULL COMMENT '任务ID',
  `old_stop_time` int(11) NOT NULL COMMENT '迁移前截止时间戳',
  `new_stop_time` int(11) NOT NULL COMMENT '迁移后截止时间戳（原日期 17:00:00）',
  `event_action` varchar(32) NOT NULL DEFAULT '' COMMENT '通知事件处置：none=无需 / suppressed_inserted=本批次插入 / suppressed_existing=已有事件',
  `executed_by` varchar(64) NOT NULL DEFAULT '' COMMENT '执行人标识（CLI 用户/备注）',
  `create_time` int(11) NOT NULL DEFAULT 0 COMMENT '执行时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_batch_task` (`batch_id`, `task_id`) USING BTREE,
  KEY `idx_task` (`task_id`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8 COLLATE = utf8_general_ci COMMENT = '任务截止时间17点迁移审计表';
