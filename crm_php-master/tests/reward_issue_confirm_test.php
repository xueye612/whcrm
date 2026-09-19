<?php
/**
 * 奖惩发放确认测试（源码级断言 + 路由注册检查）。
 * 真实数据库行为验收（发放字段写入、幂等更新、默认列表排除）需先执行
 * deployment/sql/20260919_reward_issue_confirm_forward.sql，本轮未执行迁移，
 * 对应人工验收项见交付报告。
 */

$rewardController = file_get_contents(__DIR__ . '/../application/crm/controller/Reward.php');
$crmRoutes = file_get_contents(__DIR__ . '/../config/route_crm.php');
# r4 发布层简化：明细迁移脚本移至 deployment/sql/detail/（生产入口为 r4_precheck/r4_forward/r4_verify）
$sqlBase = dirname(dirname(__DIR__)) . '/deployment/sql/detail';

$failed = 0;
function issueCheck($condition, $message)
{
    global $failed;
    if ($condition) {
        echo "[PASS] {$message}\n";
    } else {
        $failed++;
        echo "[FAIL] {$message}\n";
    }
}

# ---------- 接口与路由 ----------
issueCheck(strpos($crmRoutes, "'crm/reward/issueConfirm'") !== false, '发放确认接口已注册CRM路由');
issueCheck(strpos($rewardController, "'issueconfirm'") !== false, '发放确认在 allow 列表中');

# ---------- 权限：服务端独立鉴权 ----------
$issueStart = strpos($rewardController, 'public function issueConfirm()');
issueCheck($issueStart !== false, 'issueConfirm 方法存在');
$issueBlock = substr($rewardController, $issueStart, 9000);
issueCheck(strpos($issueBlock, 'canManageCandidate((int)$userInfo[\'id\'])') !== false, '发放确认服务端独立鉴权（超管或 crm/reward/update）');
issueCheck(strpos($issueBlock, '无权操作发放确认') !== false, '无管理权限时返回无权操作');

# ---------- 状态门槛：仅已结算可确认 ----------
issueCheck(strpos($issueBlock, "!== RewardService::ST_SETTLED") !== false, '仅已结算状态可确认发放');
issueCheck(strpos($issueBlock, '仅已结算的奖惩记录可以确认发放') !== false, '未结算确认被拒绝并提示');
# 已冲销/已作废/待审核/已驳回/仅已通过 都不等于 ST_SETTLED，由同一门槛排除

# ---------- 幂等：重复确认不修改发放人和时间 ----------
issueCheck(strpos($issueBlock, 'already_issued') !== false, '重复确认返回 already_issued 标志');
issueCheck(strpos($issueBlock, "where(['cand_id' => \$candId, 'issue_status' => 0])") !== false, '条件更新仅命中 issue_status=0，防止覆盖首次确认信息');
issueCheck(strpos($issueBlock, 'lock(true)') !== false, '确认前行级锁防并发');

# ---------- 事务：发放写入与审计同事务 ----------
$txStart = strpos($issueBlock, 'Db::startTrans()');
$lastCommit = strrpos($issueBlock, 'Db::commit()');
$auditPos = strpos($issueBlock, "'operation_type' => 'issue_confirm'");
$sysLogPos = strpos($issueBlock, 'SystemActionLog(');
issueCheck($txStart !== false && $lastCommit !== false && $txStart < $lastCommit, '发放确认在事务中执行');
issueCheck($auditPos !== false && $txStart < $auditPos && $auditPos < $lastCommit, '审计日志写入位于同一事务内');
issueCheck($sysLogPos !== false && $txStart < $sysLogPos && $sysLogPos < $lastCommit, '系统操作日志记录操作人、时间、候选编号和备注');
issueCheck(strpos($issueBlock, 'RC-') !== false, '审计与日志包含候选编号');
issueCheck(strpos($issueBlock, 'operator_user_id') !== false && strpos($issueBlock, 'operation_time') !== false, '审计记录操作人与时间');

