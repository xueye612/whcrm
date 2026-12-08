-- 服务器台账独立表；默认前缀 5kcrm_，部署前按 crm_php-master/config/database.php 的 prefix 替换。
-- 仅新增表，不读写业务数据。可重复执行。
CREATE TABLE IF NOT EXISTS `5kcrm_server_inventory` (
  `server_id` int(11) NOT NULL AUTO_INCREMENT,
  `ip_address` varchar(100) NOT NULL,
  `platform` varchar(120) NOT NULL,
  `panel` varchar(40) NOT NULL DEFAULT 'other' COMMENT '1panel|bt|other',
  `expires_on` date NOT NULL,
  `configuration` text NOT NULL,
  `usage_type` varchar(20) NOT NULL COMMENT 'internal|customer|mixed',
  `status` varchar(20) NOT NULL DEFAULT 'active' COMMENT 'active|archived',
  `create_time` int(11) NOT NULL,
  `update_time` int(11) NOT NULL,
  PRIMARY KEY (`server_id`),
  KEY `idx_server_ip` (`ip_address`),
  KEY `idx_server_expiry` (`status`,`expires_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `5kcrm_server_inventory_site` (
  `site_id` int(11) NOT NULL AUTO_INCREMENT,
  `server_id` int(11) NOT NULL,
  `name` varchar(190) NOT NULL DEFAULT '',
  `domain` varchar(255) NOT NULL DEFAULT '',
  `customer_id` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`site_id`),
  KEY `idx_server_site` (`server_id`),
  KEY `idx_server_domain` (`domain`),
  KEY `idx_server_customer` (`customer_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `5kcrm_server_inventory_reminder` (
  `reminder_id` int(11) NOT NULL AUTO_INCREMENT,
  `server_id` int(11) NOT NULL,
  `expires_on` date NOT NULL,
  `task_id` int(11) NOT NULL DEFAULT 0,
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending|stale',
  `create_time` int(11) NOT NULL,
  `update_time` int(11) NOT NULL,
  PRIMARY KEY (`reminder_id`),
  UNIQUE KEY `uniq_server_expiry_reminder` (`server_id`,`expires_on`),
  KEY `idx_server_reminder_status` (`status`,`expires_on`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
