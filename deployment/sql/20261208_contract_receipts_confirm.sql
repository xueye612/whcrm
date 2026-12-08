-- 将 0 改成预览已核对的合同 ID。默认执行不会修改记录。
-- 此合同如有个别候选不属于回款，请改用页面逐笔选择。
SET @confirmed_contract_id = 0;
START TRANSACTION;
UPDATE 5kcrm_finance_record f
JOIN 5kcrm_crm_contract c ON c.contract_id=f.contract_id
SET f.receipt_type='contract'
WHERE @confirmed_contract_id > 0 AND c.contract_id=@confirmed_contract_id
  AND f.direction = 'income' AND f.amount > 0
    AND f.receipt_type = 'none' AND f.rel_type = 'contract' AND COALESCE(f.receivables_id,0) = 0
    AND c.check_status IN (2,7)
    AND NOT EXISTS (SELECT 1 FROM 5kcrm_crm_receivables r WHERE r.contract_id = c.contract_id AND r.check_status IN (2,7));
SELECT ROW_COUNT() AS '本次确认笔数';
COMMIT;
