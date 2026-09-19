<?php
/**
 * P0 项目成员管理 + 我的任务范围 修复回归测试（源码断言型，独立运行，不依赖 ThinkPHP）
 * 运行：php crm_php-master/tests/work_member_mytask_test.php
 */

function checkFix($condition, $message)
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$base = __DIR__ . '/../application';
$trait = file_get_contents($base . '/work/traits/WorkAuthTrait.php');
$workModel = file_get_contents($base . '/work/model/Work.php');
$workController = file_get_contents($base . '/work/controller/Work.php');
$taskModel = file_get_contents($base . '/work/model/Task.php');
$taskController = file_get_contents($base . '/work/controller/Task.php');
$taskLogic = file_get_contents($base . '/oa/logic/TaskLogic.php');
$common = file_get_contents($base . '/common.php');

# ---------- P0-1 权限层 ----------
checkFix(strpos($trait, 'function isSystemAdmin') !== false, 'WorkAuthTrait provides isSystemAdmin()');
checkFix(strpos($trait, "where(['group_id' => 1, 'user_id' => \$userId])") !== false, 'isSystemAdmin checks the system admin group in admin_access');
checkFix(strpos($trait, 'function canManageProjectMembers') !== false, 'WorkAuthTrait provides canManageProjectMembers()');
checkFix(strpos($trait, "where(['work_id' => \$workId, 'ishidden' => 0])") !== false, 'canManageProjectMembers validates an effective work');
checkFix(strpos($trait, '创建人可能未写入 work_user') !== false, 'canManageProjectMembers falls back to creator identity for legacy data');
checkFix(strpos($trait, '公开可见不等于可管理') !== false, 'public visibility no longer implies manageability');

# getRuleList：角色查询限定 work_id + user_id；系统管理员放行；去掉跨表 group_id==1 假设
checkFix(strpos($trait, "where(['work_id' => \$workId, 'user_id' => \$userId])->value('group_id')") !== false, 'role lookup is scoped by work_id + user_id');
checkFix(strpos($trait, '避免多项目角色串扰') !== false, 'role lookup comment documents cross-work isolation');
checkFix(strpos($trait, 'isSystemAdmin((int)$userId)') !== false, 'getRuleList grants system admins all work permissions');
checkFix(strpos($trait, 'workManagerGroupId()') !== false, 'built-in manager role uses the shared helper, not a cross-table constant');
checkFix(strpos($trait, 'const WORK_MANAGER_GROUP_ID') === false, 'traits hold no constants (PHP 7.3)');
checkFix(strpos($common, 'function workManagerGroupId()') !== false, 'common.php provides workManagerGroupId() helper');

# ---------- P0-1 项目详情/成员接口 ----------
$start = strpos($workController, 'public function read()');
$end = strpos($workController, 'public function delete()', $start);
$read = substr($workController, $start, $end - $start);
checkFix(strpos($read, "workInfo['is_open']=1") === false, 'read() no longer rewrites is_open');
checkFix(strpos($read, "->where('user_id',") === false, 'read() no longer queries work_user without work_id');
checkFix(strpos($read, 'can_manage_members') !== false, 'read() returns can_manage_members');

$start = strpos($workController, 'public function save()');
$end = strpos($workController, 'public function update()', $start);
$save = substr($workController, $start, $end - $start);
checkFix(strpos($save, '$ownerUserId[] = $userId;') !== false, 'save() appends the creator to the member list');
checkFix(strpos($save, 'array_unique') !== false, 'save() deduplicates the member list');

$start = strpos($workController, 'public function ownerAdd()');
$end = strpos($workController, 'public function ownerDel()', $start);
$ownerAdd = substr($workController, $start, $end - $start);
checkFix(strpos($ownerAdd, 'canManageProjectMembers') !== false, 'ownerAdd uses canManageProjectMembers');
checkFix(strpos($ownerAdd, '新增项目成员失败：无权操作') !== false, 'ownerAdd audits permission failures');

$end2 = strpos($workController, 'public function ownerList()', $start);
$ownerDel = substr($workController, $end, $end2 - $end);
checkFix(strpos($ownerDel, 'canManageProjectMembers') !== false, 'ownerDel uses canManageProjectMembers');
checkFix(strpos($ownerDel, '删除项目成员失败') !== false, 'ownerDel audits failures');

$start = strpos($workController, 'public function ownerList()');
$end = strpos($workController, 'public function leave()', $start);
$ownerList = substr($workController, $start, $end - $start);
checkFix(strpos($ownerList, 'checkWork(') !== false, 'ownerList enforces work visibility');

