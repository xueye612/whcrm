<?php
/**
 * 台账全员可见行为测试（真实测试库）。
 *
 * 验证 2026-12 需求「台账要求全员可见，不按指定人员/权限划分」：
 *   - 列表（getDataList）/详情（getAccessibleById）/ID 过滤（filterIdsByScope）
 *     不再按登记人/处理人/客户团队/合同负责人划分，普通账号可见全部；
 *   - 台账关联合同仅做存在性校验（LedgerLogic::assertContractAccessible）；
 *   - 台账页筛选标志 is_ledger_filter=1 下，CRM 客户/合同列表不套数据范围
 *     （该标志仅由台账页发送，不影响 CRM 模块自身列表权限）；
 *   - 操作级权限（ledger-ledger-* 规则）仍由控制器按角色校验，不在本测试范围。
 *
 * 前置：CRM_TEST_DB_NAME 指向一次性测试库（php tests/create_notify_test_db.php crm_notify_test）；
 *       夹具在外层事务内创建并回滚；测试库缺失的台账列（feedback_time）幂等补齐（DDL，
 *       不随事务回滚，与生产结构对齐）。
 */

define('APP_PATH', dirname(__DIR__) . '/application/');
define('CONF_PATH', dirname(__DIR__) . '/config/');
define('RUNTIME_PATH', dirname(__DIR__) . '/runtime/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\Loader::addNamespace('app', APP_PATH);
require THINK_PATH . 'helper.php';
require APP_PATH . 'common.php';
require APP_PATH . 'crm/common.php';

$testDb = getenv('CRM_TEST_DB_NAME');
if (!$testDb) {
    fwrite(STDERR, "SKIP: 未设置 CRM_TEST_DB_NAME。请先用 `php tests/create_notify_test_db.php crm_notify_test` 创建一次性测试库，再以 CRM_TEST_DB_NAME=crm_notify_test 运行本测试。\n");
    exit(2);
}

\think\Config::set([
    'type' => 'mysql',
    'hostname' => getenv('CRM_TEST_DB_HOST') ?: '127.0.0.1',
    'database' => $testDb,
    'username' => getenv('CRM_TEST_DB_USER') ?: 'root',
    'password' => getenv('CRM_TEST_DB_PASS') ?: 'root',
    'hostport' => getenv('CRM_TEST_DB_PORT') ?: '3306',
    'charset' => 'utf8', 'prefix' => '5kcrm_',
], 'database');

use think\Db;

$checks = 0;
function fCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

restore_error_handler();

// 一次性库标识校验
try {
    $markerVerified = \think\Db::name('glm_test_marker')->where('id', 1)->value('marker') === 'disposable-test-db';
} catch (\Throwable $e) {
    $markerVerified = false;
}
if (!$markerVerified) {
    fwrite(STDERR, "SKIP: 目标库 {$testDb} 缺少一次性测试标识（5kcrm_glm_test_marker），拒绝在业务库或未知库执行写入测试。\n");
    exit(2);
}

// 幂等补齐测试库缺失的台账相关列（与生产结构对齐；DDL 不随事务回滚）。
// 用原生 SHOW COLUMNS 检测，避免 getTableInfo 缓存旧结构导致后续 insert 报字段不存在。
$ensureColumn = function ($table, $column, $definition) {
    $exists = (bool)Db::query("SHOW COLUMNS FROM `{$table}` LIKE '{$column}'");
    if (!$exists) {
        Db::execute("ALTER TABLE `{$table}` ADD COLUMN {$column} {$definition}");
    }
};
$prefix = Db::getConfig('prefix');
$ensureColumn($prefix . 'customer_ledger', 'feedback_time', 'int(11) NOT NULL DEFAULT 0');
$ensureColumn($prefix . 'crm_customer', 'crm_qpmlfv', "varchar(255) NULL DEFAULT NULL");
$ensureColumn($prefix . 'crm_customer', 'cooperation_type', "varchar(50) NULL DEFAULT NULL");
$ensureColumn($prefix . 'crm_customer', 'cooperation_stage', "varchar(20) NULL DEFAULT NULL");
$ensureColumn($prefix . 'crm_contract', 'crm_defqwa', "varchar(255) NULL DEFAULT NULL");

$ledgerModel = new \app\ledger\model\CustomerLedger();
$ledgerLogic = new \app\ledger\logic\LedgerLogic();

// CRM 客户/合同模型内部会实例化 ApiCommon（Field::getIndexField），CLI 下需注入
// 请求头与临时登录缓存（uid=1 仅作存在性校验，不影响 is_ledger_filter 的免权限路径）
$cliAuthKey = 'cli-test-' . md5($marker);
$adminUser = Db::name('admin_user')->where('id', 1)->find();
if ($adminUser) {
    \think\Cache::set('Auth_' . $cliAuthKey, ['userInfo' => $adminUser, 'sessionId' => 'cli-test', 'authKey' => $cliAuthKey], 600);
    \think\Request::instance()->header(['authkey' => $cliAuthKey, 'sessionid' => 'cli-test']);
}

$marker = 'LV-' . time() . '-' . rand(1000, 9999);
$mkUser = function ($suffix) use ($marker) {
    return (int)Db::name('admin_user')->insertGetId([
        'username' => $marker . '-' . $suffix,
        'password' => 'x', 'salt' => 'x',
        'realname' => '台账' . $suffix,
        'status' => 1, 'type' => 1, 'create_time' => time(),
    ]);
};

Db::startTrans();
try {
    $now = time();
    // 无任何角色/团队的普通账号、负责人账号、无关第三方账号
    $uPlain = $mkUser('plain');
    $uOwner = $mkUser('owner');
    $uOther = $mkUser('other');

    // 客户 + 合同（负责人均为 uOwner，普通账号无任何关联）
    $c1 = (int)Db::name('crm_customer')->insertGetId([
        'name' => $marker . '-客户', 'deal_time' => $now,
        'create_user_id' => $uOwner, 'owner_user_id' => $uOwner,
        'create_time' => $now, 'update_time' => $now,
    ]);
    $k1 = (int)Db::name('crm_contract')->insertGetId([
        'name' => $marker . '-合同', 'num' => 'HT-' . $marker,
        'customer_id' => $c1, 'total_price' => 0, 'discount_rate' => 0,
        'create_user_id' => $uOwner, 'owner_user_id' => $uOwner,
        'create_time' => $now, 'update_time' => $now,
    ]);

    // 两份台账：L1 由 uOther 登记并处理，L2 由 uOwner 登记处理
    $mkLedger = function ($registerId, $handlerId) use ($marker, $now, $c1, $k1) {
        return (int)Db::name('customer_ledger')->insertGetId([
            'customer_id' => $c1, 'business_id' => 0, 'contract_id' => $k1,
            'title' => $marker . '-反馈问题', 'description' => '',
            'feedback_user' => '反馈人', 'category' => '其他问题', 'status' => '待处理',
            'register_time' => $now, 'feedback_time' => $now, 'finish_time' => 0,
            'register_user_id' => $registerId, 'handler_user_id' => $handlerId,
            'remark' => $marker, 'create_time' => $now, 'update_time' => $now,
        ]);
    };
    $l1 = $mkLedger($uOther, $uOther);
    $l2 = $mkLedger($uOwner, $uOwner);

    // ===== 列表全员可见 =====
    $plainList = $ledgerModel->getDataList(['user_id' => $uPlain, 'limit' => 50, 'map' => ['keyword' => $marker]], $uPlain);
    fCheck((int)$plainList['dataCount'] === 2, '普通账号：列表可见全部台账（含他人登记/处理）');

    // ===== 详情全员可见 =====
    fCheck($ledgerModel->getAccessibleById($l1, $uPlain) !== null, '普通账号：可读他人台账详情');
    fCheck($ledgerModel->getAccessibleById($l1, $uOther) !== null, '登记/处理账号：详情不受影响');

    // ===== ID 过滤不再按范围裁剪 =====
    fCheck($ledgerModel->filterIdsByScope([$l1, $l2], $uPlain) === [$l1, $l2], '普通账号：filterIdsByScope 返回全部 ID');
    fCheck($ledgerModel->filterIdsByScope([], $uPlain) === [], '空 ID 列表返回空');

    // ===== 台账关联合同：仅存在性校验 =====
    fCheck($ledgerLogic->assertContractAccessible($k1, $uPlain) === '', '普通账号：可关联他人负责的合同（存在即可）');
    fCheck($ledgerLogic->assertContractAccessible(999999, $uPlain) === '合同不存在', '合同不存在仍被拒');

    // ===== 台账页筛选标志：CRM 客户/合同列表不套数据范围 =====
    $customerList = (new \app\crm\model\Customer())->getDataList([
        'user_id' => $uPlain, 'is_ledger_filter' => 1, 'search' => $marker, 'limit' => 50,
    ]);
    fCheck((int)$customerList['dataCount'] === 1, '台账筛选：普通账号可搜索到全部客户（不按负责人过滤）');
    $contractList = (new \app\crm\model\Contract())->getDataList([
        'user_id' => $uPlain, 'is_ledger_filter' => 1, 'search' => $marker, 'limit' => 50,
    ]);
    fCheck((int)$contractList['dataCount'] === 1, '台账筛选：普通账号可搜索到全部合同（不按负责人过滤）');

    Db::rollback();
} catch (Throwable $e) {
    Db::rollback();
    throw $e;
}

// 回滚后无残留断言
fCheck((int)Db::name('admin_user')->where('username', 'like', $marker . '%')->count() === 0, 'residue: 无测试用户残留');
fCheck((int)Db::name('customer_ledger')->where('remark', $marker)->count() === 0, 'residue: 无测试台账残留');
fCheck((int)Db::name('crm_customer')->where('name', 'like', $marker . '%')->count() === 0, 'residue: 无测试客户残留');

fwrite(STDOUT, "Ledger visibility behavior test passed ($checks assertions)\n");
if (isset($cliAuthKey)) {
    \think\Cache::rm('Auth_' . $cliAuthKey);
}
exit(0);
