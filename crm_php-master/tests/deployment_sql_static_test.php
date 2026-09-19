<?php
/**
 * r4 发布层迁移脚本静态回归测试。
 *
 * 结构（20260919 发布层简化后）：
 *   deployment/sql/r4_{precheck,forward,verify}.sql —— 3 个生产入口（直接整文件执行，禁用 SOURCE 引用）；
 *   deployment/sql/detail/*.sql —— 18 个明细脚本（审计与排障依据，生产不执行）。
 *
 * 断言：
 *   1. 三个入口存在、不含 SOURCE/\. 引用、可在 MySQL 5.7 客户端直接执行；
 *   2. r4_forward 覆盖全部 6 组迁移且语句与明细一致（组标识存在），不使用 AFTER 子句；
 *   3. r4_precheck / r4_verify 只读，r4_verify 含统一 OK/BLOCKED 判定；
 *   4. 明细 18 个脚本齐备；明细 forward 一律禁止 AFTER 子句（20260812 曾用 AFTER finish_time，r4 已移除）；
 *   5. 20260812 明细三件套齐备，forward 含幂等守卫与正确列定义，precheck 不依赖 finish_time。
 */

$sqlBase = dirname(dirname(__DIR__)) . '/deployment/sql';

$failed = 0;
function sqlCheck($condition, $message)
{
    global $failed;
    if ($condition) {
        echo "[PASS] {$message}\n";
    } else {
        $failed++;
        echo "[FAIL] {$message}\n";
    }
}

/** 去掉 -- 注释行后的有效 SQL 内容（AFTER 仅允许出现在注释里解释设计） */
function effectiveSql($file)
{
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    $effective = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) continue;
        $effective[] = $line;
    }
    return implode("\n", $effective);
}

/** 只读判定：有效 SQL 中不得出现写操作语句 */
function isReadOnly($file)
{
    $effective = effectiveSql($file);
    return stripos($effective, 'INSERT ') === false
        && stripos($effective, 'UPDATE ') === false
        && stripos($effective, 'DELETE ') === false
        && stripos($effective, 'ALTER ') === false
        && stripos($effective, 'CREATE ') === false
        && stripos($effective, 'DROP ') === false;
}

/** 禁止 SOURCE / \. 引用（入口必须自包含可直接执行） */
function hasNoSourceRef($file)
{
    $content = file_get_contents($file);
    return stripos($content, 'SOURCE ') === false
        && stripos($content, '\. ') === false;
}

# ---------- 三个生产入口 ----------
$entries = ['r4_precheck.sql', 'r4_forward.sql', 'r4_verify.sql'];
foreach ($entries as $e) {
    sqlCheck(file_exists("$sqlBase/$e"), "入口存在：{$e}");
    if (!file_exists("$sqlBase/$e")) continue;
    sqlCheck(hasNoSourceRef("$sqlBase/$e"), "入口不含 SOURCE 引用（可直接执行）：{$e}");
}

sqlCheck(isReadOnly("$sqlBase/r4_precheck.sql"), 'r4_precheck 只读（无写操作）');
sqlCheck(isReadOnly("$sqlBase/r4_verify.sql"), 'r4_verify 只读（无写操作）');
sqlCheck(strpos(file_get_contents("$sqlBase/r4_verify.sql"), 'r4_verify_result') !== false
    && strpos(file_get_contents("$sqlBase/r4_verify.sql"), "'BLOCKED: '") !== false,
    'r4_verify 含统一 OK/BLOCKED 判定输出');
sqlCheck(strpos(file_get_contents("$sqlBase/r4_precheck.sql"), 'precheck_result') !== false
    && strpos(file_get_contents("$sqlBase/r4_precheck.sql"), "'BLOCKED: '") !== false,
    'r4_precheck 含统一 OK/BLOCKED 判定输出');

# ---------- r4_forward 覆盖 6 组迁移且无 AFTER ----------
$forward = "$sqlBase/r4_forward.sql";
$forwardSql = file_get_contents($forward);
$forwardEff = effectiveSql($forward);
sqlCheck(stripos($forwardEff, ' AFTER ') === false && stripos($forwardEff, ' AFTER`') === false && stripos($forwardEff, ' AFTER `') === false,
    'r4_forward 不使用 AFTER 子句（全部字段追加表尾）');
