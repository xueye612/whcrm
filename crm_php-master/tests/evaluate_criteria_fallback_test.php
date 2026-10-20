<?php
/**
 * 评估任务说明自动带入逻辑测试（一次性测试库，反射调用真实 controller 方法）。
 *
 * 覆盖 resolveDefaultAcceptanceCriteria 来源优先级（workflowRead 默认值与
 * evaluate 兜底共用）：
 *   已有 task_workflow.acceptance_criteria → task.description → 实际关联
 *   customer_ledger.description（ledger_id 升序确定性）→ 空；
 * 富文本空值（空白/<p><br></p>/&nbsp;）跳过取下一来源；多台账关联取
 * ledger_id 最小的有描述行；台账按 task_id 实际关联，不按名称匹配。
 *
 * 运行：CRM_TEST_DB_NAME=crm_notify_test php crm_php-master/tests/evaluate_criteria_fallback_test.php
 */

define('APP_PATH', dirname(__DIR__) . '/application/');
define('CONF_PATH', dirname(__DIR__) . '/config/');
define('RUNTIME_PATH', dirname(__DIR__) . '/runtime/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\Loader::addNamespace('app', APP_PATH);
require THINK_PATH . 'helper.php';

$testDb = getenv('CRM_TEST_DB_NAME');
if (!$testDb) {
    fwrite(STDERR, "SKIP: 未设置 CRM_TEST_DB_NAME。请先用 `php tests/create_notify_test_db.php crm_notify_test` 创建一次性测试库。\n");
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
function eCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

restore_error_handler();

try {
    $markerVerified = Db::name('glm_test_marker')->where('id', 1)->value('marker') === 'disposable-test-db';
} catch (\Throwable $e) {
    $markerVerified = false;
}
if (!$markerVerified) {
    fwrite(STDERR, "SKIP: 目标库 {$testDb} 缺少一次性测试标识，拒绝执行。\n");
    exit(2);
}

// 反射调用 controller protected 方法（与行为测试 ledgerSyncOwner 同方式）
\think\Request::instance()->module('work');
$ref = new ReflectionClass(\app\work\controller\Task::class);
$controller = $ref->newInstanceWithoutConstructor();
$method = $ref->getMethod('resolveDefaultAcceptanceCriteria');
$method->setAccessible(true);
$resolve = function ($taskId, $wf) use ($method, $controller) {
    return $method->invoke($controller, $taskId, $wf);
};

// 测试库 customer_ledger 补 P0 漂移列（幂等；兜底查询依赖 task_id 实际关联）
$hasTaskIdCol = (int)Db::query("SELECT COUNT(*) c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='5kcrm_customer_ledger' AND COLUMN_NAME='task_id'")[0]['c'];
if (!$hasTaskIdCol) {
    Db::execute("ALTER TABLE `5kcrm_customer_ledger` ADD COLUMN `task_id` INT(11) NOT NULL DEFAULT 0 COMMENT '关联任务ID'");
}

$marker = 'EVAL-' . time() . '-' . rand(1000, 9999);
Db::startTrans();
try {
    $mkTask = function ($description = '') use ($marker) {
        return (int)Db::name('task')->insertGetId([
            'name' => $marker . '-T', 'create_user_id' => 1, 'main_user_id' => 1,
            'create_time' => time(), 'update_time' => time(), 'status' => 1,
            'ishidden' => 0, 'is_archive' => 0, 'description' => $description,
        ]);
    };
    $mkLedger = function ($taskId, $description) {
        return (int)Db::name('customer_ledger')->insertGetId([
            'customer_id' => 0, 'title' => 'L', 'description' => $description,
            'status' => '处理中', 'handler_user_id' => 1, 'register_user_id' => 1,
            'task_id' => $taskId, 'create_time' => time(), 'update_time' => time(),
        ]);
    };

    // 1. 所有来源为空
    $t1 = $mkTask();
    list($v, $src) = $resolve($t1, null);
    eCheck($v === '' && $src === '', '空来源: 返回空');

    // 2. 任务描述兜底
    $t2 = $mkTask('任务描述内容A');
    list($v, $src) = $resolve($t2, null);
    eCheck($v === '任务描述内容A' && $src === 'task', '任务描述: 优先于台账');

    // 3. 已有说明最优先（wf 非空且有效）
    $t3 = $mkTask('任务描述内容B');
    Db::name('task_workflow')->insert(['task_id' => $t3, 'main_status' => '待评估', 'acceptance_criteria' => '已有人工说明', 'version' => 1, 'update_time' => time()]);
    $wf3 = Db::name('task_workflow')->where('task_id', $t3)->find();
    list($v, $src) = $resolve($t3, $wf3);
    eCheck($v === '已有人工说明' && $src === 'workflow', '已有说明: 不被任务/台账描述覆盖');
    $mkLedger($t3, '台账描述C');

    // 4. 台账兜底（任务描述为空）
    $t4 = $mkTask();
    $mkLedger($t4, '台账描述D');
    list($v, $src) = $resolve($t4, null);
    eCheck($v === '台账描述D' && $src === 'ledger', '台账兜底: 任务描述空时生效');

    // 5. 富文本空值跳过：任务描述为 <p><br></p> → 取台账
    $t5 = $mkTask('<p><br></p>');
    $mkLedger($t5, '台账描述E');
    list($v, $src) = $resolve($t5, null);
    eCheck($v === '台账描述E' && $src === 'ledger', '富文本空值: 任务描述无效时跳过');

    // 6. wf 说明为富文本空值 → 跳过取任务描述
    $t6 = $mkTask('任务描述F');
    Db::name('task_workflow')->insert(['task_id' => $t6, 'main_status' => '待评估', 'acceptance_criteria' => '&nbsp;', 'version' => 1, 'update_time' => time()]);
    $wf6 = Db::name('task_workflow')->where('task_id', $t6)->find();
    list($v, $src) = $resolve($t6, $wf6);
    eCheck($v === '任务描述F' && $src === 'task', 'wf 空富文本: 视为无说明取任务描述');

    // 7. 多台账关联：ledger_id 升序取第一条有描述的（确定性，不随机）
    $t7 = $mkTask();
    $lgB = $mkLedger($t7, '台账B（较晚）');
    $lgA = $mkLedger($t7, '台账A（较早）');
    // 修正顺序：直接控制 ledger_id 大小
    if ($lgA > $lgB) { // 交换描述，保证"较小 id 的描述"胜出断言语义稳定
        Db::name('customer_ledger')->where('ledger_id', $lgA)->update(['description' => '台账B（较晚）']);
        Db::name('customer_ledger')->where('ledger_id', $lgB)->update(['description' => '台账A（较早）']);
    }
    list($v, $src) = $resolve($t7, null);
    eCheck($src === 'ledger', '多台账: 来源为 ledger');
    $firstId = (int)Db::name('customer_ledger')->where('task_id', $t7)->order('ledger_id asc')->value('ledger_id');
    $firstDesc = (string)Db::name('customer_ledger')->where('ledger_id', $firstId)->value('description');
    eCheck($v === $firstDesc, '多台账: 取 ledger_id 最小的有描述行（确定性）');

    // 8. 台账按 task_id 实际关联：无关联的其他客户台账不混入
    $t8 = $mkTask();
    $mkLedger(0, '其他任务的台账描述'); // task_id=0 无关联
    list($v, $src) = $resolve($t8, null);
    eCheck($v === '' && $src === '', '关联边界: 无关联台账不混入');

    // 9. 清洗：任务描述含脚本 → 清洗后返回
    $t9 = $mkTask('<p>正常</p><script>alert(1)</script><p onclick="x()">y</p>');
    list($v, $src) = $resolve($t9, null);
    eCheck($src === 'task' && strpos($v, 'script') === false && strpos($v, 'onclick') === false && strpos($v, '正常') !== false, '清洗: 描述来源经白名单清洗');

    Db::rollback();
} catch (Throwable $e) {
    Db::rollback();
    throw $e;
}

fwrite(STDOUT, "Evaluate criteria fallback test passed ($checks assertions, db={$testDb})\n");
exit(0);
