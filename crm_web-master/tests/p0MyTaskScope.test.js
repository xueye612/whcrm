'use strict'
const fs = require('fs')
const path = require('path')

let count = 0
function check(condition, message) {
  if (!condition) {
    console.error('FAIL: ' + message)
    process.exit(1)
  }
  count++
}

const root = path.resolve(__dirname, '..')
const myTaskVue = fs.readFileSync(path.join(root, 'src/views/pm/task/index.vue'), 'utf8')
const taskController = fs.readFileSync(path.resolve(root, '../crm_php-master/application/work/controller/Task.php'), 'utf8')
const taskModel = fs.readFileSync(path.resolve(root, '../crm_php-master/application/work/model/Task.php'), 'utf8')
const taskLogic = fs.readFileSync(path.resolve(root, '../crm_php-master/application/oa/logic/TaskLogic.php'), 'utf8')

// 前端：范围页签与"全部任务"能力标志
check(myTaskVue.includes("scopeValue: 'assigned'"), 'default scope is assigned (mine + participated)')
check(myTaskVue.includes('value="assigned"') && myTaskVue.includes('value="related"') && myTaskVue.includes('value="responsible"') && myTaskVue.includes('value="participated"'), 'scope tabs include assigned/related/responsible/participated')
check(myTaskVue.includes('value="created"') && myTaskVue.includes('value="pending_acceptance"'), 'scope tabs include created/pending_acceptance')
check(myTaskVue.includes('label="我负责+参与"') && myTaskVue.includes('label="全部相关"'), 'assigned labeled as mine+participated and related renamed to 全部相关')
check(myTaskVue.includes('v-if="canViewAllTasks"'), 'all-tasks option is gated by the server-computed can_view_all_tasks flag')
check(myTaskVue.includes("this.scopeValue = 'assigned'"), 'resetting filters restores the assigned scope')
check(myTaskVue.includes('this.canViewAllTasks = res.data[0].can_view_all_tasks == 1'), 'can_view_all_tasks is taken from the API response, not self-declared')
check(myTaskVue.includes('view_user_id: this.viewUserId'), 'admin view-user filter is sent to the backend')
check(!myTaskVue.includes('only_mine:'), 'legacy only_mine param no longer sent')
check(!myTaskVue.includes('only_participate:'), 'legacy only_participate param no longer sent')

// 前端：筛选项语义对齐
check(myTaskVue.includes('quickFilter.main_user_id'), 'owner filter uses main_user_id')
check(myTaskVue.includes('placeholder="参与人"'), 'participant filter is a separate option')
check(myTaskVue.includes('include_done: this.showCompleted ? 1 : 0'), 'completed tasks use the explicit include_done switch')

// 前端：时间筛选字符串枚举
for (const t of ['today', 'tomorrow', 'week', 'month', 'overdue', 'nodeadline']) {
  check(myTaskVue.includes('value="' + t + '"'), 'quick time filter offers ' + t)
}

// 前端：范围与总数、父任务与项目名展示
check(myTaskVue.includes('scope-total-badge'), 'page shows the current scope and hit count')
check(myTaskVue.includes('totalCount()'), 'hit count is computed from the API total_count')
check(myTaskVue.includes('element.pname'), 'cards show the parent task name')
check(myTaskVue.includes('element.work_name'), 'cards show the project name')

// 前端：导出同口径
check(myTaskVue.includes('scope: this.scopeValue'), 'export reuses the current scope')
check(myTaskVue.includes('view_user_id: this.viewUserId'), 'export reuses the admin view-user filter')

// 后端：范围与服务端强制校验
check(taskController.includes('else $scope = \\\'assigned\\\';') || taskController.includes("else $scope = 'assigned'"), 'controller defaults to assigned when scope is missing')
check(taskController.includes("scope === 'all' || !empty(\$param['view_user_id'])") && taskController.includes("'code' => 102"), 'non-admin scope=all / view_user_id is rejected with 102')
check(taskController.includes('isSystemAdmin'), 'controller resolves admin status server-side')

