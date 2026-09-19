<?php

# 我的工作台导出口径行为测试：真执行 Task::myTaskTimeConditions 的函数体（纯静态方法，无 $this 依赖），
# 验证 time_type=6（已延期）的列表口径，并证明导出在统一范围下不再叠加旧 getTimeParam 双口径。

function checkCond($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

# 从模型源码提取 myTaskTimeConditions 并独立定义（避免加载整个模型类链）
$src = file_get_contents(__DIR__ . '/../application/work/model/Task.php');
$ok = preg_match('/public static function myTaskTimeConditions\(\$timeType\).*?\n    \}/s', $src, $m);
checkCond($ok === 1, 'myTaskTimeConditions found in the model source');
eval(str_replace('public static function', 'function', $m[0]));

# ---------- 列表口径：time_type=6 已延期 = 有截止时间 + 已过 + 未完成 ----------
$overdue = myTaskTimeConditions(6);
$overdueLegacy = myTaskTimeConditions('6');
checkCond($overdue === $overdueLegacy, 'time_type 接受数字与字符串（旧面板传数字 6）');
checkCond(count($overdue) === 3, 'overdue yields three conditions');
checkCond(in_array(['task.stop_time', '>', 0], $overdue), 'overdue requires a deadline');
checkCond(in_array(['task.status', '<>', 5], $overdue), 'overdue excludes completed tasks (status=5)');
$hasPast = false;
foreach ($overdue as $c) {
    if ($c[0] === 'task.stop_time' && $c[1] === '<' && $c[2] <= time()) { $hasPast = true; }
}
checkCond($hasPast, 'overdue requires the deadline to be in the past');

# 旧导出口径（TaskLogic::getTimeParam type=6）= "status=2 OR stop_time>=now"，与列表口径不同：
# 一个 status=1 的已延期任务满足列表口径，但既不满足 status=2 也不满足 stop_time>=now → 求交必漏。
# 因此导出在统一范围（_scope_task_ids）下必须跳过旧口径。
$logic = file_get_contents(__DIR__ . '/../application/oa/logic/TaskLogic.php');
checkCond(strpos($logic, "\$timeWhere = \$scopeTaskIds ? '' : \$this->getTimeParam(\$param['time_type']);") !== false, 'export skips the legacy getTimeParam when the unified scope is active');
checkCond(strpos($logic, "task.status = 2 OR task.stop_time >=") !== false, 'legacy getTimeParam keeps its original semantics for non-scope callers');

# 数字 time_type 1-5/7 与字符串语义一致（同口径映射）
foreach ([1 => 'today', 2 => 'tomorrow', 3 => 'week', 4 => 'month', 5 => 'nodeadline', 7 => 'updated_today'] as $num => $name) {
    $fromNum = myTaskTimeConditions($num);
    $fromName = myTaskTimeConditions($name);
    checkCond($fromNum === $fromName, "numeric time_type {$num} maps to the same conditions as '{$name}'");
}

echo "work_task_export_scope_test.php: all behavior checks passed\n";
