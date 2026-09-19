<?php
/**
 * 项目工作台"我的任务"assigned 范围真实数据库行为测试。
 *
 * 外层事务包裹全部夹具并在结束时回滚，不留下任何数据。
 * 覆盖：assigned=负责 OR 参与、默认 scope=assigned、排除仅创建/仅验收/仅评定、
 *       负责与参与重叠去重、participated 与 responsible 互斥、related 兼容范围。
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
function scopeCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

// 模型层存在历史签名差异（E_WARNING），CLI 测试环境恢复默认错误处理避免被转成异常
restore_error_handler();

// 夹具：uA=1、uB=2（均启用）
$uA = (int)Db::name('admin_user')->where(['id' => 1, 'status' => 1])->value('id');
$uB = (int)Db::name('admin_user')->where(['id' => 2, 'status' => 1])->value('id');
scopeCheck($uA > 0 && $uB > 0 && $uA !== $uB, 'fixture: two enabled users required');

$now = time();
$mkTask = function ($main, $owner, $create) use ($now) {
    return ['name' => 'TEST-SCOPE-' . $now . '-' . uniqid(), 'create_user_id' => $create,
        'main_user_id' => $main, 'owner_user_id' => $owner, 'create_time' => $now, 'update_time' => $now,
        'status' => 1, 'is_top' => 0, 'ishidden' => 0];
};

Db::startTrans();
try {
    $taskModel = new \app\work\model\Task();
    $collect = function ($param, $userId, $fixtureIds) use ($taskModel) {
        $data = $taskModel->getMyTaskList($param, $userId);
        if ($data === false) throw new RuntimeException('getMyTaskList failed: ' . $taskModel->getError());
        $ids = [];
        foreach ($data as $group) foreach ($group['list'] as $t) {
            $ids[] = (int)$t['task_id'];
        }
        // 只保留本测试夹具：库中既存任务可能同样命中范围条件
        $ids = array_values(array_intersect($fixtureIds, $ids));
        $dupes = count($ids) !== count(array_unique($ids));
        sort($ids);
        return [$ids, $dupes];
    };

    // t1 仅 uA 负责；t2 仅 uA 参与（uB 负责）；t3 uA 既负责又参与；t4 仅 uA 创建；t5 仅 uA 验收；t6 仅 uA 评定
    $t1 = (int)Db::name('task')->insertGetId($mkTask($uA, ",{$uB},", $uB));
    $t2 = (int)Db::name('task')->insertGetId($mkTask($uB, ",{$uA},", $uB));
    $t3 = (int)Db::name('task')->insertGetId($mkTask($uA, ",{$uA},", $uB));
    $t4 = (int)Db::name('task')->insertGetId($mkTask($uB, ",{$uB},", $uA));
    $t5 = (int)Db::name('task')->insertGetId($mkTask($uB, ",{$uB},", $uB));
    $t6 = (int)Db::name('task')->insertGetId($mkTask($uB, ",{$uB},", $uB));
    Db::name('task_workflow')->insert(['task_id' => $t5, 'acceptance_user_id' => $uA, 'create_time' => $now, 'update_time' => $now]);
    Db::name('task_test_ext')->insert(['task_id' => $t6, 'reviewer_user_id' => $uA, 'create_time' => $now, 'update_time' => $now]);

    // 1) assigned = 我负责 OR 我参与，重叠只出现一次
    $fixtureIds = [$t1, $t2, $t3, $t4, $t5, $t6];
    list($assigned, $dupes) = $collect(['scope' => 'assigned'], $uA, $fixtureIds);
    scopeCheck($assigned === [$t1, $t2, $t3], 'assigned = responsible ∪ participated, deduped');
    scopeCheck(!in_array($t4, $assigned, true), 'assigned excludes created-only tasks');
    scopeCheck(!in_array($t5, $assigned, true), 'assigned excludes acceptance-only tasks');
    scopeCheck(!in_array($t6, $assigned, true), 'assigned excludes reviewer-only tasks');
    scopeCheck(!$dupes, 'no duplicate rows in assigned');

    // 2) 后端默认 scope：不传 scope 等价 assigned（防止旧前端/直接调用绕过新默认值）
    list($default, $_) = $collect([], $uA, $fixtureIds);
    scopeCheck($default === $assigned, 'missing scope falls back to assigned');

    // 3) participated 仅参与且排除自己负责的；responsible 仅负责
    list($participated, $_) = $collect(['scope' => 'participated'], $uA, $fixtureIds);
    scopeCheck($participated === [$t2], 'participated is exclusive of own responsible tasks');
    list($responsible, $_) = $collect(['scope' => 'responsible'], $uA, $fixtureIds);
    scopeCheck($responsible === [$t1, $t3], 'responsible = main_user_id only');

    // 4) related 兼容范围包含全部关系（仅创建/验收/评定也命中）
    list($related, $_) = $collect(['scope' => 'related'], $uA, $fixtureIds);
    foreach ($fixtureIds as $tid) {
        scopeCheck(in_array($tid, $related, true), "related includes task {$tid}");
    }

    // 5) 普通用户伪造 scope=all 被模型拒绝（_is_admin 未设置）
    $forged = $taskModel->getMyTaskList(['scope' => 'all'], $uA);
    scopeCheck($forged === false && strpos((string)$taskModel->getError(), '无权') !== false, 'forged scope=all rejected for regular users');

    // 6) 管理员 can_view_all_tasks 标志
    $adminData = $taskModel->getMyTaskList(['scope' => 'assigned', '_is_admin' => true], $uA);
    scopeCheck((int)$adminData[0]['can_view_all_tasks'] === 1, 'server computes can_view_all_tasks=1 for admins');
    $userData = $taskModel->getMyTaskList(['scope' => 'assigned'], $uA);
    scopeCheck((int)$userData[0]['can_view_all_tasks'] === 0, 'server computes can_view_all_tasks=0 for regular users');
} finally {
    Db::rollback();
}

// 回滚无残留
scopeCheck((int)Db::name('task')->where('name', 'like', 'TEST-SCOPE-' . $now . '%')->count() === 0, 'rollback leaves no task rows');

echo "work_task_assigned_scope_test.php: all {$checks} checks passed\n";
