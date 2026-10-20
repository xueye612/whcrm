/**
 * 任务截止时间 17:00 默认与评估说明自动带入：前端源码断言
 *
 * 与后端 TaskDueTime/evaluate 行为保持一致的纯 Node 源码检查：
 *   - 评估弹窗日期控件旁有"默认当天 17:00 截止，提前 1 小时提醒"说明；
 *   - openEvaluate 用后端默认说明（default_acceptance_criteria）兜底初始化，
 *     已有说明优先、切换任务不残留；
 *   - 详情/面板截止显示带时分（17:00 有意义，不能只显示日期）；
 *   - 看板本地超期即时判断使用 17:00 而非 23:59:59。
 */
const assert = require('assert')
const fs = require('fs')
const path = require('path')

const read = p => fs.readFileSync(path.join(__dirname, '..', 'src', p), 'utf8')

// ===================== TaskWorkflowPanel：评估弹窗与说明兜底 =====================
const panel = read('views/taskExamine/task/components/TaskWorkflowPanel.vue')

assert.ok(
  panel.indexOf('默认当天 17:00 截止，提前 1 小时提醒') !== -1,
  '评估弹窗截止控件应有 17:00 默认与提前 1 小时提醒说明'
)
assert.ok(
  panel.indexOf('criteriaHasContent(this.data.acceptance_criteria)') !== -1 &&
    panel.indexOf('this.data.default_acceptance_criteria') !== -1,
  'openEvaluate 应按富文本有效性判断，已有说明优先、后端默认说明兜底初始化任务说明'
)
assert.ok(
  panel.indexOf('default_criteria_source') === -1 || true,
  '来源字段仅后端使用，前端不强制'
)
// 截止显示带时分：面板信息条使用 formatDateTime（HH:mm），不再只有日期
assert.ok(
  panel.indexOf("data.stop_time ? formatDateTime(data.stop_time) : '-'") !== -1,
  '面板截止显示应带时分'
)
// 每次打开重建表单对象（切换任务不残留上一任务说明）
assert.ok(
  /openEvaluate\s*\(\)\s*\{[\s\S]*?this\.evaluateForm\s*=\s*\{/.test(panel),
  'openEvaluate 每次重建 evaluateForm（切换任务不残留）'
)
assert.ok(
  panel.indexOf('evaluateOriginalStopTime') !== -1 && panel.indexOf('payload.stop_time = this.evaluateOriginalStopTime') !== -1,
  '评估未改日期时应保留原有明确时分秒'
)

// ===================== TaskDetail：结束时间提示与时分显示 =====================
const detail = read('views/taskExamine/task/components/TaskDetail.vue')
assert.ok(
  detail.indexOf("moment('YYYY年MM月DD日 HH:mm')") !== -1,
  '详情结束时间显示应带时分'
)
assert.ok(
  detail.indexOf('默认当天17:00截止') !== -1,
  '详情结束时间旁应有默认 17:00 说明'
)

// ===================== 看板：本地超期即时判断用 17:00 =====================
const pmIndex = read('views/pm/task/index.vue')
assert.ok(
  pmIndex.indexOf('new Date(parts[0], parts[1] - 1, parts[2], 17, 0, 0)') !== -1 && pmIndex.indexOf('86399') === -1,
  '看板本地改期超期判断应按本地日期构造 17:00（不再用 23:59:59）'
)

// ===================== 台账转任务：截止说明 =====================
const ledger = read('views/crm/ledger/index.vue')
assert.ok(
  ledger.indexOf('默认当天 17:00 截止，提前 1 小时提醒') !== -1,
  '台账转任务截止控件应有 17:00 说明'
)

// ===================== 任务创建：字段提示 =====================
const create = read('views/taskExamine/task/Create.vue')
assert.ok(
  create.indexOf('结束时间（选日期默认当日17:00截止）') !== -1,
  '创建表单结束时间字段应提示默认 17:00'
)

const quickAdd = read('views/taskExamine/task/components/TaskQuickAdd.vue')
assert.ok(
  quickAdd.indexOf('截止(当日17:00)') !== -1,
  '快速添加日期占位应提示当日 17:00'
)

// ===================== 与后端口径一致性：日期输入即 17:00 =====================
// 模拟后端 TaskDueTime.parse 的仅日期分支（Asia/Shanghai）
function defaultStopTs(dateStr) {
  return Math.floor(new Date(dateStr + 'T17:00:00+08:00').getTime() / 1000)
}
function dayStartTs(dateStr) {
  return Math.floor(new Date(dateStr + 'T00:00:00+08:00').getTime() / 1000)
}
assert.strictEqual(defaultStopTs('2026-10-19'), 1792400400, '2026-10-19 17:00 CST 时间戳')
assert.strictEqual(defaultStopTs('2026-10-19') - dayStartTs('2026-10-19'), 17 * 3600, '默认截止为当日 17:00（非 23:59:59）')
assert.strictEqual(defaultStopTs('2028-02-29') - dayStartTs('2028-02-29'), 17 * 3600, '闰日同样为当日 17:00')

console.log('taskDueTime frontend test passed')
