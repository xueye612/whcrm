-- ----------------------------------------------------------------------
-- 任务钉钉通知事件表
-- 用途：
--   1) 任务创建后延迟 60 秒发送创建通知（等待期内负责人变更合并，只通知最终负责人）
--   2) 截止提醒双阶段：到期前提醒（before_due，截止前 1 小时窗口内登记，发送前
--      校验未到期）与超时提醒（timeout，已超期）；均按 task_id + stop_time 版本
--      独立去重，两类事件互不抵消，延期后不发旧提醒
-- 部署：在 CRM 数据库执行本文件；仅新增表，不修改既有表。
-- ----------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `5kcrm_task_notify_event` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键',
  `dedup_key` varchar(128) NOT NULL COMMENT '去重键：create:{task_id} / timeout:{task_id}:{stop_time} / before_due:{task_id}:{stop_time}',
  `event_type` varchar(20) NOT NULL COMMENT '事件类型：create/timeout/before_due/assign',
  `task_id` int(11) NOT NULL DEFAULT 0 COMMENT '任务ID',
  `stop_time` int(11) NOT NULL DEFAULT 0 COMMENT '版本戳：超时事件=登记时截止时间；分配事件=登记时 task.update_time 变更版本',
  `operator_user_id` int(11) NOT NULL DEFAULT 0 COMMENT '触发操作人',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/sending/sent/failed/canceled/suppressed',
  `due_time` int(11) NOT NULL DEFAULT 0 COMMENT '应发送时间',
  `retry_count` int(11) NOT NULL DEFAULT 0 COMMENT '已重试次数',
  `next_attempt_time` int(11) NOT NULL DEFAULT 0 COMMENT '下次重试时间',
  `claim_time` int(11) NOT NULL DEFAULT 0 COMMENT '并发领取时间',
  `claim_token` varchar(32) NOT NULL DEFAULT '' COMMENT '并发领取唯一标识，写回校验',
  `sent_user_id` int(11) NOT NULL DEFAULT 0 COMMENT '发送时实际通知的负责人',
  `last_error` varchar(500) NOT NULL DEFAULT '' COMMENT '最近失败原因',
  `sent_time` int(11) NOT NULL DEFAULT 0 COMMENT '实际发送时间',
  `create_time` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  `update_time` int(11) NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`) USING BTREE,
  UNIQUE KEY `uk_dedup_key` (`dedup_key`) USING BTREE,
  KEY `idx_status_due` (`status`, `due_time`) USING BTREE,
  KEY `idx_task` (`task_id`) USING BTREE
) ENGINE = InnoDB CHARACTER SET = utf8 COLLATE = utf8_general_ci COMMENT = '任务钉钉通知事件表';
