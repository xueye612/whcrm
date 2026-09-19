'use strict'
// 奖惩发放确认前端测试：源码级断言（真实交互验收见交付报告人工验收项）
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
const rewardVue = fs.readFileSync(path.join(root, 'src/views/crm/reward/index.vue'), 'utf8')
const rewardApi = fs.readFileSync(path.join(root, 'src/api/crm/reward.js'), 'utf8')
const rewardController = fs.readFileSync(path.join(root, '../crm_php-master/application/crm/controller/Reward.php'), 'utf8')

// API
check(rewardApi.includes("url: 'crm/reward/issueConfirm'"), '前端暴露发放确认 API')

// 默认未发放 + 发放状态筛选
check(rewardVue.includes("issue_scope: 'active'"), '默认展示未发放（active）')
check((rewardVue.match(/issue_scope: 'active'/g) || []).length >= 2, '初始化与重置筛选均恢复 active')
check(rewardVue.includes('label="未发放" value="active"') && rewardVue.includes('label="已发放" value="issued"') && rewardVue.includes('label="全部" value="all"'), '发放状态筛选提供未发放/已发放/全部')
check(rewardVue.includes('issue_scope: this.filters.issue_scope'), '列表请求携带 issue_scope（后端过滤）')
check(rewardVue.includes("text: this.filters.issue_scope === 'issued' ? '已发放' : '未发放'"), '生效筛选标签展示发放状态')

// 确认按钮：收进“更多”菜单（保持操作列紧凑），奖励显示确认发放，处罚显示确认执行
check(rewardVue.includes('command="issue"'), '单条确认入口位于“更多”菜单')
check(rewardVue.includes("s.row.direction === '处罚' ? '确认执行' : '确认发放'"), '奖励显示确认发放、处罚显示确认执行（共用接口）')
check(rewardVue.includes('rewardIssueConfirmAPI({ cand_id: row.cand_id, issue_note: note })'), '确认请求携带候选编号和备注')

// 批量发放确认
check(rewardApi.includes("url: 'crm/reward/batchIssueConfirm'"), '前端暴露批量发放确认 API')
check(rewardVue.includes('type="selection"') && rewardVue.includes(':selectable="canSelectIssue"'), '表格提供勾选列且仅 can_issue 行可选')
check(rewardVue.includes('canSelectIssue(row)') || rewardVue.includes('canSelectIssue(row) {'), '勾选判定使用行级 can_issue')
check(rewardVue.includes('v-if="canIssueReward"') && rewardVue.includes('批量发放确认({{ issueSelection.length }})'), '批量按钮由服务端能力字段控制并显示已选数量')
check(rewardVue.includes(':disabled="issueSelection.length === 0"'), '未勾选时批量按钮禁用')
check(rewardVue.includes('rewardBatchIssueConfirmAPI({'), '批量请求调用 batchIssueConfirm')
check(rewardVue.includes('cand_ids: rows.map(row => row.cand_id)'), '批量请求携带全部勾选编号')
check(/批量失败[\s\S]{0,400}failed_count/.test(rewardVue) || rewardVue.includes("d.failed_count"), '批量结果区分成功/跳过/失败')
check(rewardVue.includes('clearSelection()'), '数据刷新后清空残留勾选')

// 二次确认 + 备注
check(rewardVue.includes('inputPlaceholder') && /可填写简短备注/.test(rewardVue), '确认前弹出二次确认并支持填写备注')
check(rewardVue.includes('备注最多200字'), '前端限制备注长度')

// 成功后刷新、默认列表立即消失
check(/confirmIssue[\s\S]*?this\.fetchList\(\)/.test(rewardVue), '确认成功后刷新列表')
check(rewardVue.includes("this.filters.issue_scope === 'active' && this.list.length === 1 && this.page > 1"), '默认列表下成功后处理末页回退')

// 已发放视图：状态标识与发放信息
check(rewardVue.includes('Number(s.row.issue_status) === 1') && rewardVue.includes('>已发放</el-tag>'), '列表状态列显示已发放标识')
check(rewardVue.includes('detailData.issued_time_str') && rewardVue.includes('detailData.issued_user_name') && rewardVue.includes('detailData.issue_note'), '详情抽屉展示发放时间、确认人和备注')
check(rewardVue.includes('已结算，待发放确认'), '未发放详情显示发放引导')

// 审计时间线识别发放确认操作
check(rewardVue.includes("issue_confirm: '发放确认'"), '操作记录时间线显示发放确认')

// 后端配套：can_issue 由服务端计算，前端不自行判断结算状态
check(rewardController.includes("row['can_issue'] = \$hasIssueCol && \$canIssueCandidate"), 'can_issue 由后端计算（列表）')
check(rewardController.includes("row['can_issue'] = \$hasIssueCol && \$this->canManageCandidate"), 'can_issue 由后端计算（详情）')

// 统一权限口径：按钮以行级 can_issue + 服务端能力字段为准
check(rewardVue.includes('s.row.can_issue && canIssueReward'), '确认按钮以行级 can_issue 和服务端能力字段为准')
check(rewardVue.includes('canIssueReward: false'), 'canIssueReward 初始为 false')
check(rewardVue.includes("this.canIssueReward = !!(d.can_issue_reward || d.is_reward_admin)"), 'canIssueReward 来自服务端 dictionary 能力字段')
check(rewardController.includes("'can_issue_reward' => \$this->canManageCandidate"), '后端下发 can_issue_reward（超管或 crm/reward/update）')
check(rewardController.indexOf('canManageCandidate(') < rewardController.indexOf('15628812133'), '统一口径优先 canManageCandidate，历史指定账号仅兼容保留')

console.log('p8RewardIssue.test.js: all ' + count + ' checks passed')
