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
const projectIndex = fs.readFileSync(path.join(root, 'src/views/pm/project/index.vue'), 'utf8')
const members = fs.readFileSync(path.join(root, 'src/views/pm/project/components/Members.vue'), 'utf8')
const projectSettings = fs.readFileSync(path.join(root, 'src/views/pm/project/components/ProjectSettings.vue'), 'utf8')
const workController = fs.readFileSync(path.resolve(root, '../crm_php-master/application/work/controller/Work.php'), 'utf8')
const workAuthTrait = fs.readFileSync(path.resolve(root, '../crm_php-master/application/work/traits/WorkAuthTrait.php'), 'utf8')

// 后端：详情接口单独下发 can_manage_members，不再篡改 is_open
check(workController.includes("workInfo['can_manage_members']"), 'work read() returns can_manage_members')
check(!workController.includes("workInfo['is_open']=1"), 'work read() no longer rewrites is_open')
check(workController.includes('canManageProjectMembers('), 'controller uses canManageProjectMembers for member operations')
check(workAuthTrait.includes('function isSystemAdmin'), 'WorkAuthTrait defines isSystemAdmin')
check(workAuthTrait.includes('function canManageProjectMembers'), 'WorkAuthTrait defines canManageProjectMembers')

// 项目详情页：成员管理入口统一依赖 canManageMembers
check(projectIndex.includes("v-if=\"canManageMembers\""), 'member settings entry is gated by canManageMembers')
check(projectIndex.includes("this.canManageMembers = data.can_manage_members === true"), 'canManageMembers is taken from the API response')
check(!projectIndex.includes('permission.setTaskOwnerUser && projectData.is_open != 1'), 'member entry no longer infers permission from is_open')
check(projectIndex.includes('canManageMembers: false'), 'canManageMembers resets to a safe default')
check(projectIndex.includes('this.canManageMembers = false'), 'canManageMembers is cleared on reset/error')
check(projectIndex.includes(':can-manage="canManageMembers"'), 'members panel receives can-manage')

// 成员面板：添加/删除/改角色统一依赖 canManage
check(members.includes('canManage: {'), 'Members declares the canManage prop')
check(!members.includes('isOpen != 1'), 'Members no longer infers editability from isOpen')
check(!members.includes('permission.setTaskOwnerUser'), 'Members no longer relies on setTaskOwnerUser')
check(members.includes('v-if="canManage"'), 'add-member entry uses canManage')

// 成员设置弹窗：操作统一依赖 canManage
check(projectSettings.includes('v-if="canManage && projectSetShow"'), 'settings add-member uses canManage')
check(projectSettings.includes('canManage: {'), 'ProjectSettings declares the canManage prop')

console.log('p0MemberPermission.test.js: all ' + count + ' checks passed')
