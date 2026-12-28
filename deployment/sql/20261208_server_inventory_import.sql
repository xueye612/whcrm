-- 先执行最新 upgrade.sql，并在正确的 CRM 库执行本文件。
-- 只新增数据库中尚不存在的 IP。已有服务器及站点不会覆盖。
-- 使用原到期日。面板暂为其他，用途暂为自用，可在台账校正。
-- 一次执行整份脚本，执行时请勿同时手工录入相同的服务器。
START TRANSACTION;

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '82.156.74.124', '腾讯云', 'other', '2027-03-21', '2核4GB，硬盘70GB，流量600GB/月', 'internal', 'active', 'QQ 7638341', '空站点 原资料更新时间 2026-11-18 10:10:25', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='82.156.74.124');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '43.153.196.230', '腾讯云', 'other', '2027-02-21', '2核2G', 'internal', 'active', 'QQ 7638341', '原记录有两段域名相连，www.iecsut.org 与 www.qilushouzu.com 请核对。 原资料更新时间 2026-11-18 09:44:21', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='43.153.196.230');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();
INSERT INTO 5kcrm_server_inventory_site (server_id,name,domain,customer_id)
SELECT @server_id, '', 'www.sdkaililai.cn', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.sdgzcm.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.cnheyao.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.qsjrkg.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.cn-hotall.com', 0 FROM DUAL WHERE @server_inserted=1;

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '47.104.177.154', '阿里云', 'other', '2027-03-20', '2核4G-80G', 'internal', 'active', 'cnyunsuan', '原资料更新时间 2026-03-05 12:39:06', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='47.104.177.154');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();
INSERT INTO 5kcrm_server_inventory_site (server_id,name,domain,customer_id)
SELECT @server_id, '', 'www.cnrem.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.llongwill.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.cnwenhui.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.ys001.cn', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'ck.ek80.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'h5.ek80.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'op.u956.com', 0 FROM DUAL WHERE @server_inserted=1;

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '47.104.181.188', '阿里云', 'other', '2027-03-11', '2核4G', 'internal', 'active', 'marketing@cnwenhui.cn', '原资料更新时间 2026-03-05 12:35:21', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='47.104.181.188');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();
INSERT INTO 5kcrm_server_inventory_site (server_id,name,domain,customer_id)
SELECT @server_id, '', 's.u956.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'hl.s.cnwenhui.cn', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'h5.cnwenhui.cn', 0 FROM DUAL WHERE @server_inserted=1;

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '120.76.219.123', '阿里云', 'other', '2026-09-08', '2核4G-80G', 'internal', 'active', 'marketing@cnwenhui.cn', '原记录续费一年 2400 元。 原资料更新时间 2026-01-30 10:43:44', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='120.76.219.123');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();
INSERT INTO 5kcrm_server_inventory_site (server_id,name,domain,customer_id)
SELECT @server_id, '', 'www.bnurise.cn', 0 FROM DUAL WHERE @server_inserted=1;

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '47.105.38.226', '阿里云', 'other', '2028-08-30', '4核8G-200G，40G系统按量付费', 'internal', 'active', 'cnyunsuan', '原资料更新时间 2025-11-17 08:50:53', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='47.105.38.226');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();
INSERT INTO 5kcrm_server_inventory_site (server_id,name,domain,customer_id)
SELECT @server_id, '', 'xingwei.cnwenhui.cn', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'www.cnwenhui.cn', 0 FROM DUAL WHERE @server_inserted=1;

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '82.156.214.241', '腾讯云', 'other', '2026-09-24', '2核4G，硬盘70G，流量600GB/月，带宽6Mbps', 'internal', 'active', 'QQ 320200232', '合同签署和预付款。 原资料更新时间 2024-11-21 17:28:56', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='82.156.214.241');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();
INSERT INTO 5kcrm_server_inventory_site (server_id,name,domain,customer_id)
SELECT @server_id, '', 'api.u956.com', 0 FROM DUAL WHERE @server_inserted=1;

INSERT INTO 5kcrm_server_inventory
 (ip_address,platform,panel,expires_on,configuration,usage_type,status,renewal_account,remark,create_time,update_time)
SELECT '116.198.205.223', '京东云', 'other', '2026-08-30', '4核16G100G', 'internal', 'active', 'cnwenhuii', '原记录写有商城等约20个站点，仅列出的域名已导入。 原资料更新时间 2024-11-18 15:02:53', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM 5kcrm_server_inventory WHERE ip_address='116.198.205.223');
SET @server_inserted = ROW_COUNT(), @server_id = LAST_INSERT_ID();
INSERT INTO 5kcrm_server_inventory_site (server_id,name,domain,customer_id)
SELECT @server_id, '', '720.u956.com', 0 FROM DUAL WHERE @server_inserted=1
UNION ALL
SELECT @server_id, '', 'lt.h.cnwenhui.cn', 0 FROM DUAL WHERE @server_inserted=1;

COMMIT;
SELECT s.ip_address,s.platform,s.expires_on,COUNT(t.site_id) AS site_count
FROM 5kcrm_server_inventory s LEFT JOIN 5kcrm_server_inventory_site t ON t.server_id=s.server_id
WHERE s.ip_address IN ('82.156.74.124','43.153.196.230','47.104.177.154','47.104.181.188','120.76.219.123','47.105.38.226','82.156.214.241','116.198.205.223')
GROUP BY s.server_id,s.ip_address,s.platform,s.expires_on ORDER BY s.expires_on;
