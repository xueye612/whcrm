-- 在已执行合并升级的 CRM 库运行。本文件只查询。
SELECT c.contract_id AS '合同ID', c.num AS '合同编号', c.name AS '合同名称',
       c.money AS '合同金额', COUNT(*) AS '候选笔数', SUM(f.amount) AS '候选回款额',
       COALESCE(a.received,0) AS '当前已收',
       COALESCE(a.received,0) + SUM(f.amount) AS '确认后已收',
       GREATEST(c.money - COALESCE(a.received,0) - SUM(f.amount),0) AS '确认后待收'
FROM 5kcrm_finance_record f
JOIN 5kcrm_crm_contract c ON c.contract_id = f.contract_id
LEFT JOIN (SELECT contract_id, SUM(amount) AS received FROM 5kcrm_finance_record
           WHERE receipt_type='contract' AND direction='income' GROUP BY contract_id) a
       ON a.contract_id=c.contract_id
WHERE f.direction = 'income' AND f.amount > 0
    AND f.receipt_type = 'none' AND f.rel_type = 'contract' AND COALESCE(f.receivables_id,0) = 0
    AND c.check_status IN (2,7)
    AND NOT EXISTS (SELECT 1 FROM 5kcrm_crm_receivables r WHERE r.contract_id = c.contract_id AND r.check_status IN (2,7))
GROUP BY c.contract_id,c.num,c.name,c.money,a.received
ORDER BY c.contract_id;

-- 对照明细，核对哪些收入确实是合同到账。
SELECT c.contract_id, c.num, f.record_id, f.occur_date, f.amount, f.remark
FROM 5kcrm_finance_record f
JOIN 5kcrm_crm_contract c ON c.contract_id=f.contract_id
WHERE f.direction = 'income' AND f.amount > 0
    AND f.receipt_type = 'none' AND f.rel_type = 'contract' AND COALESCE(f.receivables_id,0) = 0
    AND c.check_status IN (2,7)
    AND NOT EXISTS (SELECT 1 FROM 5kcrm_crm_receivables r WHERE r.contract_id = c.contract_id AND r.check_status IN (2,7))
ORDER BY c.contract_id,f.occur_date,f.record_id;
