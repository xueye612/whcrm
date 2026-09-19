-- 项目成员唯一约束：执行后验证
-- 1) 不应再存在重复成员组
SELECT COUNT(*) AS remaining_duplicate_groups
FROM (
  SELECT `work_id`, `user_id`
  FROM `5kcrm_work_user`
  GROUP BY `work_id`, `user_id`
  HAVING COUNT(*) > 1
) d;

-- 2) 唯一索引应存在
SELECT COUNT(DISTINCT `index_name`) AS unique_index_count
FROM `information_schema`.`statistics`
WHERE `table_schema` = DATABASE()
  AND `table_name` = '5kcrm_work_user'
  AND `index_name` = 'uk_work_user_work_user';

-- 3) 成员总数应等于去重后的 (work_id, user_id) 组合数
SELECT (SELECT COUNT(*) FROM `5kcrm_work_user`) AS row_count,
       (SELECT COUNT(*) FROM (SELECT DISTINCT `work_id`, `user_id` FROM `5kcrm_work_user`) x) AS distinct_count;