$start = strpos($workController, 'public function addUserGroup()');
$end = strpos($workController, 'public function fileList()', $start);
$addUserGroup = substr($workController, $start, $end - $start);
checkFix(strpos($addUserGroup, 'canManageProjectMembers') !== false, 'addUserGroup uses canManageProjectMembers');
checkFix(strpos($addUserGroup, 'Db::startTrans()') !== false && strpos($addUserGroup, 'Db::rollback()') !== false, 'addUserGroup is transactional');
checkFix(strpos($addUserGroup, '项目角色不合法') !== false, 'addUserGroup validates project roles');
checkFix(strpos($addUserGroup, '成员不存在或已停用') !== false, 'addUserGroup rejects disabled users');

# ---------- P0-1 模型事务 ----------
checkFix(strpos($workModel, 'public function addOwner') !== false, 'addOwner exists');
$start = strpos($workModel, 'public function addOwner');
$end = strpos($workModel, 'public function delOwner', $start);
$addOwner = substr($workModel, $start, $end - $start);
checkFix(strpos($addOwner, 'Db::startTrans()') !== false && strpos($addOwner, 'Db::commit()') !== false && strpos($addOwner, 'Db::rollback()') !== false, 'addOwner runs in a transaction');
checkFix(strpos($addOwner, '成员不存在或已停用') !== false, 'addOwner rejects disabled users');
checkFix(strpos($addOwner, '项目角色不合法') !== false, 'addOwner validates roles');
checkFix(strpos($addOwner, 'WorkMemberDiff::resolve($existingUserIds, $param[\'owner_user_id\'], $createUserId)') !== false, 'addOwner computes the diff from the work_user fact table');
checkFix(strpos($addOwner, 'stringToArray($workInfo[\'owner_user_id\'])') === false, 'addOwner no longer trusts the owner_user_id redundancy for deletions');

# delOwner 同样以事实表为准：删除行后重读事实表同步冗余（顺带校正历史漂移）
$start = strpos($workModel, 'public function delOwner');
$end = strpos($workModel, 'public function ownerList', $start);
$delOwner = substr($workModel, $start, $end - $start);
checkFix(strpos($delOwner, "db('work_user')->where(['work_id' => \$work_id])->column('user_id')") !== false, 'delOwner resyncs the redundancy from the remaining work_user rows');
checkFix(strpos($delOwner, "stringToArray(\$workInfo['owner_user_id'])") === false, 'delOwner no longer computes the redundancy from the stale owner_user_id string');

# createData 必须检查 addOwner 失败并回滚
$start = strpos($workModel, 'public function createData');
$end = strpos($workModel, 'public function updateWorkOrder', $start);
$createData = substr($workModel, $start, $end - $start);
checkFix(strpos($createData, 'if ($this->addOwner($ownerData) === false)') !== false, 'createData checks addOwner failure');
checkFix(strpos($createData, 'throw new \Exception') !== false, 'createData throws to trigger rollback on member init failure');

# addUserGroup：work_user 更新与冗余同步同事务
$start = strpos($workController, 'public function addUserGroup()');
$end = strpos($workController, 'public function fileList()', $start);
$addUserGroup = substr($workController, $start, $end - $start);
$syncPos = strpos($addUserGroup, "arrayToString(\$ownerUserIds)");
$commitPos = strpos($addUserGroup, 'Db::commit()');
checkFix($syncPos !== false && $commitPos !== false && $syncPos < $commitPos, 'addUserGroup syncs the redundancy inside the same transaction');

$start = strpos($workModel, 'public function delOwner');
$end = strpos($workModel, 'public function ownerList', $start);
$delOwner = substr($workModel, $start, $end - $start);
checkFix(strpos($delOwner, 'Db::startTrans()') !== false && strpos($delOwner, 'Db::rollback()') !== false, 'delOwner runs in a transaction');
checkFix(strpos($delOwner, '项目创建人不能移除') !== false, 'delOwner refuses to remove the creator');

# ---------- P0-1 迁移脚本 ----------
# r4 发布层简化：明细迁移脚本移至 deployment/sql/detail/（生产入口为 r4_precheck/r4_forward/r4_verify）
$sqlBase = __DIR__ . '/../../deployment/sql/detail';
checkFix(file_exists($sqlBase . '/20260915_work_user_unique_member_precheck.sql'), 'work_user unique precheck migration exists');
checkFix(file_exists($sqlBase . '/20260915_work_user_unique_member_forward.sql'), 'work_user unique forward migration exists');
checkFix(file_exists($sqlBase . '/20260915_work_user_unique_member_verify.sql'), 'work_user unique verify migration exists');
$forward = file_get_contents($sqlBase . '/20260915_work_user_unique_member_forward.sql');
checkFix(strpos($forward, 'uk_work_user_work_user') !== false, 'forward migration creates the unique index');
checkFix(strpos($forward, 'HAVING COUNT(*) > 1') !== false, 'forward migration dedupes before adding the index');
checkFix(strpos($forward, 'ORDER BY t.`types` DESC') !== false, 'dedupe prefers the manager row (types=1)');

