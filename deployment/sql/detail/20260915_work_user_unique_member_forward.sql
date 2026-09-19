-- 项目成员唯一约束：幂等迁移
-- 1) 清理重复成员（优先保留 types=1 的管理员行，其次保留最小 id）
SET SESSION group_concat_max_len := 1048576;

DELETE wu FROM `5kcrm_work_user` wu
JOIN (
  SELECT t.`work_id`, t.`user_id`,
         SUBSTRING_INDEX(GROUP_CONCAT(t.`id` ORDER BY t.`types` DESC, t.`id` ASC), ',', 1) AS keep_id
  FROM `5kcrm_work_user` t
  GROUP BY t.`work_id`, t.`user_id`
  HAVING COUNT(*) > 1
) d ON d.`work_id` = wu.`work_id` AND d.`user_id` = wu.`user_id` AND d.`keep_id` <> wu.`id`;

-- 2) 幂等添加 (work_id, user_id) 唯一索引（MySQL 5.7 无 ADD INDEX IF NOT EXISTS，用 information_schema 判断）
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

-- 3) 迁移结果
SELECT IF((
  SELECT COUNT(DISTINCT `index_name`)
  FROM `information_schema`.`statistics`
  WHERE `table_schema` = DATABASE()
    AND `table_name` = '5kcrm_work_user'
    AND `index_name` = 'uk_work_user_work_user'
) = 1, 'OK', 'BLOCKED_INDEX_NOT_CREATED') AS migration_result;
