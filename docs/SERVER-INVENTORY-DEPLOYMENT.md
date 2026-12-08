# 服务器台账提醒部署

1. 执行 `deployment/sql/20261207_server_inventory_forward.sql`。SQL 使用 `crm_php-master/config/database.php` 默认前缀 `5kcrm_`；若部署配置不同，先替换脚本中的三个表前缀。
2. 将 `crm_php-master/config/server_reminder_key.local.example.php` 复制为 `server_reminder_key.local.php` 并替换为独立随机密钥，或设置环境变量 `SERVER_REMINDER_URL_KEY`。环境变量优先；真实密钥不要提交。
3. 宝塔每天调用 `GET /index.php/work/server_reminder/scan?key=独立密钥`。仅扫描上海日期今天至未来30天内的有效服务器；每个服务器到期日只建一条由ID 1负责的普通待办，并复用现有站内信及延迟钉钉队列。
4. 修改到期日、归档或删除服务器会归档原待办并保留提醒历史。若同一到期日恢复，扫描会恢复并复用原待办。
5. 部署支持权限开关的前后端后，执行 `deployment/sql/20261208_server_inventory_staff_read.sql` 开放所有已登录用户查看。刷新页面或重新登录以加载菜单权限。新增、编辑、归档、删除和查看续费账号由系统管理员负责。
