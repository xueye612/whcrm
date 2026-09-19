<?php
/**
 * 项目成员增删差集行为测试（真执行 WorkMemberDiff::resolve，非源码断言）
 * 运行：php crm_php-master/tests/work_member_behavior_test.php
 */

require_once __DIR__ . '/../application/work/logic/WorkMemberDiff.php';

use app\work\logic\WorkMemberDiff;

function assertSameArray($actual, $expected, $message)
{
    $a = array_values($actual);
    $e = array_values($expected);
    if ($a !== $e) {
        fwrite(STDERR, "FAIL: {$message}\n  expected: " . json_encode($e) . "\n  actual:   " . json_encode($a) . "\n");
        exit(1);
    }
}

function assertEq($actual, $expected, $message)
{
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: {$message}\n  expected: " . var_export($expected, true) . "\n  actual:   " . var_export($actual, true) . "\n");
        exit(1);
    }
}

# ---------- 场景 1：成员已存在（幂等） ----------
$d = WorkMemberDiff::resolve([2, 3, 9], [2, 3, 9], 9);
assertSameArray($d['target'], [2, 3, 9], '场景1 target 保持成员');
assertSameArray($d['add'], [], '场景1 已存在成员不再新增');
assertSameArray($d['del'], [], '场景1 无需删除');

# 前端提交的成员列表未包含创建人（9）：补回后不产生任何写操作
$d = WorkMemberDiff::resolve([2, 3, 9], [2, 3], 9);
assertSameArray($d['target'], [2, 3, 9], '场景1b target 补回创建人');
assertSameArray($d['add'], [], '场景1b 创建人已在事实表，不重复插入');
assertSameArray($d['del'], [], '场景1b 无需删除');

# 创建人从未写入事实表（历史缺陷）：补回并插入
$d = WorkMemberDiff::resolve([2, 3], [2, 3], 9);
assertSameArray($d['add'], [9], '场景1c 创建人缺失于事实表时被补插入');

# ---------- 场景 2：历史数据漂移（事实表为准，不看冗余字段） ----------
# 事实表有 user 9（即使冗余 work.owner_user_id 漂移未包含），目标成员不含 9 → 应删除
$d = WorkMemberDiff::resolve([2, 3, 9], [2, 3], 9);
assertSameArray($d['del'], [], '场景2 创建人 9 即使不在目标成员中也绝不删除');
assertSameArray($d['target'], [2, 3, 9], '场景2 target 强制保留创建人');
assertSameArray($d['add'], [], '场景2 无新增');

# 事实表有 user 4、创建人 5 不在事实表（历史缺陷），目标 [2,3,4]
$d = WorkMemberDiff::resolve([4], [2, 3, 4], 5);
assertSameArray($d['add'], [2, 3, 5], '场景2b 新增=目标-事实表，含被补回的创建人');
assertSameArray($d['del'], [], '场景2b 事实表成员 4 在目标中则保留');
assertSameArray($d['target'], [2, 3, 4, 5], '场景2b target 并集');

# 事实表有 [4,8]，目标 [2,4]（8 被移出、4 保留）
$d = WorkMemberDiff::resolve([4, 8], [2, 4], 5);
assertSameArray($d['add'], [2, 5], '场景2c 新增 2 与创建人 5');
assertSameArray($d['del'], [8], '场景2c 删除已移出的 8');
assertSameArray($d['target'], [2, 4, 5], '场景2c target');

# ---------- 场景 3：部分操作失败（差集输出决定事务内动作） ----------
# 事务内 insert add 集 / delete del 集，任一失败整体回滚（源码断言见 work_member_mytask_test.php）。
# 这里验证失败场景的差集输入本身是确定的：
$d = WorkMemberDiff::resolve([1, 2, 3], [1, 2, 3], 1);
assertSameArray($d['add'], [], '场景3 纯幂等输入 add 为空');
assertSameArray($d['del'], [], '场景3 纯幂等输入 del 为空');
$d = WorkMemberDiff::resolve([1, 2], [3], 1);
assertSameArray($d['add'], [3], '场景3 替换语义：仅新增缺失成员');
assertSameArray($d['del'], [2], '场景3 替换语义：删除被移出的普通成员，创建人除外');

# ---------- 归一化 ----------
assertSameArray(WorkMemberDiff::normalize('2,3,5'), [2, 3, 5], 'normalize 解析逗号串');
assertSameArray(WorkMemberDiff::normalize(',2,2,,3,'), [2, 3], 'normalize 去空去重');
assertSameArray(WorkMemberDiff::normalize(['2', 3, 0, '3']), [2, 3], 'normalize 数组转 int 去零去重');
assertSameArray(WorkMemberDiff::normalize(''), [], 'normalize 空串');
assertSameArray(WorkMemberDiff::normalize(null), [], 'normalize null');

# 字符串形式的目标成员（updateDataById 公有改私有路径传 stringToArray 数组，但接口可能传字符串）
$d = WorkMemberDiff::resolve([2, 3], '2,3,4', 5);
assertSameArray($d['add'], [4, 5], '字符串目标成员正确解析');

echo "work_member_behavior_test.php: all behavior checks passed\n";