# ---------- 旧库兼容 ----------
issueCheck(strpos($issueBlock, "rewardCandidateHasColumn('issue_status')") !== false, '发放字段未迁移时明确提示需要迁移');

# ---------- 列表：发放范围由后端统一过滤 ----------
$listStart = strpos($rewardController, 'public function candidateList()');
$listBlock = substr($rewardController, $listStart, strpos($rewardController, 'private function buildCandidateQuery', $listStart) - $listStart);
issueCheck(strpos($listBlock, "in_array(\$issueScope, ['active', 'issued', 'all'], true)") !== false, 'issue_scope 仅接受 active/issued/all');
issueCheck(strpos($listBlock, "\$issueScope = 'active';") !== false, 'issue_scope 默认 active（排除已发放）');
issueCheck(strpos($listBlock, 'if (!$hasIssueCol) $issueScope = \'all\';') !== false, '旧库无发放字段时不过滤');
# 计数与列表共用同一查询构造（同一后端条件）
issueCheck(substr_count($listBlock, '$this->buildCandidateQuery($param, $scopeUserId)') >= 2, '分页总数与数据列表使用同一查询条件');
issueCheck(strpos($listBlock, 'r.issue_status,r.issued_time,r.issued_user_id,r.issue_note') !== false, '列表返回发放字段');
issueCheck(strpos($listBlock, 'issued_time_str') !== false && strpos($listBlock, 'issued_user_name') !== false, '列表返回发放时间与确认人');
issueCheck(strpos($listBlock, 'can_issue') !== false, '列表返回 can_issue 标志');
# 已发放强制不可编辑、不可删除
issueCheck(preg_match('/issue_status\'\] === 1[\s\S]{0,200}can_edit\'\] = false[\s\S]{0,80}can_delete\'\] = false/', $listBlock) === 1, '列表对已发放强制 can_edit=false 且 can_delete=false');

# buildCandidateQuery：发放过滤在后端查询层
$queryStart = strpos($rewardController, 'private function buildCandidateQuery');
$queryBlock = substr($rewardController, $queryStart, strpos($rewardController, 'private function rewardCandidateHasColumn', $queryStart) - $queryStart);
issueCheck(strpos($queryBlock, "\$issueScope === 'active'") !== false && strpos($queryBlock, "\$q->where('r.issue_status', 0)") !== false, 'active 范围在后端排除 issue_status=1');
issueCheck(strpos($queryBlock, "\$issueScope === 'issued'") !== false && strpos($queryBlock, "\$q->where('r.issue_status', 1)") !== false, 'issued 范围仅查询已发放');

# ---------- 详情返回发放信息 ----------
$readStart = strpos($rewardController, 'public function candidateRead()');
$readBlock = substr($rewardController, $readStart, strpos($rewardController, 'public function candidateUpdate', $readStart) - $readStart);
issueCheck(strpos($readBlock, 'r.issue_status,r.issued_time,r.issued_user_id,r.issue_note') !== false, '详情返回发放字段');
issueCheck(strpos($readBlock, 'can_issue') !== false, '详情返回 can_issue');
issueCheck(preg_match('/issue_status\'\] === 1[\s\S]{0,300}can_delete\'\] = false/', $readBlock) === 1, '详情对已发放强制不可编辑删除');

# ---------- 编辑/删除拒绝已发放 ----------
$updateStart = strpos($rewardController, 'public function candidateUpdate()');
$updateBlock = substr($rewardController, $updateStart, strpos($rewardController, 'public function candidateDelete', $updateStart) - $updateStart);
issueCheck(strpos($updateBlock, '已发放的奖惩记录不允许编辑') !== false, '编辑接口拒绝已发放记录');
$deleteStart = strpos($rewardController, 'public function candidateDelete()');
$deleteBlock = substr($rewardController, $deleteStart, 8000);
issueCheck(strpos($deleteBlock, '已发放的奖惩记录不能删除') !== false, '删除接口拒绝已发放记录');

