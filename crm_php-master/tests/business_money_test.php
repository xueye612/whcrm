<?php
// Run with PHP and pdo_sqlite. This test uses an in-memory database.
define('APP_PATH', dirname(__DIR__) . '/application/');
require dirname(__DIR__) . '/thinkphp/base.php';
require dirname(__DIR__) . '/thinkphp/helper.php';
\think\Loader::addNamespace('app', APP_PATH);
\think\Config::set(['type' => 'sqlite', 'database' => ':memory:'], 'database');

use app\crm\model\Business;
use think\Db;

function getFieldGrantData($userId) { return []; }
function isSuperAdministrators($userId) { return true; }
function updateActionLog(...$args) {}
function RecordActionLog(...$args) {}

function check($condition, $message)
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

class BusinessForMoneyTest extends Business
{
    public function getDataById($id = '', $userId = 0, $model = '')
    {
        return db('crm_business')->where('business_id', $id)->find();
    }
}

Db::execute('CREATE TABLE crm_business (
    business_id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER, dealer_customer_id INTEGER,
    name TEXT, type_id INTEGER, status_id INTEGER, is_end INTEGER DEFAULT 0, status_time INTEGER,
    money DECIMAL(18,2), total_price DECIMAL(18,2), discount_rate DECIMAL(10,2),
    signing_method TEXT, business_category TEXT, create_user_id INTEGER, owner_user_id INTEGER,
    create_time INTEGER, update_time INTEGER
)');
Db::execute('CREATE TABLE crm_business_product (
    business_id INTEGER, product_id INTEGER CHECK(product_id > 0), price DECIMAL, sales_price DECIMAL,
    num DECIMAL, discount DECIMAL, unit TEXT, subtotal DECIMAL
)');
Db::execute('CREATE TABLE crm_business_data (business_id INTEGER, field TEXT, content TEXT, create_time INTEGER)');
Db::execute('CREATE TABLE crm_business_type (type_id INTEGER, is_display INTEGER, status INTEGER, structure_id TEXT)');
Db::execute('CREATE TABLE crm_business_status (status_id INTEGER, type_id INTEGER, order_id INTEGER)');
Db::execute('CREATE TABLE crm_customer (customer_id INTEGER, name TEXT)');
Db::execute('CREATE TABLE crm_business_log (
    business_id INTEGER, is_end INTEGER, status_id INTEGER, create_time INTEGER, owner_user_id INTEGER, remark TEXT
)');
Db::execute('CREATE TABLE crm_activity (
    type INTEGER, activity_type INTEGER, activity_type_id INTEGER, content TEXT,
    create_user_id INTEGER, update_time INTEGER, create_time INTEGER, customer_ids TEXT
)');
Db::execute('CREATE TABLE admin_field (
    types TEXT, types_id INTEGER, is_hidden INTEGER, field TEXT, name TEXT,
    form_type TEXT, is_unique INTEGER, is_null INTEGER, max_length INTEGER
)');
Db::execute("INSERT INTO admin_field VALUES ('crm_business', 0, 0, 'money', '商机金额', 'floatnumber', 0, 0, 50)");
Db::execute("INSERT INTO crm_business_type VALUES (10, 1, 1, '')");
Db::execute('INSERT INTO crm_business_status VALUES (11, 10, 1)');
Db::execute("INSERT INTO crm_customer VALUES (1, '客户'), (2, '代理商')");

$product = [
    'product_id' => 1, 'price' => '250.00', 'sales_price' => '200.00',
    'num' => 2, 'discount' => 20, 'unit' => '套', 'subtotal' => '400.00'
];
$create = [
    'customer_id' => 1, 'name' => '测试商机', 'type_id' => 10, 'status_id' => 11,
    'create_user_id' => 1, 'owner_user_id' => 1, 'product' => [$product],
    'total_price' => '360.45', 'discount_rate' => 10
];

$directModel = new BusinessForMoneyTest();
$direct = $directModel->createData($create);
check($direct !== false, '直签创建失败');
$directId = $direct['business_id'];
$row = $directModel->getDataById($directId);
check((float)$row['money'] === 360.45, '缺金额应完整保存有分的折后总价');
check($row['signing_method'] === 'company_direct', '直签推导错误');

$agentModel = new BusinessForMoneyTest();
$agent = $agentModel->createData($create + ['dealer_customer_id' => 2, 'money' => 0]);
check($agent !== false, '代理商机创建失败');
$agentId = $agent['business_id'];
$row = $agentModel->getDataById($agentId);
check((float)$row['money'] === 0.0 && $row['signing_method'] === 'dealer_signed', '明确的零元和代理签约应保存');

// 用现有推进字段模拟赢单后仍带有业务阶段编号的历史记录。
db('crm_business')->where('business_id', $directId)->update(['is_end' => 1, 'status_time' => 12345]);
$edit = ['user_id' => 1, 'dealer_customer_id' => 2, 'money' => '  ', 'status_id' => 999, 'is_end' => 0];
check($directModel->updateDataById($edit, $directId) !== false, '终态商机编辑失败');
$row = $directModel->getDataById($directId);
check((int)$row['is_end'] === 1 && (int)$row['status_id'] === 11 && (int)$row['status_time'] === 12345, '普通编辑重置了赢单状态');
check((float)$row['money'] === 360.45 && (float)$row['discount_rate'] === 10.0, '缺少产品的编辑覆写了相关金额或折扣');
check(db('crm_business_product')->where('business_id', $directId)->count() == 1, '缺少产品的编辑删除了原产品');
check($row['signing_method'] === 'dealer_signed', '终态编辑应允许选择代理商');

$edit = ['user_id' => 1, 'product' => [$product], 'total_price' => '320.00', 'discount_rate' => 20];
check($directModel->updateDataById($edit, $directId) !== false, '折扣修改失败');
$row = $directModel->getDataById($directId);
check((float)$row['money'] === 320.00 && (int)$row['is_end'] === 1, '缺金额的产品编辑应使用新折后金额并保留终态');

check($agentModel->updateDataById($edit + ['money' => '0.00'], $agentId) !== false, '显式零元编辑失败');
check((float)$agentModel->getDataById($agentId)['money'] === 0.0, '元数据编辑改变了显式零元');
check($agentModel->updateDataById(['user_id' => 1], $agentId) !== false, '历史金额记录编辑失败');
check((float)$agentModel->getDataById($agentId)['money'] === 0.0, '缺产品提交时不得推断历史零元');
check($agentModel->updateDataById(['user_id' => 1, 'money' => '95.50', 'product' => []], $agentId) !== false, '全部移除产品保存失败');
$row = $agentModel->getDataById($agentId);
check((float)$row['money'] === 95.50 && (float)$row['total_price'] === 0.0, '全部移除产品后应保留手输金额并清空产品总价 ' . json_encode($row));
check(db('crm_business_product')->where('business_id', $agentId)->count() == 0, '显式提交空产品数组应清空产品');

$bad = $edit;
$bad['product'][0]['product_id'] = 0;
$bad['total_price'] = '1.00';
check($directModel->updateDataById($bad, $directId) === false, '产品写入失败时编辑应返回失败');
$row = $directModel->getDataById($directId);
check((float)$row['money'] === 320.00 && db('crm_business_product')->where('business_id', $directId)->count() == 1, '产品写入失败后应同时回滚商机金额和原产品');
check((new BusinessForMoneyTest())->createData(array_replace($create, ['product' => $bad['product']])) === false, '产品写入失败时新建应返回失败');
check(db('crm_business')->count() == 2, '产品写入失败后不得留下新建商机');

echo "商机金额与终态 SQLite 回归测试通过\n";
