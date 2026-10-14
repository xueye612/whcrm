<?php
/**
 * 收支编辑授权行为测试（真实测试库）。
 *
 * 验证 isRecordEditable / isRelationTargetEditable 的编辑授权语义：
 *   - 对象负责人可编辑；团队成员需 crm_team.auth=2（读写），
 *     存在 finance_auth 列时还需 finance_auth=1；
 *   - 只读成员（auth=1）即使有 finance_auth 也不可编辑（普通查看不自动升级）；
 *   - auth=2 但 finance_auth=0 不可编辑；
 *   - 主关联路径（合同>商机>客户）判定，客户团队权限不绕过合同路径；
 *   - 无关联（公司类型）记录非管理员不可编辑；
 *   - isRelationTargetEditable 对目标对象执行同等编辑授权校验；
 *   - isRecordAccessible（读/删除口径）不受影响：只读可见成员仍可见（可读/删口径未放开删除）。
 *
 * 前置：可选环境变量 CRM_TEST_DB_*；夹具在外层事务内创建并回滚。
 */

define('APP_PATH', dirname(__DIR__) . '/application/');
define('CONF_PATH', dirname(__DIR__) . '/config/');
define('RUNTIME_PATH', dirname(__DIR__) . '/runtime/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\Loader::addNamespace('app', APP_PATH);
require THINK_PATH . 'helper.php';
require APP_PATH . 'common.php';

// 强制一次性测试库：未显式指定即拒绝运行（可用 tests/create_notify_test_db.php 创建）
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

// 一次性库标识校验：无标识（含误指业务库）即拒绝写入
try {
    $markerVerified = \think\Db::name('glm_test_marker')->where('id', 1)->value('marker') === 'disposable-test-db';
} catch (\Throwable $e) {
    $markerVerified = false;
}
if (!$markerVerified) {
    fwrite(STDERR, "SKIP: 目标库 {$testDb} 缺少一次性测试标识（5kcrm_glm_test_marker），拒绝在业务库或未知库执行写入测试。\n");
    exit(2);
}

$model = new \app\finance\model\FinanceRecord();

// finance_auth 列存在性（影响团队路径是否额外要求 finance_auth=1）
$financeAuthEnabled = false;
try {
    $financeAuthEnabled = in_array('finance_auth', (array)Db::name('crm_team')->getTableInfo('', 'fields'), true);
} catch (\Throwable $e) {
}

$marker = 'FEA-' . time() . '-' . rand(1000, 9999);
$mkUser = function ($suffix) use ($marker) {
    return (int)Db::name('admin_user')->insertGetId([
        'username' => $marker . '-' . $suffix,
        'password' => 'x', 'salt' => 'x',
        'realname' => '财务' . $suffix,
        'status' => 1, 'type' => 1, 'create_time' => time(),
    ]);
};
$mkTeam = function ($userId, $types, $targetId, $auth, $financeAuth) use ($financeAuthEnabled) {
    $row = [
        'types' => $types,
        'target_id' => $targetId,
        'team_user_id' => (string)(int)$userId,
        'auth' => $auth,
    ];
    if ($financeAuthEnabled) {
        $row['finance_auth'] = $financeAuth;
    }
    return (int)Db::name('crm_team')->insertGetId($row);
};

Db::startTrans();
try {
    $now = time();
    // 用户：负责人 / 只读+财务 / 读写+财务 / 读写无财务 / 客户读写 / 无权限
    $uOwner = $mkUser('owner');
    $uRo = $mkUser('ro');
    $uRw = $mkUser('rw');
    $uRwNoFa = $mkUser('rwnofa');
    $uCustRw = $mkUser('custrw');
    $uPlain = $mkUser('plain');

    // 客户 + 两份合同（K1 负责人为 uOwner，K2 负责人为无关人）
    $otherOwner = $mkUser('other');
    $c1 = (int)Db::name('crm_customer')->insertGetId([
        'name' => $marker . '-客户', 'deal_time' => $now,
        'create_user_id' => $otherOwner, 'owner_user_id' => $otherOwner,
        'create_time' => $now, 'update_time' => $now,
    ]);
    $k1 = (int)Db::name('crm_contract')->insertGetId([
        'name' => $marker . '-合同1', 'num' => 'HT-' . $marker . '-1',
        'customer_id' => $c1, 'total_price' => 0, 'discount_rate' => 0,
        'create_user_id' => $otherOwner, 'owner_user_id' => $uOwner,
        'create_time' => $now, 'update_time' => $now,
    ]);
    $k2 = (int)Db::name('crm_contract')->insertGetId([
        'name' => $marker . '-合同2', 'num' => 'HT-' . $marker . '-2',
        'customer_id' => $c1, 'total_price' => 0, 'discount_rate' => 0,
        'create_user_id' => $otherOwner, 'owner_user_id' => $otherOwner,
        'create_time' => $now, 'update_time' => $now,
    ]);

    // 团队：K1 合同团队（只读+财务 / 读写+财务 / 读写无财务）；C1 客户团队（读写+财务）
    $mkTeam($uRo, 4, $k1, 1, 1);
    $mkTeam($uRw, 4, $k1, 2, 1);
    if ($financeAuthEnabled) {
        $mkTeam($uRwNoFa, 4, $k1, 2, 0);
    }
    $mkTeam($uCustRw, 1, $c1, 2, 1);

    // 收支记录：R1 关联合同 K1（冗余客户 C1）；R2 仅关联客户 C1；R3 无关联
    $mkRecord = function ($relType, $contractId, $businessId, $customerId) use ($marker, $now) {
        return (int)Db::name('finance_record')->insertGetId([
            'direction' => 'expense',
            'amount' => 100,
            'occur_date' => date('Y-m-d', $now),
            'rel_type' => $relType,
            'contract_id' => $contractId,
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'remark' => $marker,
            'create_user_id' => 1,
            'create_time' => $now,
            'update_time' => $now,
        ]);
    };
    $r1 = $mkRecord('contract', $k1, 0, $c1);
    $r2 = $mkRecord('customer', 0, 0, $c1);
    $r3 = $mkRecord('none', 0, 0, 0);

    // ===== 编辑授权正反例 =====
    fCheck($model->isRecordEditable($r1, 1) === true, 'admin 用户可编辑');
    fCheck($model->isRecordEditable($r1, $uOwner) === true, '合同负责人可编辑');
    fCheck($model->isRecordEditable($r1, $uRw) === true, '合同团队 auth=2+finance_auth=1 可编辑');
    fCheck($model->isRecordEditable($r1, $uRo) === false, '合同团队 auth=1（只读）不可编辑');
    if ($financeAuthEnabled) {
        fCheck($model->isRecordEditable($r1, $uRwNoFa) === false, 'auth=2 但 finance_auth=0 不可编辑');
    }
    fCheck($model->isRecordEditable($r1, $uCustRw) === false, '客户团队权限不绕过合同路径（无跨路径继承）');
    fCheck($model->isRecordEditable($r1, $uPlain) === false, '非团队成员不可编辑');
    fCheck($model->isRecordEditable($r2, $uCustRw) === true, '客户关联记录：客户团队 auth=2+finance_auth=1 可编辑');
    fCheck($model->isRecordEditable($r2, $uRo) === false, '客户关联记录：非本客户团队成员不可编辑');
    fCheck($model->isRecordEditable($r3, $uPlain) === false, '无关联（公司类型）记录非管理员不可编辑');
    fCheck($model->isRecordEditable($r3, 1) === true, '无关联记录管理员可编辑');

    // ===== 修改关联的目标对象编辑授权 =====
    fCheck($model->isRelationTargetEditable(['contract_id' => $k1, 'business_id' => 0, 'customer_id' => 0], $uRw) === true, '目标合同可编辑授权通过');
    fCheck($model->isRelationTargetEditable(['contract_id' => $k1, 'business_id' => 0, 'customer_id' => 0], $uRo) === false, '目标合同只读成员被拒（防伪造关联越权）');
    fCheck($model->isRelationTargetEditable(['contract_id' => $k2, 'business_id' => 0, 'customer_id' => 0], $uCustRw) === false, '目标合同 K2 客户权限不继承');
    fCheck($model->isRelationTargetEditable(['contract_id' => 0, 'business_id' => 0, 'customer_id' => $c1], $uCustRw) === true, '目标客户可编辑授权通过');
    fCheck($model->isRelationTargetEditable(['contract_id' => 0, 'business_id' => 0, 'customer_id' => 0], $uPlain) === true, '改为无关联不受对象权限限制');
    fCheck($model->isRelationTargetEditable(['contract_id' => $k1, 'business_id' => 0, 'customer_id' => 0], 1) === true, '管理员目标校验通过');

    // ===== 读/删除口径不放开 =====
    fCheck($model->isRecordAccessible($r1, $uRo) === true, '只读+财务成员仍可见（读口径不变）');
    fCheck($model->isRecordEditable($r1, $uRo) === false, '可见不等于可编辑（删除口径未放开）');
    fCheck($model->isRecordAccessible($r1, $uPlain) === false, '无关成员不可见');

    // ===== 控制器层正反例（反射注入 param/userInfo，跳过登录态，数据范围真实计算）=====
    // CLI 下 model() 助手按当前模块解析类名，先固定为 finance 模块
    \think\Request::instance()->module('finance');
    $makeController = function ($param, $userInfo) {
        $ref = new ReflectionClass(\app\finance\controller\Record::class);
        $c = $ref->newInstanceWithoutConstructor();
        $c->param = $param;
        $c->userInfo = $userInfo;
        return $c;
    };
    $resultOf = function ($response) {
        $data = $response->getData();
        return is_array($data) ? $data : [];
    };
    $userRow = function ($id) {
        return Db::name('admin_user')->where('id', $id)->find();
    };
    // 读写+财务成员：编辑成功
    $res = $resultOf($makeController(['id' => $r1, 'remark' => $marker . '-edited'], $userRow($uRw))->update());
    fCheck(($res['data'] ?? '') === '编辑成功', 'controller: 读写+财务成员编辑成功');
    fCheck(Db::name('finance_record')->where('record_id', $r1)->value('remark') === $marker . '-edited', 'controller: 编辑已落库');
    // 只读成员（即使假设其拥有接口更新角色）：数据范围拒绝
    $res = $resultOf($makeController(['id' => $r1, 'remark' => $marker . '-deny'], $userRow($uRo))->update());
    fCheck(($res['error'] ?? '') === '无权限', 'controller: 只读成员数据范围拒绝（普通查看不自动升级）');
    fCheck(Db::name('finance_record')->where('record_id', $r1)->value('remark') === $marker . '-edited', 'controller: 拒绝时未写入');
    // 伪造关联越权：把记录改挂到无编辑授权的合同 K2
    $res = $resultOf($makeController(['id' => $r1, 'contract_id' => $k2], $userRow($uRw))->update());
    fCheck(($res['error'] ?? '') === '无权限关联所选对象', 'controller: 改挂无授权合同被拒（防伪造关联越权）');
    fCheck((int)Db::name('finance_record')->where('record_id', $r1)->value('contract_id') === $k1, 'controller: 关联未被篡改');
    // 客户有权成员把客户关联记录改挂合同（其无合同授权）被拒
    $res = $resultOf($makeController(['id' => $r2, 'contract_id' => $k2], $userRow($uCustRw))->update());
    fCheck(($res['error'] ?? '') === '无权限关联所选对象', 'controller: 客户有权成员改挂合同被拒');
    // 客户有权成员编辑客户关联记录成功
    $res = $resultOf($makeController(['id' => $r2, 'remark' => $marker . '-cust'], $userRow($uCustRw))->update());
    fCheck(($res['data'] ?? '') === '编辑成功', 'controller: 客户读写+财务成员编辑客户关联记录成功');

    Db::rollback();
} catch (Throwable $e) {
    Db::rollback();
    throw $e;
}

// 回滚后无残留断言
fCheck((int)Db::name('admin_user')->where('username', 'like', $marker . '%')->count() === 0, 'residue: 无测试用户残留');
fCheck((int)Db::name('crm_customer')->where('name', 'like', $marker . '%')->count() === 0, 'residue: 无测试客户残留');
fCheck((int)Db::name('finance_record')->where('remark', $marker)->count() === 0, 'residue: 无测试收支记录残留');

fwrite(STDOUT, "Finance edit auth behavior test passed ($checks assertions" . ($financeAuthEnabled ? ', finance_auth 列存在' : ', finance_auth 列不存在（跳过该维度）') . ")\n");
exit(0);
