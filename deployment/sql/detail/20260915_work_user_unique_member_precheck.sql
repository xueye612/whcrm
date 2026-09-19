-- 项目成员唯一约束：执行前检查（只读）
-- 1) 检查 work_user 中重复的 (work_id, user_id) 成员数据
SELECT `work_id`, `user_id`, COUNT(*) AS dup_count, GROUP_CONCAT(`id` ORDER BY `types` DESC, `id` ASC) AS dup_ids
FROM `5kcrm_work_user`
GROUP BY `work_id`, `user_id`
HAVING COUNT(*) > 1;

-- 2) 检查现有索引（确认 uk_work_user_work_user 是否已存在）
SELECT DISTINCT `index_name`
FROM `information_schema`.`statistics`
WHERE `table_schema` = DATABASE()
  AND `table_name` = '5kcrm_work_user';
