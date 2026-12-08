-- 在现有 5kcrm_ CRM 库执行。先部署支持此开关的前后端。
START TRANSACTION;
UPDATE `5kcrm_crm_config` SET `value` = '1' WHERE `name` = 'server_inventory_staff_read';
INSERT INTO `5kcrm_crm_config` (`name`, `value`, `description`)
SELECT 'server_inventory_staff_read', '1', '允许已登录员工只读服务器台账'
FROM DUAL WHERE NOT EXISTS (
    SELECT 1 FROM `5kcrm_crm_config` WHERE `name` = 'server_inventory_staff_read'
);
COMMIT;

-- 如需恢复仅管理员查看：
-- UPDATE `5kcrm_crm_config` SET `value` = '0' WHERE `name` = 'server_inventory_staff_read';
