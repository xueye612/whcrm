<?php
$base = dirname(__DIR__);
$controller = file_get_contents($base . '/application/work/controller/Server.php');
$reminder = file_get_contents($base . '/application/work/controller/ServerReminder.php');
$user = file_get_contents($base . '/application/admin/model/User.php');
$routes = file_get_contents($base . '/config/route_work.php');
$sql = file_get_contents($base . '/../deployment/sql/20261207_server_inventory_forward.sql');
$failed = 0;
function checkServer($condition, $message)
{
    global $failed;
    if ($condition) echo "[PASS] {$message}\n";
    else { $failed++; echo "[FAIL] {$message}\n"; }
}
$access = file_get_contents($base . '/application/work/logic/ServerInventoryAccess.php');
checkServer(strpos($access, 'adminGroupTypes') !== false && strpos($user, "'manage' => \$manageServerInventory") !== false, '维护权限复用系统管理员角色');
checkServer(strpos($controller, "['index', 'read']") !== false && strpos($controller, 'ServerInventoryAccess::staffReadEnabled()') !== false, '员工开关仅放行已登录用户查看');
checkServer(strpos($controller, "\$p['server_platform']") !== false && strpos($controller, "Db::name('crm_customer')") !== false, '业务平台字段避开认证保留字段且客户关联使用真实表名');
checkServer(strpos($routes, "'work/server/index'") !== false && strpos($routes, "'work/server_reminder/scan'") !== false, '注册台账和独立扫描路由');
checkServer(strpos($reminder, "SERVER_REMINDER_URL_KEY") !== false && strpos($reminder, 'hash_equals') !== false, '扫描使用独立密钥并常量时间比较');
checkServer(strpos($reminder, "modify('+30 days')") !== false && strpos($reminder, "'main_user_id' => 1") !== false, '扫描覆盖上海日期0至30天并分配给ID1');
checkServer(strpos($reminder, "where('server_id', \$server['server_id'])->lock(true)->find()") !== false && strpos($reminder, "'expires_on' => \$server['expires_on']") !== false, '扫描锁服务器并以服务器ID+到期日执行防重');
checkServer(strpos($reminder, '#/project/server?server_id=') !== false && strpos($reminder, '续费或迁移') !== false, '任务提醒提供不含敏感信息的台账链接和续费迁移提示');
checkServer(strpos($reminder, "server_inventory_reminder") !== false && strpos($sql, 'uniq_server_expiry_reminder') !== false, '提醒记录由服务器ID和到期日唯一约束幂等');
checkServer(strpos($controller, 'server_inventory_site') !== false && strpos($sql, 'CREATE TABLE IF NOT EXISTS `5kcrm_server_inventory_site`') !== false, '站点客户关联独立存储');
checkServer(strpos($controller, "'ip_address'") !== false && strpos($controller, "'domain'") !== false && strpos($controller, "'expires_on'") !== false, '台账支持IP、站点域名和到期日查询');
exit($failed ? 1 : 0);
