<?php
// +----------------------------------------------------------------------
// | 收支编辑权限只读诊断脚本（不修改任何数据）
// | 用法：php scripts/finance_record_diagnose.php [--record-id=800] [--username=18668960636]
// | 说明：复刻 /index.php/finance/record/update 的校验链，输出实际拒绝位置：
// |   1) 接口操作权限（finance-record-update 规则 / 管理员角色）
// |   2) 编辑授权（对象负责人，或团队成员 auth=2 读写；有 finance_auth 列时还需 finance_auth=1）
// |   3) 可见口径（列表/读/删除沿用）对照
// | 注意：记录 ID 默认 800，需在生产现场核验（本仓库无生产库访问）。
// |      结论按主关联路径（合同>商机>客户）输出，不预设根因。
// +----------------------------------------------------------------------

$options = getopt('', ['record-id::', 'username::']);
$recordId = (int)($options['record-id'] ?? 800);
$username = (string)($options['username'] ?? '18668960636');

$config = require __DIR__ . '/../config/database.php';
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8', $config['hostname'], $config['hostport'], $config['database']);
try {
    $pdo = new PDO($dsn, $config['username'], $config['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Exception $e) {
    fwrite(STDERR, "数据库连接失败: " . $e->getMessage() . "\n");
    exit(1);
}
$prefix = $config['prefix'];

function out($title, $lines)
{
    echo "\n== {$title} ==\n";
    foreach ($lines as $line) {
        echo $line . "\n";
    }
}

// 1. 用户与角色（管理员判定与 adminGroupTypes 一致：uid=1 或所属角色 types=1）
$user = $pdo->query("SELECT id, username, realname, status, type FROM {$prefix}admin_user WHERE username = " . $pdo->quote($username))->fetch(PDO::FETCH_ASSOC);
if (!$user) {
    echo "用户 {$username} 不存在\n";
    exit(1);
}
$userId = (int)$user['id'];
$groups = $pdo->query("SELECT g.id, g.title, g.types, g.rules FROM {$prefix}admin_access a JOIN {$prefix}admin_group g ON a.group_id = g.id WHERE a.user_id = {$userId}")->fetchAll(PDO::FETCH_ASSOC);
$isAdmin = ($userId === 1);
foreach ($groups as $g) {
    if ((int)$g['types'] === 1) {
        $isAdmin = true;
    }
}
out('用户', [
    "id={$user['id']} username={$user['username']} realname={$user['realname']} status={$user['status']} type={$user['type']}",
    '角色: ' . ($groups ? implode(' | ', array_map(function ($g) { return "#{$g['id']}{$g['title']}(types={$g['types']})"; }, $groups)) : '无'),
    '管理员判定: ' . ($isAdmin ? '是（跳过操作权限与数据范围校验）' : '否')
]);

// 2. 接口操作权限：finance-record-update 规则（角色 rules 为逗号分隔规则ID，与 HonrayAuth 数据一致）
$rule = $pdo->query("SELECT id, name, title, status FROM {$prefix}admin_rule WHERE name = 'finance-record-update'")->fetch(PDO::FETCH_ASSOC);
$hasRule = false;
$grantedGroups = [];
if ($rule) {
    $ruleId = (int)$rule['id'];
    foreach ($groups as $g) {
        $ids = array_filter(array_map('intval', explode(',', (string)($g['rules'] ?? ''))));
        if (in_array($ruleId, $ids, true)) {
            $hasRule = true;
            $grantedGroups[] = $g['title'];
        }
    }
}
out('接口操作权限 finance/record/update', [
    $rule ? "规则存在: #{$rule['id']} {$rule['name']}（{$rule['title']}）status={$rule['status']}" : '规则不存在（AuthAdapter 将拒绝非管理员）',
    $isAdmin ? '管理员角色：通过' : ($hasRule ? '角色含该规则：通过（' . implode(',', $grantedGroups) . '）' : '拒绝位置①：角色未授予 finance-record-update 规则（返回 code=102 无权操作；修复=角色管理勾选收支-编辑，勿批量补数据）')
]);

// 3. 记录关联与团队权限
$record = $pdo->query("SELECT record_id, rel_type, customer_id, contract_id, business_id, create_user_id, handler_user_id FROM {$prefix}finance_record WHERE record_id = {$recordId}")->fetch(PDO::FETCH_ASSOC);
if (!$record) {
    echo "\n记录 {$recordId} 不存在\n";
    exit(0);
}
out("记录 #{$recordId}", [
    "rel_type={$record['rel_type']} customer_id={$record['customer_id']} contract_id={$record['contract_id']} business_id={$record['business_id']}",
    "create_user_id={$record['create_user_id']} handler_user_id={$record['handler_user_id']}"
]);

// finance_auth 列存在性（决定团队路径是否额外要求 finance_auth=1）
$financeAuthColumn = false;
try {
    $pdo->query("SELECT finance_auth FROM {$prefix}crm_team LIMIT 1");
    $financeAuthColumn = true;
} catch (Exception $e) {
}
$teamFields = $financeAuthColumn ? 'team_id, auth, finance_auth' : 'team_id, auth';
out('crm_team 权限列', [
    $financeAuthColumn ? 'finance_auth 列存在（财务数据权限：团队路径要求 finance_auth=1）' : 'finance_auth 列不存在（团队成员即可见）',
    'auth 列：1=只读，2=读写（编辑要求 auth=2）'
]);

/**
 * 单路径判定：返回 [可见?, 可编辑?, 明细]
 * 可见=对象负责人或团队成员（finance_auth 列存在时需 finance_auth=1）；
 * 可编辑=对象负责人或团队成员 auth=2（finance_auth 列存在时需 finance_auth=1）。
 */
function judgePath($pdo, $prefix, $userId, $id, $teamType, $typeLabel, $financeAuthColumn, $teamFields)
{
    if ($id <= 0) {
        return null;
    }
    $table = ['contract' => 'crm_contract', 'business' => 'crm_business', 'customer' => 'crm_customer'][$typeLabel];
    $key = ['contract' => 'contract_id', 'business' => 'business_id', 'customer' => 'customer_id'][$typeLabel];
    $owner = (int)$pdo->query("SELECT owner_user_id FROM {$prefix}{$table} WHERE {$key} = {$id}")->fetchColumn();
    $isOwner = ($owner === $userId);
    $teams = $pdo->query("SELECT {$teamFields} FROM {$prefix}crm_team WHERE team_user_id = {$userId} AND types = {$teamType} AND target_id = {$id}")->fetchAll(PDO::FETCH_ASSOC);
    $visible = $isOwner;
    $editable = $isOwner;
    $detail = "owner_user_id={$owner}" . ($isOwner ? '（本人负责：可见+可编辑）' : '');
    if ($teams) {
        foreach ($teams as $t) {
            $authOk = ((int)$t['auth'] === 2);
            $faOk = !$financeAuthColumn || ((int)$t['finance_auth'] === 1);
            if ($faOk) {
                $visible = true;
            }
            if ($authOk && $faOk) {
                $editable = true;
            }
            $detail .= " 团队#{$t['team_id']}(auth={$t['auth']}" . ($financeAuthColumn ? ",finance_auth={$t['finance_auth']}" : '') . ')';
        }
    } else {
        $detail .= ' 不在团队';
    }
    return [$visible, $editable, "{$typeLabel}#{$id}: {$detail} => 可见=" . var_export($visible, true) . ' 可编辑=' . var_export($editable, true)];
}

if ($isAdmin) {
    out('数据范围判定', ['管理员：通过（不适用数据范围校验）']);
} else {
    $contractId = (int)$record['contract_id'];
    $businessId = (int)$record['business_id'];
    $customerId = (int)$record['customer_id'];
    $lines = [];
    $primary = $contractId > 0 ? 'contract' : ($businessId > 0 ? 'business' : ($customerId > 0 ? 'customer' : 'none'));
    $primaryId = $contractId > 0 ? $contractId : ($businessId > 0 ? $businessId : $customerId);
    $teamTypeMap = ['contract' => 4, 'business' => 3, 'customer' => 1];
    // 主关联路径（编辑授权按此判定，无跨路径继承）
    $p = judgePath($pdo, $prefix, $userId, $primaryId, $teamTypeMap[$primary], $primary, $financeAuthColumn, $teamFields);
    $lines[] = '主关联路径（编辑判定）: ' . ($p ? $p[2] : '无关联（公司类型，非管理员不可见/不可编辑）');
    $editable = $p ? $p[1] : false;
    // 对照：其余路径可见性（仅影响列表展示/读取，不授予编辑）
    foreach (['contract' => [$contractId, 4], 'business' => [$businessId, 3], 'customer' => [$customerId, 1]] as $type => $pair) {
        if ($type === $primary) {
            continue;
        }
        $r = judgePath($pdo, $prefix, $userId, $pair[0], $pair[1], $type, $financeAuthColumn, $teamFields);
        if ($r) {
            $lines[] = "对照路径（不授予编辑）: {$r[2]}";
        }
    }
    $lines[] = '编辑授权结论: ' . ($editable ? '通过（主路径负责人或 auth=2' . ($financeAuthColumn ? '+finance_auth=1' : '') . ' 团队成员）' : '拒绝位置②：主关联路径未达到编辑授权（只读成员/未获财务权限/非团队成员均不可编辑）');
    out('数据范围判定', $lines);
}

echo "\n结论提示：\n";
echo "- 拒绝位置①（code=102 无权操作）→ 生产授权数据问题：到 角色管理 为该用户角色勾选 收支-编辑（finance-record-update），不要批量补数据。\n";
echo "- 拒绝位置②（编辑返回 无权限）→ 编辑授权不足：需对象负责人身份，或团队成员 auth=2 且（如有列）finance_auth=1；只读(auth=1)不可编辑，客户路径不绕过合同路径。\n";
echo "本脚本只读，未修改任何数据。记录 {$recordId} 的结论需在生产库现场核验。\n";
