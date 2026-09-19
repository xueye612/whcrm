<?php
/**
 * 项目成员管理事务集成测试（真实数据库）。
 *
 * 外层事务包裹全部写操作并在结束时回滚，不留下任何数据。
 * 覆盖：addOwner 事实表差集与冗余校正、幂等、停用用户拒绝、delOwner 从事实表重算冗余、创建人保护、回滚无残留。
 * 可选环境变量：CRM_TEST_DB_HOST/NAME/USER/PASS/PORT。
 */
define('APP_PATH', dirname(__DIR__) . '/application/');
define('CONF_PATH', dirname(__DIR__) . '/config/');
define('RUNTIME_PATH', dirname(__DIR__) . '/runtime/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\Loader::addNamespace('app', APP_PATH);
require THINK_PATH . 'helper.php';
require APP_PATH . 'common.php';

\think\Config::set([
    'type' => 'mysql',
    'hostname' => getenv('CRM_TEST_DB_HOST') ?: '127.0.0.1',
    'database' => getenv('CRM_TEST_DB_NAME') ?: 'crm',
    'username' => getenv('CRM_TEST_DB_USER') ?: 'root',
    'password' => getenv('CRM_TEST_DB_PASS') ?: 'root',
    'hostport' => getenv('CRM_TEST_DB_PORT') ?: '3306',
    'charset' => 'utf8', 'prefix' => '5kcrm_',
], 'database');

use think\Db;

$checks = 0;
function dbCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

// 模型层对 Common 存在历史签名差异（E_WARNING），CLI 测试环境恢复默认错误处理避免被转成异常
restore_error_handler();

$work = new \app\work\model\Work();

// 夹具：启用用户 uA=1（管理员/创建人）、uB=2；停用用户 uOff=4
$uA = (int)Db::name('admin_user')->where(['id' => 1, 'status' => 1])->value('id');
$uB = (int)Db::name('admin_user')->where(['id' => 2, 'status' => 1])->value('id');
$uOff = (int)Db::name('admin_user')->where(['id' => 4, 'status' => 0])->value('id');
dbCheck($uA > 0 && $uB > 0 && $uA !== $uB, 'fixture: two enabled users required');
dbCheck($uOff > 0, 'fixture: one disabled user required');

$now = time();
$marker = 'TEST-TX-' . $now;
Db::startTrans();
try {
    // 建临时项目，冗余字段故意写漂移值 ,999,
    $wid = (int)Db::name('work')->insertGetId([
        'name' => $marker, 'status' => 1, 'create_time' => $now, 'update_time' => $now,
        'create_user_id' => $uA, 'owner_user_id' => ',999,', 'is_open' => 1, 'color' => '#666',
        'cover_url' => '', 'description' => '', 'archive_time' => 0, 'group_id' => 0, 'is_follow' => 0, 'bonus_pool' => 0,
    ]);

    // 1) addOwner：以事实表为准，漂移 999 被清除，冗余与事实表对齐
    dbCheck($work->addOwner(['work_id' => $wid, 'owner_user_id' => [$uA, $uB]]) === true, 'addOwner succeeds');
    $fact = Db::name('work_user')->where(['work_id' => $wid])->order('user_id')->column('user_id');
    dbCheck($fact === [$uA, $uB], 'work_user fact rows = creator + submitted member');
    $types = Db::name('work_user')->where(['work_id' => $wid, 'user_id' => $uA])->value('types');
    dbCheck((int)$types === 1, 'creator keeps types=1');
    dbCheck(Db::name('work')->where(['work_id' => $wid])->value('owner_user_id') === ",{$uA},{$uB},", 'redundancy resynced from the fact table (drift 999 cleared)');

    // 2) 幂等：重复提交同一成员集不再写库
    dbCheck($work->addOwner(['work_id' => $wid, 'owner_user_id' => [$uA, $uB]]) === true, 'repeat addOwner succeeds');
    dbCheck(count(Db::name('work_user')->where(['work_id' => $wid])->select()) === 2, 'idempotent: no duplicate rows');

    // 3) 替换语义：提交不含 uB → uB 被移出事实表，创建人保留
    dbCheck($work->addOwner(['work_id' => $wid, 'owner_user_id' => [$uA]]) === true, 'replace addOwner succeeds');
    $fact = Db::name('work_user')->where(['work_id' => $wid])->order('user_id')->column('user_id');
    dbCheck($fact === [$uA], 'removed member deleted from the fact table, creator kept');
    dbCheck(Db::name('work')->where(['work_id' => $wid])->value('owner_user_id') === ",{$uA},", 'redundancy matches after removal');

    // 4) 停用用户不可新增（已存在成员不受影响）
    dbCheck($work->addOwner(['work_id' => $wid, 'owner_user_id' => [$uA, $uOff]]) === false, 'disabled user rejected');
    dbCheck(count(Db::name('work_user')->where(['work_id' => $wid])->select()) === 1, 'rejected request leaves no partial writes');
    dbCheck($work->getError() === '成员不存在或已停用', 'disabled user error message');

    // 5) delOwner：再次制造漂移（,777,），删除后冗余必须来自事实表而非旧字符串
    Db::name('work')->where(['work_id' => $wid])->update(['owner_user_id' => ',777,']);
    Db::name('work_user')->insert(['work_id' => $wid, 'user_id' => $uB, 'types' => 0, 'group_id' => 1]);
    dbCheck($work->delOwner(['work_id' => $wid, 'owner_user_id' => $uB], $uA) === true, 'delOwner succeeds');
    $fact = Db::name('work_user')->where(['work_id' => $wid])->order('user_id')->column('user_id');
    dbCheck($fact === [$uA], 'delOwner removes the row from the fact table');
    dbCheck(Db::name('work')->where(['work_id' => $wid])->value('owner_user_id') === ",{$uA},", 'delOwner resyncs the redundancy from the fact table (drift 777 cleared)');

    // 6) 创建人不可被移除
    dbCheck($work->delOwner(['work_id' => $wid, 'owner_user_id' => $uA], $uA) === false, 'creator cannot be removed');
    dbCheck(count(Db::name('work_user')->where(['work_id' => $wid])->select()) === 1, 'creator row intact');
} finally {
    Db::rollback();
}

// 7) 回滚无残留
dbCheck(count(Db::name('work_user')->where(['work_id' => $wid])->select()) === 0, 'rollback leaves no work_user rows');
dbCheck(count(Db::name('work')->where(['work_id' => $wid])->select()) === 0, 'rollback leaves no work rows');

echo "work_member_transaction_test.php: all {$checks} checks passed\n";