# ---------- 迁移脚本 ----------
issueCheck(file_exists($sqlBase . '/20260919_reward_issue_confirm_precheck.sql'), '发放确认 precheck 脚本存在');
issueCheck(file_exists($sqlBase . '/20260919_reward_issue_confirm_forward.sql'), '发放确认 forward 脚本存在');
issueCheck(file_exists($sqlBase . '/20260919_reward_issue_confirm_verify.sql'), '发放确认 verify 脚本存在');
$forwardSql = file_get_contents($sqlBase . '/20260919_reward_issue_confirm_forward.sql');
$precheckSql = file_get_contents($sqlBase . '/20260919_reward_issue_confirm_precheck.sql');
$verifySql = file_get_contents($sqlBase . '/20260919_reward_issue_confirm_verify.sql');
foreach (['issue_status', 'issued_time', 'issued_user_id', 'issue_note'] as $col) {
    issueCheck(strpos($forwardSql, "COLUMN_NAME = '{$col}'") !== false, "forward 幂等检查列 {$col}");
}
issueCheck(strpos($forwardSql, 'NOT NULL DEFAULT 0') !== false, '发放状态默认 0（未发放），不回填历史数据');
# 旧库兼容：forward 不得依赖 update_user_id 等可选扩展字段的物理顺序
issueCheck(strpos($forwardSql, 'AFTER update_user_id') === false, 'forward 不使用 AFTER update_user_id（旧库缺该列时也可执行）');
issueCheck(preg_match('/ADD COLUMN[^;]*AFTER/i', $forwardSql) === 0, 'forward 完全不依赖字段物理顺序（无任何 AFTER 子句）');
# precheck：表存在性与审计表前置
issueCheck(strpos($precheckSql, 'reward_candidate_exists') !== false, 'precheck 检查 reward_candidate 存在');
issueCheck(strpos($precheckSql, 'reward_candidate_audit_exists') !== false, 'precheck 检查 reward_candidate_audit 存在');
issueCheck(strpos($precheckSql, '20260729_reward_audit_forward.sql') !== false, 'precheck 明确提示审计表前置迁移 20260729');
# verify：不只是字段数量
issueCheck(strpos($verifySql, "COLUMN_TYPE = 'tinyint(1)'") !== false, 'verify 检查 issue_status 类型');
issueCheck(strpos($verifySql, "COLUMN_TYPE = 'int(11)'") !== false, 'verify 检查 issued_time/issued_user_id 类型');
issueCheck(strpos($verifySql, "COLUMN_TYPE = 'varchar(500)'") !== false, 'verify 检查 issue_note 类型');
issueCheck(substr_count($verifySql, 'IS_NULLABLE') >= 4 && substr_count($verifySql, "COLUMN_DEFAULT = '0'") >= 3, 'verify 检查默认值与非空属性');
issueCheck(strpos($verifySql, 'reward_candidate_audit_exists') !== false, 'verify 检查审计表存在');
issueCheck(strpos($verifySql, 'issued_rows') !== false, 'verify 检查历史数据 issue_status=1 数量');
# forward 不静默成功：审计表缺失时输出告警
issueCheck(strpos($forwardSql, 'AUDIT_TABLE_MISSING_RUN_20260729_REWARD_AUDIT_FORWARD') !== false, 'forward 在审计表缺失时显式告警而非静默成功');

