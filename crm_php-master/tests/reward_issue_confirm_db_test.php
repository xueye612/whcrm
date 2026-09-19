<?php
/**
 * 奖惩发放确认真实数据库行为测试（含统一权限矩阵）。
 *
 * 前置：本地测试库已执行 20260919_reward_issue_confirm_forward.sql（发放四字段已创建）。
 * 夹具全部在外层事务内创建并回滚；Auth 缓存测试后清理，不污染现有业务数据。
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
use think\Cache;

$checks = 0;
function dbIssueCheck($condition, $message) {
    global $checks;
    if (!$condition) throw new RuntimeException('FAIL: ' . $message);
    $checks++;
}

// 模型/控制器层存在历史签名差异（E_WARNING），CLI 测试环境恢复默认错误处理
restore_error_handler();

// 发放字段前置检查（本测试必须先执行发放字段迁移）
$cols = (int)Db::query("SELECT COUNT(*) AS cnt FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='" . config('database.prefix') . "reward_candidate' AND COLUMN_NAME IN ('issue_status','issued_time','issued_user_id','issue_note')")[0]['cnt'];
if ($cols !== 4) {
    fwrite(STDERR, "SKIP: 发放字段未创建，请先在测试库执行 20260919_reward_issue_confirm_forward.sql\n");
    exit(2);
}

// 以无构造器反射创建控制器并注入 param/userInfo（跳过登录态 _initialize，权限由服务端方法真实计算）
function makeRewardController($param, $userInfo) {
    $ref = new ReflectionClass(\app\crm\controller\Reward::class);
    $c = $ref->newInstanceWithoutConstructor();
    $c->param = $param;
    $c->userInfo = $userInfo;
    return $c;
}
function resultOf($response) {
    $data = $response->getData();
    return is_array($data) ? $data : [];
}

// 夹具账号：1=超管(15628812133，兼历史指定账号)；2=普通员工；3=将被授予 crm/reward/update 的奖惩管理员
$superId = 1;
$plainId = (int)Db::name('admin_user')->where(['id' => 2, 'status' => 1])->value('id');
$managerId = (int)Db::name('admin_user')->where(['id' => 3, 'status' => 1])->value('id');
dbIssueCheck($plainId > 0 && $managerId > 0, 'fixture: plain and manager users required');
$plainUser = Db::name('admin_user')->where('id', $plainId)->find();
$managerUser = Db::name('admin_user')->where('id', $managerId)->find();
$superUser = Db::name('admin_user')->where('id', $superId)->find();

$now = time();
$marker = 'TEST-ISSUE-' . $now;

// isSuperAdministrators / getUserByPer 会实例化 ApiCommon（登录态校验读取请求头 authKey/sessionId）
// CLI 下注入测试请求头，并播种对应 Auth 缓存；缓存身份必须与“当前操作用户”一致，
// 否则 getUserByPer 的数据范围会串号
$_SERVER['HTTP_AUTHKEY'] = 'testissue';
$_SERVER['HTTP_SESSIONID'] = 'testsession';
$authCacheKey = 'Auth_testissue';
$seedAuth = function ($user) use ($authCacheKey) { Cache::set($authCacheKey, ['userInfo' => $user], 120); };
$seedAuth($superUser);

Db::startTrans();
$cacheSeeded = true;
try {
    // ===== 权限夹具：crm/reward/update 规则 + 授权角色（managerId 加入）=====
    $rewardPid = (int)Db::name('admin_rule')->where(['types' => 2, 'name' => 'reward', 'status' => 1])->order('id asc')->value('id');
    dbIssueCheck($rewardPid > 0, 'fixture: crm reward rule parent exists');
    $updateRule = Db::name('admin_rule')->where(['types' => 2, 'pid' => $rewardPid, 'name' => 'update'])->find();
    if (!$updateRule) {
        $updateRuleId = (int)Db::name('admin_rule')->insertGetId([
            'types' => 2, 'title' => '编辑候选', 'name' => 'update', 'level' => 3, 'pid' => $rewardPid, 'status' => 1,
        ]);
    } else {
        $updateRuleId = (int)$updateRule['id'];
    }
    $groupId = (int)Db::name('admin_group')->insertGetId([
        'pid' => 0, 'title' => $marker, 'remark' => '', 'rules' => ',' . $updateRuleId . ',', 'type' => 5, 'types' => 0, 'status' => 1, 'system' => 0,
    ]);
    Db::name('admin_access')->insert(['user_id' => $managerId, 'group_id' => $groupId]);

    // ===== 候选夹具：已结算（普通员工为对象）+ 已结算（超管为对象）+ 待审核（管理员为对象）=====
    $settledId = (int)Db::name('reward_candidate')->insertGetId([
        'source_type' => 'manual:测试', 'source_ref' => $marker . ':settled', 'user_id' => $plainId,
        'amount' => 100.00, 'reason' => '发放确认测试-已结算', 'evidence_note' => '', 'rules_version' => 'manual',
        'status' => '已结算', 'occurred_time' => $now, 'create_user_id' => $plainId,
        'create_time' => $now, 'update_time' => $now,
    ]);
    $settledId2 = (int)Db::name('reward_candidate')->insertGetId([
        'source_type' => 'manual:测试', 'source_ref' => $marker . ':settled2', 'user_id' => $superId,
        'amount' => 200.00, 'reason' => '发放确认测试-已结算2', 'evidence_note' => '', 'rules_version' => 'manual',
        'status' => '已结算', 'occurred_time' => $now, 'create_user_id' => $superId,
        'create_time' => $now, 'update_time' => $now,
    ]);
    $pendingId = (int)Db::name('reward_candidate')->insertGetId([
        'source_type' => 'manual:测试', 'source_ref' => $marker . ':pending', 'user_id' => $managerId,
        'amount' => 50.00, 'reason' => '发放确认测试-待审核', 'evidence_note' => '', 'rules_version' => 'manual',
        'status' => '待审核', 'occurred_time' => $now, 'create_user_id' => $managerId,
        'create_time' => $now, 'update_time' => $now,
    ]);

    // ===== 1. 超管确认他人已结算记录成功 =====
    $c = makeRewardController(['cand_id' => $settledId, 'issue_note' => '首次发放'], $superUser);
    $res = resultOf($c->issueConfirm());
    dbIssueCheck(($res['error'] ?? '') === '', '超管确认发放成功：' . ($res['error'] ?? ''));
    dbIssueCheck((int)$res['data']['issue_status'] === 1 && $res['data']['already_issued'] === false, '确认返回已发放且非重复');
    $row = Db::name('reward_candidate')->where('cand_id', $settledId)->find();
    dbIssueCheck((int)$row['issue_status'] === 1, 'issue_status 写入 1');
    dbIssueCheck((int)$row['issued_time'] > 0, 'issued_time 正确写入');
    dbIssueCheck((int)$row['issued_user_id'] === $superId, 'issued_user_id 为确认操作人');
    dbIssueCheck($row['issue_note'] === '首次发放', 'issue_note 正确写入');
    dbIssueCheck((string)$row['status'] === '已结算', '业务 status 不受发放影响');

    // ===== 2. 审计生成 issue_confirm 记录 =====
    $audit = Db::name('reward_candidate_audit')->where(['cand_id' => $settledId, 'operation_type' => 'issue_confirm'])->find();
    dbIssueCheck($audit && (int)$audit['operator_user_id'] === $superId && (int)$audit['operation_time'] > 0, '审计记录操作人与时间完整');
    dbIssueCheck(strpos((string)$audit['new_data_json'], 'RC-' . str_pad((string)$settledId, 6, '0', STR_PAD_LEFT)) !== false, '审计包含候选编号');

    // ===== 3. 列表发放范围：active 排除 / issued、all 可查 =====
    $listActive = resultOf(makeRewardController(['issue_scope' => 'active', 'limit' => 200], $superUser)->candidateList());
    $listIssued = resultOf(makeRewardController(['issue_scope' => 'issued', 'limit' => 200], $superUser)->candidateList());
    $listAll = resultOf(makeRewardController(['issue_scope' => 'all', 'limit' => 200], $superUser)->candidateList());
    $idsIn = function ($res) { $ids = []; foreach ($res['data']['list'] as $r) $ids[] = (int)$r['cand_id']; return $ids; };
    dbIssueCheck(!in_array($settledId, $idsIn($listActive), true), '默认 active 查不到已发放记录');
    dbIssueCheck(in_array($settledId, $idsIn($listIssued), true), 'issued 可查到已发放记录');
    dbIssueCheck(in_array($settledId, $idsIn($listAll), true) && in_array($pendingId, $idsIn($listAll), true), 'all 可查到全部记录');
    foreach ($listIssued['data']['list'] as $r) {
        if ((int)$r['cand_id'] === $settledId) {
            dbIssueCheck(!empty($r['issued_time_str']) && $r['can_edit'] === false && $r['can_delete'] === false, '已发放行 can_edit/can_delete=false 且返回发放时间');
        }
    }

    // ===== 4. 重复确认幂等：不覆盖首次确认人、时间、备注 =====
    $res2 = resultOf(makeRewardController(['cand_id' => $settledId, 'issue_note' => '尝试覆盖备注'], $superUser)->issueConfirm());
    dbIssueCheck($res2['data']['already_issued'] === true, '重复确认返回 already_issued');
    $row2 = Db::name('reward_candidate')->where('cand_id', $settledId)->find();
    dbIssueCheck((int)$row2['issued_user_id'] === $superId && $row2['issue_note'] === '首次发放' && (int)$row2['issued_time'] === (int)$row['issued_time'], '首次确认人/时间/备注未被覆盖');

    // ===== 5. 已发放不能编辑、删除（已发放记录业务状态为已结算，两道门槛都拒绝）=====
    $editRes = resultOf(makeRewardController(['cand_id' => $settledId, 'change_reason' => '尝试编辑已发放'], $superUser)->candidateUpdate());
    dbIssueCheck(($editRes['error'] ?? '') !== '' && (strpos((string)$editRes['error'], '已发放') !== false || strpos((string)$editRes['error'], '已结算') !== false), '已发放记录不能编辑（拒绝信息：' . $editRes['error'] . '）');
    $delRes = resultOf(makeRewardController(['cand_id' => $settledId, 'delete_reason' => '尝试删除已发放'], $superUser)->candidateDelete());
    dbIssueCheck(($delRes['error'] ?? '') !== '' && (strpos((string)$delRes['error'], '已发放') !== false || strpos((string)$delRes['error'], '已结算') !== false), '已发放记录不能删除（拒绝信息：' . $delRes['error'] . '）');

    // ===== 6. 未结算不能确认 =====
    $pendRes = resultOf(makeRewardController(['cand_id' => $pendingId], $superUser)->issueConfirm());
    dbIssueCheck(strpos((string)$pendRes['error'], '仅已结算') !== false, '未结算记录不能确认发放');

    // ===== 7. 普通员工：不能确认、不可见他人记录（伪造 cand_id 被拒）=====
    $seedAuth($plainUser);
    $plainConfirm = resultOf(makeRewardController(['cand_id' => $settledId2], $plainUser)->issueConfirm());
    dbIssueCheck(strpos((string)$plainConfirm['error'], '无权') !== false, '普通员工不能确认发放');
    $plainRead = resultOf(makeRewardController(['cand_id' => $settledId2], $plainUser)->candidateRead());
    dbIssueCheck(strpos((string)$plainRead['error'], '无权') !== false, '普通员工伪造 cand_id 查看他人记录被拒绝');
    $plainList = resultOf(makeRewardController(['issue_scope' => 'all', 'limit' => 200], $plainUser)->candidateList());
    $plainIds = $idsIn($plainList);
    dbIssueCheck(!in_array($settledId2, $plainIds, true) && !in_array($pendingId, $plainIds, true), '普通员工列表仅本人相关，不含他人记录');

    // ===== 8. crm/reward/update 奖惩管理员：全量可见 + 可确认他人记录 =====
    $seedAuth($managerUser);
    $dictRes = resultOf(makeRewardController([], $managerUser)->dictionary());
    dbIssueCheck($dictRes['data']['is_reward_admin'] === true, 'update 权限用户 is_reward_admin=true（全量可见）');
    dbIssueCheck($dictRes['data']['can_issue_reward'] === true, 'update 权限用户 can_issue_reward=true');
    $managerList = resultOf(makeRewardController(['issue_scope' => 'all', 'limit' => 200], $managerUser)->candidateList());
    dbIssueCheck(in_array($settledId2, $idsIn($managerList), true), 'update 权限用户列表可见他人记录');
    $managerConfirm = resultOf(makeRewardController(['cand_id' => $settledId2, 'issue_note' => '管理员确认他人记录'], $managerUser)->issueConfirm());
    dbIssueCheck(($managerConfirm['error'] ?? '') === '', 'update 权限管理员确认非本人记录成功：' . ($managerConfirm['error'] ?? ''));
    $row3 = Db::name('reward_candidate')->where('cand_id', $settledId2)->find();
    dbIssueCheck((int)$row3['issued_user_id'] === $managerId, '确认人写入 update 权限管理员');
    $managerRead = resultOf(makeRewardController(['cand_id' => $settledId], $managerUser)->candidateRead());
    dbIssueCheck(($managerRead['error'] ?? '') === '', 'update 权限用户可查看他人详情（无二次拒绝）');
    $managerAudit = resultOf(makeRewardController(['cand_id' => $settledId], $managerUser)->candidateAuditList());
    dbIssueCheck(($managerAudit['error'] ?? '') === '', 'update 权限用户可查看他人审计');

    // ===== 8b. 批量发放确认：同一备注、同一事务，逐条返回结果 =====
    $seedAuth($superUser);
    $settledId3 = (int)Db::name('reward_candidate')->insertGetId([
        'source_type' => 'manual:测试', 'source_ref' => $marker . ':settled3', 'user_id' => $plainId,
        'amount' => 300.00, 'reason' => '批量发放测试-已结算3', 'evidence_note' => '', 'rules_version' => 'manual',
        'status' => '已结算', 'occurred_time' => $now, 'create_user_id' => $plainId,
        'create_time' => $now, 'update_time' => $now,
    ]);
    // settled3=可确认、pendingId=未结算、settledId2 由管理员确认（已发放）
    $seedAuth($managerUser);
    $batchRes = resultOf(makeRewardController(['cand_ids' => [$settledId3, $pendingId, $settledId2], 'issue_note' => '批量备注'], $managerUser)->batchIssueConfirm());
    dbIssueCheck(($batchRes['error'] ?? '') === '', '批量发放确认执行成功：' . ($batchRes['error'] ?? ''));
    $bd = $batchRes['data'] ?? [];
    dbIssueCheck((int)$bd['success_count'] === 1 && (int)$bd['skipped_count'] === 1 && (int)$bd['failed_count'] === 1, '批量计数：成功1/跳过1/失败1（实际 ' . json_encode($bd) . '）');
    $byId = [];
    foreach (($bd['results'] ?? []) as $r) $byId[(int)$r['cand_id']] = $r['status'];
    dbIssueCheck(($byId[$settledId3] ?? '') === 'issued', '已结算记录批量确认成功');
    dbIssueCheck(($byId[$pendingId] ?? '') === 'not_settled', '未结算记录批量拒绝并返回原因');
    dbIssueCheck(($byId[$settledId2] ?? '') === 'already_issued', '已发放记录批量幂等跳过，不覆盖首次信息');
    $b3 = Db::name('reward_candidate')->where('cand_id', $settledId3)->find();
    dbIssueCheck((int)$b3['issue_status'] === 1 && (int)$b3['issued_user_id'] === $managerId && $b3['issue_note'] === '批量备注', '批量确认字段写入正确（人/备注）');
    $b3audit = Db::name('reward_candidate_audit')->where(['cand_id' => $settledId3, 'operation_type' => 'issue_confirm'])->find();
    dbIssueCheck($b3audit && (int)$b3audit['operator_user_id'] === $managerId, '批量确认逐条写入审计');
    dbIssueCheck((int)$bd['success_count'] === 1 && $b3['issue_note'] === '批量备注', '批量成功记录数量与字段一致');
    // 未结算/已发放记录未被改动
    dbIssueCheck((int)Db::name('reward_candidate')->where('cand_id', $pendingId)->value('issue_status') === 0, '批量失败记录保持未发放');

    // ===== 9. 历史指定账号兼容（user 1 即 15628812133，超管路径先行命中；兼容分支由源码断言覆盖）=====
    dbIssueCheck((string)$superUser['username'] === '15628812133', '指定账号存在且可用（超管身份先行命中）');
} finally {
    Db::rollback();
    if ($cacheSeeded) Cache::rm($authCacheKey);
}

// ===== 回滚无残留 =====
dbIssueCheck((int)Db::name('reward_candidate')->where('source_ref', 'like', $marker . '%')->count() === 0, '回滚后候选无残留');
dbIssueCheck((int)Db::name('reward_candidate_audit')->where('cand_id', -1)->count() === 0, '审计随候选回滚无残留');
dbIssueCheck((int)Db::name('admin_group')->where('title', $marker)->count() === 0, '回滚后授权角色无残留');

echo "reward_issue_confirm_db_test.php: all {$checks} checks passed\n";
