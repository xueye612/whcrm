-- Explicitly mark manually entered income records used as receipts.
-- Existing records remain unmarked (none); never backfill historical records.
SET @receipt_table = '5kcrm_finance_record';
SET @receivables_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @receipt_table AND COLUMN_NAME = 'receivables_id'
);
SET @receipt_sql = IF(@receivables_column_exists = 0,
  'ALTER TABLE `5kcrm_finance_record` ADD COLUMN `receivables_id` INT NOT NULL DEFAULT 0 COMMENT ''回款ID'' AFTER `rel_type`',
  'SELECT 1'
);
PREPARE receipt_stmt FROM @receipt_sql;
EXECUTE receipt_stmt;
DEALLOCATE PREPARE receipt_stmt;

SET @receivables_index_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @receipt_table AND INDEX_NAME = 'idx_finance_record_receivable'
);
SET @receipt_sql = IF(@receivables_index_exists = 0,
  'ALTER TABLE `5kcrm_finance_record` ADD KEY `idx_finance_record_receivable` (`receivables_id`, `rel_type`)',
  'SELECT 1'
);
PREPARE receipt_stmt FROM @receipt_sql;
EXECUTE receipt_stmt;
DEALLOCATE PREPARE receipt_stmt;

SET @receipt_column_exists = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @receipt_table AND COLUMN_NAME = 'receipt_type'
);
SET @receipt_sql = IF(@receipt_column_exists = 0,
  'ALTER TABLE `5kcrm_finance_record` ADD COLUMN `receipt_type` varchar(16) NOT NULL DEFAULT ''none'' COMMENT ''none/contract/customer'' AFTER `rel_type`',
  'SELECT 1'
);
PREPARE receipt_stmt FROM @receipt_sql;
EXECUTE receipt_stmt;
DEALLOCATE PREPARE receipt_stmt;

SET @receipt_index_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = @receipt_table AND INDEX_NAME = 'idx_finance_record_receipt'
);
SET @receipt_sql = IF(@receipt_index_exists = 0,
  'ALTER TABLE `5kcrm_finance_record` ADD KEY `idx_finance_record_receipt` (`receipt_type`, `direction`, `contract_id`)',
  'SELECT 1'
);
PREPARE receipt_stmt FROM @receipt_sql;
EXECUTE receipt_stmt;
DEALLOCATE PREPARE receipt_stmt;

-- Verify after applying:
-- SELECT receipt_type, COUNT(*) FROM 5kcrm_finance_record GROUP BY receipt_type;
