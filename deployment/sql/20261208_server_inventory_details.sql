-- Apply after the server inventory table has been created.
SET @server_sql = IF(EXISTS (
  SELECT 1 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_server_inventory' AND COLUMN_NAME = 'renewal_account'
), 'SELECT 1', 'ALTER TABLE `5kcrm_server_inventory` ADD COLUMN `renewal_account` VARCHAR(190) NOT NULL DEFAULT ''''');
PREPARE server_stmt FROM @server_sql;
EXECUTE server_stmt;
DEALLOCATE PREPARE server_stmt;

SET @server_sql = IF(EXISTS (
  SELECT 1 FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '5kcrm_server_inventory' AND COLUMN_NAME = 'remark'
), 'SELECT 1', 'ALTER TABLE `5kcrm_server_inventory` ADD COLUMN `remark` VARCHAR(1000) NOT NULL DEFAULT ''''');
PREPARE server_stmt FROM @server_sql;
EXECUTE server_stmt;
DEALLOCATE PREPARE server_stmt;
