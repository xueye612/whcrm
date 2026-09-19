<?php
/**
 * 任务页（taskExamine/task-index，oa/task/myTask）CASE 排序回归测试。
 *
 * 根因：本版 ThinkPHP 的 Query::order() 将字符串按逗号拆为数组，parseOrder 再按首个空格
 * 把 'CASE WHEN ...' 的首个单词 'CASE' 当字段名转义为 `CASE`，产生
 * SQLSTATE[42S22] Unknown column 'CASE' in 'order clause'。
 * 修复：CASE/表达式排序必须使用 orderRaw()（Expression 原样透传）；普通排序字段使用白名单映射。
 * 外层事务包裹夹具并回滚，不留数据。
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
function orderCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

restore_error_handler();

# ---------- 源码断言：oa myTask 使用 orderRaw，不再把 CASE 当普通字段传 order ----------
$oaTask = file_get_contents(__DIR__ . '/../application/oa/controller/Task.php');
orderCheck(substr_count($oaTask, "orderRaw('CASE WHEN t.status = 5 THEN 1 ELSE 0 END ASC, CASE WHEN t.stop_time = 0 THEN 1 ELSE 0 END ASC, t.stop_time ASC, t.task_id DESC')") === 2,
    'oa myTask 两个分支（本人/下属）均使用 orderRaw 传递 CASE 排序');
orderCheck(strpos($oaTask, "->order('CASE") === false, '不再通过 order() 直接传 CASE 表达式');
orderCheck(strpos($oaTask, "Unknown column 'CASE'") !== false, '代码注释记录根因');
# 工作台（work/model/Task）排序字段为白名单映射，不拼接前端原始字段
# r4 集成说明：getSplicingSortParam 采用 Codex 基线重写版——
# (int) 强转 + isset 白名单校验后回落 sortField=3（stop_time），等价实现"禁止直接拼接"。
$workTask = file_get_contents(__DIR__ . '/../application/work/model/Task.php');
orderCheck(strpos($workTask, 'function getSplicingSortParam') !== false, '工作台排序经统一入口');
orderCheck(preg_match('/\$sortFieldArray = \[1 => \'top_order_id\', 2 => \'create_time\', 3 => \'stop_time\', 4 => \'update_time\', 5 => \'priority\'\]/', $workTask) === 1,
    '普通排序字段使用固定白名单映射');
orderCheck(strpos($workTask, "\$sortField = !empty(\$param['sort_field']) ? (int)\$param['sort_field'] : 3;") !== false,
    '排序字段参数强制整型转换（不拼接原始输入）');
orderCheck(strpos($workTask, 'if (!isset($sortFieldArray[$sortField])) $sortField = 3;') !== false,
    '白名单外字段回落 stop_time（sortField=3），禁止直接拼接');
orderCheck(strpos($workTask, "\$result .= 'task.' . \$sortFieldArray[\$sortField] . ' ' . \$sortValue;") !== false,
    '最终排序仅使用白名单映射后的字段名');
orderCheck(strpos($workTask, 'orderRaw($order)') !== false,
    'getDataList 与 getMyTaskList 共用 orderRaw 传递 CASE 排序（无 order($order) 直传）');

# ---------- 真实数据库行为：orderRaw 生成合法 SQL 且排序符合预期 ----------
$now = time();
$mk = function ($status, $stop, $name) use ($now) {
    return ['name' => $name, 'create_user_id' => 1, 'main_user_id' => 1, 'owner_user_id' => ',1,',
        'create_time' => $now, 'update_time' => $now, 'status' => $status, 'stop_time' => $stop,
        'is_top' => 0, 'ishidden' => 0, 'priority' => 1];
};
Db::startTrans();
try {
    # 期望顺序：未完成有截止(早) → 未完成无截止 → 已完成；同组内 stop_time 升序、task_id 降序兜底
    $tDone2 = (int)Db::name('task')->insertGetId($mk(5, 200, 'TEST-CASE-done2'));
    $tActiveEarly = (int)Db::name('task')->insertGetId($mk(1, 50, 'TEST-CASE-early'));
    $tNoDeadline = (int)Db::name('task')->insertGetId($mk(1, 0, 'TEST-CASE-nodeadline'));
    $tActiveLate = (int)Db::name('task')->insertGetId($mk(1, 300, 'TEST-CASE-late'));
    $tDone1 = (int)Db::name('task')->insertGetId($mk(5, 100, 'TEST-CASE-done1'));

    $rows = Db::name('task')->alias('t')
        ->where('t.name', 'like', 'TEST-CASE-%')
        ->field('t.task_id,t.status,t.stop_time')
        ->orderRaw('CASE WHEN t.status = 5 THEN 1 ELSE 0 END ASC, CASE WHEN t.stop_time = 0 THEN 1 ELSE 0 END ASC, t.stop_time ASC, t.task_id DESC')
        ->select();
    $ids = array_map(function ($r) { return (int)$r['task_id']; }, $rows);
    orderCheck($ids === [$tActiveEarly, $tActiveLate, $tNoDeadline, $tDone1, $tDone2],
        '排序符合预期：未完成有截止(升序) → 未完成无截止 → 已完成(组内截止升序)（实际 ' . json_encode($ids) . '）');
    $sql = Db::name('task')->getLastSql();
    orderCheck(strpos($sql, 'ORDER BY CASE WHEN t.status = 5 THEN 1 ELSE 0 END') !== false,
        'orderRaw 原样透传 CASE 表达式');
    orderCheck(strpos($sql, '`CASE`') === false && strpos($sql, "'CASE'") === false,
        'CASE 不再被当作字段名转义（无 Unknown column 风险）');

    # 根因复现佐证：普通 order() 传 CASE 字符串会被拆分转义（说明为何必须 orderRaw）
    try {
        Db::name('task')->alias('t')->where('t.name', 'like', 'TEST-CASE-%')
            ->order('CASE WHEN t.status = 5 THEN 1 ELSE 0 END ASC, t.task_id DESC')->select();
        $mangled = Db::name('task')->getLastSql();
        orderCheck(strpos($mangled, '`CASE`') !== false, '佐证：order() 字符串会转义出 `CASE`（根因）');
    } catch (\Exception $e) {
        orderCheck(strpos((string)$e->getMessage(), "Unknown column 'CASE'") !== false, '佐证：order() 字符串触发 Unknown column CASE（根因）');
    }
} finally {
    Db::rollback();
}
orderCheck((int)Db::name('task')->where('name', 'like', 'TEST-CASE-%')->count() === 0, '回滚无残留');

echo "oa_task_case_order_test.php: all {$checks} checks passed\n";