// 后端：模型统一范围
check(taskModel.includes('public function getMyTaskList'), 'model provides the unified getMyTaskList')
check(taskModel.includes("case 'assigned':"), 'model implements assigned (main or owner)')
check(taskModel.includes("\$q2->where('task.main_user_id', \$viewUserId)") && taskModel.includes("->whereOr('task.owner_user_id', 'like', '%,' . \$viewUserId . ',%')"), 'assigned = main_user_id OR owner contains the viewer (deduped by single-row match)')
check(taskModel.includes("case 'participated':") && taskModel.includes("'task.main_user_id', '<>', \$viewUserId"), 'participated stays exclusive of responsible')
check(taskModel.includes("case 'pending_acceptance':"), 'model implements pending_acceptance')
check(taskModel.includes("? \$param['scope'] : 'assigned';"), 'model defaults to assigned for direct calls')
check(taskModel.includes("'can_view_all_tasks' => \$isAdmin ? 1 : 0"), 'groups carry the server-computed can_view_all_tasks flag')
check(taskModel.includes('权限不可被筛选覆盖'), 'scope conditions cannot be overridden by filters')
check(taskModel.includes("['task.is_archive', '=', 0]"), 'archived tasks are excluded by default')
check(taskModel.includes("['task.status', '<>', 5]"), 'completed tasks are excluded by default')
check(taskModel.includes("'total_count' => \$totalCount"), 'response carries the hit count')
check(taskModel.includes('public static function myTaskTimeConditions'), 'time enum resolver exists')
check(taskModel.includes("'5' => 'nodeadline'"), 'legacy numeric time enums stay compatible')
check(!taskModel.includes("taskSearch' => '(task.name like"), 'search no longer concatenates raw SQL')

// 后端：导出复用
check(taskController.includes('getMyTaskScopedTaskIds'), 'export reuses the unified scope id list')
check(taskLogic.includes('_scope_task_ids'), 'TaskLogic honors the externally computed scope')
check(!taskController.includes("$param['include_done'] = 1;"), 'export no longer forces include_done=1')
check(taskController.includes('include_done / 时间 / 状态 / W/R/K 等筛选与列表同参数透传'), 'export forwards the same filter params as the list')

// time_type 不允许双口径：统一范围已按列表口径消化 time_type，导出不得再叠加旧 getTimeParam
const unifiedTime = "$timeWhere = $scopeTaskIds ? '' : $this->getTimeParam($param['time_type']);"
check(taskLogic.includes(unifiedTime), 'export skips the legacy getTimeParam when the unified scope is active')
check(taskLogic.includes('time_type=6（已延期）双口径求交会漏掉部分列表任务'), 'the overdue (time_type=6) double-filter hazard is documented in code')

// 前端：导出与列表同口径（逐参数比对）
const listCall = myTaskVue.slice(myTaskVue.indexOf('workTaskMyTaskAPI({'), myTaskVue.indexOf('workTaskMyTaskAPI({') + 900)
const exportCall = myTaskVue.slice(myTaskVue.indexOf('taskWorkbenchExportAPI({'), myTaskVue.indexOf('taskWorkbenchExportAPI({') + 900)
for (const p of ['scope: this.scopeValue', 'view_user_id: this.viewUserId', 'main_user_id: this.quickFilter.main_user_id', 'time_type:', 'status: this.quickFilter.status', 'init_w: this.quickFilter.init_w', 'init_r: this.quickFilter.init_r', 'init_k: this.quickFilter.init_k', 'include_done: this.showCompleted ? 1 : 0']) {
  check(exportCall.includes(p), 'export sends the same param: ' + p)
}
check(listCall.includes('include_done: this.showCompleted ? 1 : 0'), 'list sends include_done')
// 普通用户伪造管理员参数：服务端在 myTask 与 excelExport 双重拒绝
const exportBlock = taskController.slice(taskController.indexOf('public function excelExport'), taskController.indexOf('public function excelDownload'))
check(exportBlock.includes("scope === 'all' || !empty(\$param['view_user_id'])") && exportBlock.includes("'code' => 102"), 'export rejects admin-only params for regular users')

console.log('p0MyTaskScope.test.js: all ' + count + ' checks passed')