# ---------- P0-2 我的任务范围 ----------
checkFix(strpos($taskController, 'getMyTaskList') !== false, 'myTask delegates to the unified getMyTaskList');
checkFix(strpos($taskController, "scope === 'all' || !empty(\$param['view_user_id'])") !== false, 'myTask blocks scope=all / view_user_id for non-admins');
checkFix(strpos($taskController, "only_mine'])) \$scope = 'responsible'") !== false, 'legacy only_mine maps to responsible');
checkFix(strpos($taskController, "only_participate'])) \$scope = 'participated'") !== false, 'legacy only_participate maps to participated');

checkFix(strpos($taskModel, 'public function getMyTaskList') !== false, 'model provides getMyTaskList');
checkFix(strpos($taskModel, "in_array(\$scope, ['assigned', 'related', 'responsible', 'participated', 'created', 'pending_acceptance', 'all'])") !== false, 'scope whitelist enforced in the model');
checkFix(strpos($taskModel, "? \$param['scope'] : 'assigned';") !== false, 'model defaults to the assigned scope');
checkFix(strpos($taskModel, '默认范围 assigned：我负责 + 我参与') !== false, 'assigned is documented as the default scope');
checkFix(strpos($taskModel, '范围条件（与筛选条件分开拼装，权限不可被筛选覆盖）') !== false, 'scope conditions are separate from filters');
checkFix(strpos($taskModel, 'public static function myTaskTimeConditions') !== false, 'time enum resolver exists');
foreach (['today', 'tomorrow', 'week', 'month', 'overdue', 'nodeadline', 'updated_today'] as $enum) {
    checkFix(strpos($taskModel, "case '" . $enum . "':") !== false, 'time enum handles ' . $enum);
}
checkFix(strpos($taskModel, "'5' => 'nodeadline'") !== false, 'legacy numeric 1-7 time enums still accepted');

$start = strpos($taskModel, 'public function getMyTaskList');
$end = strpos($taskModel, 'public static function myTaskTimeConditions', $start);
$myTaskList = substr($taskModel, $start, $end - $start);
checkFix(strpos($myTaskList, "where('task.pid'") === false && strpos($myTaskList, "'pid' => 0") === false, 'subtasks are no longer dropped by pid=0');
checkFix(strpos($myTaskList, "['task.status', '<>', 5]") !== false, 'completed tasks are excluded unless include_done');
checkFix(strpos($myTaskList, "['task.is_archive', '=', 0]") !== false, 'archived tasks are excluded unless include_archive');
checkFix(strpos($myTaskList, "where('task.main_user_id', (int)\$param['main_user_id'])") !== false
    || strpos($myTaskList, "['task.main_user_id', '=', (int)\$param['main_user_id']]") !== false, 'owner filter targets main_user_id');
checkFix(strpos($myTaskList, 'acceptance_user_id') !== false, 'related scope includes the designated acceptor');
checkFix(strpos($myTaskList, 'reviewer_user_id') !== false, 'related scope includes the designated reviewer');
checkFix(strpos($myTaskList, "where('task.main_user_id', '<>', \$viewUserId)") !== false, 'participated scope excludes own responsible tasks');
checkFix(strpos($myTaskList, "case 'assigned':") !== false, 'assigned scope implemented');
checkFix(substr_count($myTaskList, 'owner_user_id\', \'like\', \'%,' . $viewUserId) !== false || strpos($myTaskList, "whereOr('task.owner_user_id', 'like', '%,' . \$viewUserId . ',%')") !== false, 'assigned scope matches owner membership');
checkFix(strpos($myTaskList, "'can_view_all_tasks' => \$isAdmin ? 1 : 0") !== false, 'response carries the server-computed can_view_all_tasks flag');
checkFix(strpos($myTaskList, "'total_count' => \$totalCount") !== false, 'response carries the total hit count');
checkFix(strpos($myTaskList, "'is_admin'  => \$isAdmin") !== false, 'response carries the admin flag');

# 导出复用统一范围
checkFix(strpos($taskModel, 'public function getMyTaskScopedTaskIds') !== false, 'model exposes the scoped id list for export');
checkFix(strpos($taskController, 'getMyTaskScopedTaskIds') !== false, 'workbench export reuses the unified scope');
checkFix(strpos($taskController, "\$param['_scope_task_ids']") !== false, 'export passes _scope_task_ids');
checkFix(strpos($taskLogic, '_scope_task_ids') !== false, 'TaskLogic honors the externally computed scope');
checkFix(strpos($taskLogic, '统一范围已按规则纳入子任务') !== false, 'TaskLogic drops pid=0 when the unified scope is set');

# 搜索不再裸拼接
checkFix(strpos($myTaskList, "taskSearch' => '(task.name like") === false, 'myTask no longer concatenates raw search SQL');
checkFix(strpos($myTaskList, "'%\" . \$search . \"%'") === false, 'myTask builds search via the query builder');

echo "work_member_mytask_test.php: all checks passed\n";