# ---------- 统一权限口径 ----------
$visStart = strpos($rewardController, 'private function isRewardVisibilityAdmin');
$visBlock = substr($rewardController, $visStart, strpos($rewardController, 'private function candidateVisibleToUser', $visStart) - $visStart);
issueCheck(strpos($visBlock, 'canManageCandidate(') !== false, 'isRewardVisibilityAdmin 与 canManageCandidate 对齐（超管 + crm/reward/update 全量可见）');
issueCheck(strpos($visBlock, '15628812133') !== false, '历史指定账号保留兼容，但不再是唯一全量可见账号');
$visibStart = strpos($rewardController, 'private function candidateVisibleToUser');
$visibBlock = substr($rewardController, $visibStart, 700);
issueCheck(strpos($visibBlock, 'isRewardVisibilityAdmin($userInfo)') !== false && strpos($visibBlock, 'return true;') !== false, 'candidateVisibleToUser 使用统一口径，不二次拒绝合法奖惩管理员');
# dictionary 能力字段由服务端计算
issueCheck(strpos($rewardController, "'can_issue_reward' => \$this->canManageCandidate") !== false, 'dictionary 返回 can_issue_reward（服务端计算）');
issueCheck(strpos($rewardController, "'is_reward_admin' => \$isRewardAdmin") !== false, 'dictionary 返回 is_reward_admin（服务端计算）');
# 各入口可见范围一致：均经 candidateVisibleToUser（统一口径）
foreach (['public function candidateList()', 'public function candidateRead()', 'public function candidateAuditList()', 'public function candidateUpdate()', 'public function candidateDelete()', 'public function review()', 'public function issueConfirm()'] as $entry) {
    $entryStart = strpos($rewardController, $entry);
    issueCheck($entryStart !== false, "入口存在：{$entry}");
}
issueCheck(substr_count($rewardController, 'candidateVisibleToUser(') >= 7, '列表/详情/审计/编辑/删除/审核/发放确认共用统一可见范围');

# ---------- 批量发放确认 ----------
issueCheck(strpos($crmRoutes, "'crm/reward/batchIssueConfirm'") !== false, '批量发放确认接口已注册CRM路由');
issueCheck(strpos($rewardController, "'batchissueconfirm'") !== false, '批量发放确认在 allow 列表中');
$batchStart = strpos($rewardController, 'public function batchIssueConfirm()');
issueCheck($batchStart !== false, 'batchIssueConfirm 方法存在');
$batchBlock = substr($rewardController, $batchStart, 8000);
issueCheck(strpos($batchBlock, 'canManageCandidate((int)$userInfo[\'id\'])') !== false, '批量发放服务端独立鉴权');
issueCheck(strpos($batchBlock, 'array_unique(array_map(\'intval\', $candIds))') !== false, '批量候选编号去重并转整数');
issueCheck(strpos($batchBlock, 'array_slice') !== false && strpos($batchBlock, ', 200)') !== false, '批量数量上限保护（200）');
$batchTx = strpos($batchBlock, 'Db::startTrans()');
$batchCommit = strrpos($batchBlock, 'Db::commit()');
issueCheck($batchTx !== false && $batchCommit !== false && $batchTx < $batchCommit, '批量发放单事务：任一异常整体回滚');
issueCheck(strpos($batchBlock, '批量发放确认失败（已整体回滚）') !== false, '批量失败时整体回滚并提示');
issueCheck(strpos($batchBlock, 'already_issued') !== false, '批量对已发放记录幂等跳过');
issueCheck(strpos($batchBlock, 'not_settled') !== false, '批量逐条报告未结算失败原因');
issueCheck(strpos($batchBlock, 'success_count') !== false && strpos($batchBlock, 'failed_count') !== false, '批量返回成功/失败计数');
issueCheck(strpos($batchBlock, 'persistIssueConfirmation(') !== false, '批量与单条共用同一落库核心（同一审计与幂等语义）');
$persistStart = strpos($rewardController, 'private function persistIssueConfirmation(');
issueCheck($persistStart !== false, '落库核心已抽为私有方法');
$persistBlock = substr($rewardController, $persistStart, 3000);
issueCheck(strpos($persistBlock, "'operation_type' => 'issue_confirm'") !== false && strpos($persistBlock, 'SystemActionLog(') !== false, '落库核心包含审计与系统日志');

exit($failed > 0 ? 1 : 0);