$groupMarkers = [
    '组 1/6：项目成员唯一约束'        => 'uk_work_user_work_user',
    '组 2/6：奖惩“编辑候选/发放确认”权限规则' => "'编辑候选','update'",
    '组 3/6：奖惩发放确认字段'          => 'ADD COLUMN `issue_status`',
    '组 4/6：台账“扩展到演示版本”字段'   => 'ADD COLUMN `demo_extension_required`',
    '组 5/6：合作阶段枚举新增“已联系”'   => '已核实\\n已联系\\n有效联系',
    '组 6/6：奖惩候选 occurred_time 回填' => "SET `occurred_time` = `create_time`",
];
foreach ($groupMarkers as $banner => $marker) {
    sqlCheck(strpos($forwardSql, $banner) !== false && strpos($forwardSql, $marker) !== false,
        "r4_forward 覆盖：{$banner}");
}
# 顺序：唯一索引组在发放字段组之前（结构约束先行）
sqlCheck(strpos($forwardSql, '组 1/6') < strpos($forwardSql, '组 3/6')
    && strpos($forwardSql, '组 6/6') > strpos($forwardSql, '组 5/6'),
    'r4_forward 顺序：结构约束先行、数据回填最后');
# 幂等守卫：forward 含列/索引存在性判断
sqlCheck(strpos($forwardEff, 'information_schema') !== false, 'r4_forward 含 information_schema 幂等守卫');

# ---------- 明细 18 个脚本 ----------
$details = [
    '20260812_ledger_demo_extension_forward.sql',
    '20260812_ledger_demo_extension_precheck.sql',
    '20260812_ledger_demo_extension_verify.sql',
    '20260902_reward_occurred_time_backfill_forward.sql',
    '20260902_reward_occurred_time_backfill_precheck.sql',
    '20260902_reward_occurred_time_backfill_verify.sql',
    '20260915_work_user_unique_member_forward.sql',
    '20260915_work_user_unique_member_precheck.sql',
    '20260915_work_user_unique_member_verify.sql',
    '20260919_cooperation_stage_contacted_forward.sql',
    '20260919_cooperation_stage_contacted_precheck.sql',
    '20260919_cooperation_stage_contacted_verify.sql',
    '20260919_reward_issue_confirm_forward.sql',
    '20260919_reward_issue_confirm_precheck.sql',
    '20260919_reward_issue_confirm_verify.sql',
    '20260919_reward_update_rule_forward.sql',
    '20260919_reward_update_rule_precheck.sql',
    '20260919_reward_update_rule_verify.sql',
];
$detailForwards = [];
foreach ($details as $d) {
    sqlCheck(file_exists("$sqlBase/detail/$d"), "明细存在：detail/{$d}");
    if (strpos($d, 'forward') !== false) $detailForwards[] = $d;
}
foreach ($detailForwards as $d) {
    $path = "$sqlBase/detail/$d";
    if (!file_exists($path)) { sqlCheck(false, "明细 forward AFTER 检查：{$d}"); continue; }
    $effective = effectiveSql($path);
    sqlCheck(stripos($effective, ' AFTER ') === false && stripos($effective, ' AFTER`') === false && stripos($effective, ' AFTER `') === false,
        "明细 forward 不使用 AFTER 子句：{$d}");
}

# 明细 precheck 只读
$detailPrechecks = array_filter($details, function ($d) { return strpos($d, 'precheck') !== false; });
foreach ($detailPrechecks as $d) {
    $path = "$sqlBase/detail/$d";
    if (!file_exists($path)) { sqlCheck(false, "明细 precheck 只读：{$d}"); continue; }
    sqlCheck(isReadOnly($path), "明细 precheck 只读：{$d}");
}

# ---------- 20260812 回归：无 AFTER、幂等守卫、无 finish_time 依赖 ----------
$f812 = "$sqlBase/detail/20260812_ledger_demo_extension_forward.sql";
sqlCheck(strpos(file_get_contents($f812), 'ADD COLUMN `demo_extension_required` TINYINT(1) NULL DEFAULT NULL') !== false,
    '20260812 明细 forward 列定义：demo_extension_required TINYINT(1) NULL DEFAULT NULL');
sqlCheck(strpos(file_get_contents($f812), 'AFTER `finish_time`') === false,
    '20260812 明细 forward 无 AFTER finish_time（r4 发布层修正回归）');
sqlCheck(strpos(effectiveSql($f812), 'information_schema.COLUMNS') !== false,
    '20260812 明细 forward 含 information_schema 幂等守卫');
sqlCheck(strpos(effectiveSql("$sqlBase/detail/20260812_ledger_demo_extension_precheck.sql"), 'finish_time') === false,
    '20260812 明细 precheck 不依赖 finish_time 列');
sqlCheck(strpos(file_get_contents("$sqlBase/detail/20260812_ledger_demo_extension_verify.sql"), 'BLOCKED_COLUMN_MISSING') !== false,
    '20260812 明细 verify 含失败判定');

echo $failed === 0 ? "deployment_sql_static_test.php: all checks passed\n" : "{$failed} FAILED\n";
exit($failed === 0 ? 0 : 1);
