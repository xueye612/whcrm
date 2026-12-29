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
const navbar = fs.readFileSync(path.join(root, 'src/views/layout/components/Navbar.vue'), 'utf8')
const navManager = fs.readFileSync(path.join(root, 'src/views/layout/components/NavManager.vue'), 'utf8')
const crmRouter = fs.readFileSync(path.join(root, 'src/router/modules/crm.js'), 'utf8')
const workLogRouter = fs.readFileSync(path.join(root, 'src/router/modules/workLog.js'), 'utf8')
const pmRouter = fs.readFileSync(path.join(root, 'src/router/modules/pm.js'), 'utf8')
const examineRouter = fs.readFileSync(path.join(root, 'src/router/modules/taskExamine.js'), 'utf8')
const crmLayout = fs.readFileSync(path.join(root, 'src/views/layout/CrmLayout.vue'), 'utf8')
const sidebarItem = fs.readFileSync(path.join(root, 'src/views/layout/components/Sidebar/Item.vue'), 'utf8')

for (const source of [navbar, navManager]) {
  check(source.includes("title: '工作台'"), '顶部应用应包含独立工作台')
  check(source.includes("title: '客户经营'"), '客户模块应命名为客户经营')
  check(source.includes("title: '项目与任务'"), '项目模块应命名为项目与任务')
  check(!source.includes("title: '审批办公'"), '审批不应继续作为独立顶栏应用')
  check(source.includes("title: '数据分析'"), 'BI 模块应命名为数据分析')
  check(source.includes('crmEntryPath'), '客户经营入口应从可访问路由动态选择')
  check(source.includes("path: '/project/workbench'"), '项目与任务应直达我的任务')
  check(source.includes("'/taskExamine/examine-index/my'"), '审批中心应保留原审批页面入口')
}

check(navManager.includes("title: '审批中心'"), '审批中心应收纳在工作台二级入口')
check(navManager.includes("title: '工作日志'"), '工作日志应收纳在工作台二级入口')
check(navManager.includes("title: '跟进记录'"), '跟进记录应收纳在客户经营二级入口')
check(navbar.includes('<el-submenu') && navbar.includes('index="workbench-menu"'), '顶栏工作台应使用可展开的二级菜单')
check(navbar.includes("title: '仪表盘'"), '有 CRM 工作台权限时应提供仪表盘子项')
check(navbar.includes('this.oa.taskExamine'), '审批中心子项应受 OA 审批权限控制')
check(navbar.includes('this.oa.log'), '工作日志子项应受 OA 日志权限控制')
check(navbar.includes("this.crm.customer.index) return '/crm/customer'"), '有 customer.index 权限时客户经营应直达客户列表')
check(navbar.includes("key !== 'followRecord' && hasGrantedPermission(this.crm[key])"), '仅有跟进权限时不应误判为有 CRM 工作台权限')
check(navbar.includes("currentPath !== '/crm/workbench'"), 'CRM 工作台不应激活客户经营顶栏')
check(crmRouter.includes("path: 'follow'"), '跟进记录应进入客户经营路由')
check(crmRouter.includes("path: 'receivables'"), '回款应保留 CRM 原直接路径')
check(crmRouter.includes("['crm', 'receivables', 'index']") && crmRouter.includes("['finance', 'record', 'index']"), '回款路由应兼容旧 CRM 权限和 finance.record.index')
check(workLogRouter.includes("path: '/workLog/follow'"), '旧跟进记录 URL 应继续可达')
check(workLogRouter.includes("redirect: '/crm/follow'"), '旧跟进记录 URL 应转到客户经营入口')

check(pmRouter.includes("title: '我的任务'"), '项目与任务左侧首项应为我的任务')
check(pmRouter.includes("title: '台账'"), '台账应进入项目与任务菜单')
check(pmRouter.includes("title: '项目列表'"), '项目列表命名应明确')
check(pmRouter.includes("title: '任务统计'"), '统计入口应命名为任务统计')
check(crmRouter.includes("activeMenu: '/project/ledger'"), '旧台账路由应保留并映射新菜单')
check(!crmRouter.includes("path: 'reward'"), '客户经营不应包含奖惩入口')
check(!crmRouter.includes("path: 'performance'"), '客户经营不应包含绩效入口')
check(pmRouter.includes("path: 'reward'"), '项目与任务应包含奖惩入口')
check(pmRouter.includes("meta: { title: '奖惩', icon: 'money' }"), '项目与任务应展示奖惩菜单')
check(pmRouter.includes("path: 'performance'"), '项目与任务应包含绩效入口')
check(pmRouter.includes("meta: { title: '绩效', icon: 'business-intelligence' }"), '绩效菜单应使用字体库中可正常显示的分析图标')
check(pmRouter.includes("meta: { title: '外包项目', sidebarTitle: '外包', icon: 'contract' }"), '外包项目应使用区别于普通项目的合同图标（侧栏短标题为外包）')
check(sidebarItem.includes('width: 18px;') && sidebarItem.includes('justify-content: center;'), '侧栏图标应统一宽度并居中')
check(crmLayout.includes("this.$route.path === '/crm/workbench'"), 'CRM 布局应区分工作台与客户经营顶部激活态')
check(examineRouter.match(/\.\.\.layout\(true\),\s*ignore: true/g).length >= 2, '审批办公侧栏应隐藏重复任务菜单')

console.log('navigationReorganization.test.js: all ' + count + ' checks passed')
