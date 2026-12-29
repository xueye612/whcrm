import Layout from '@/views/layout/PmLayout'

const layout = function(path = '/project', meta = {}) {
  return {
    path: path,
    component: Layout,
    meta: {
      requiresAuth: true,
      permissions: ['project'],
      ...meta
    }
  }
}

export default [
  {
    ...layout(),
    children: [{
      path: 'workbench', // 工作台
      component: () => import('@/views/pm/task/index'),
      meta: {
        title: '我的任务',
        sidebarTitle: '任务',
        icon: 'workbench'
      }
    }]
  },
  {
    ...layout('/project', { permissions: ['serverInventory', 'index'] }),
    children: [{
      path: 'server',
      component: () => import('@/views/pm/server/index'),
      meta: {
        title: '服务器台账',
        sidebarTitle: '服务器',
        icon: 'record'
      }
    }]
  },
  {
    ...layout('/project', { permissions: ['ledger', 'ledger', 'index'] }),
    children: [{
      path: 'ledger',
      component: () => import('@/views/crm/ledger'),
      meta: {
        title: '台账',
        icon: 'record'
      }
    }]
  },
  {
    ...layout('/project-list'),
    hidden: true,
    children: [{
      name: 'project-list',
      path: 'project/:id', // 项目
      component: () => import('@/views/pm/project/index'),
      meta: {
        activeMenu: '/project/list'
      }
    }/** , {
      path: 'index', // 展示用
      meta: {
        title: '项目列表',
        icon: 'project',
        disabled: true // 禁止next
      }
    }*/]
  },
  {
    ...layout(),
    hidden: true,
    children: [{
      path: 'search',
      component: () => import('@/views/pm/project/Search'),
      meta: {
        title: '搜索',
        activeMenu: '/project/list'
      }
    }]
  },
  {
    ...layout(),
    children: [{
      path: 'list', // 项目封面列表
      component: () => import('@/views/pm/project/Corver'),
      meta: {
        title: '项目',
        icon: 'project'
      }
    }]
  },
  {
    ...layout(),
    children: [{
      path: 'statistics', // 统计分析
      component: () => import('@/views/pm/statistics/index'),
      meta: {
        title: '任务统计',
        sidebarTitle: '统计',
        icon: 'results-solid'
      }
    }]
  },
  {
    ...layout(),
    children: [{
      path: 'archive', // 归档项目
      component: () => import('@/views/pm/archive/index'),
      meta: {
        title: '归档项目',
        sidebarTitle: '归档',
        icon: 'archive'
      }
    }]
  },
  {
    ...layout('/tag-list'),
    hidden: true,
    children: [{
      name: 'tag-list',
      path: 'tag/:id', // 项目
      component: () => import('@/views/pm/tag/index'),
      hidden: true,
      meta: {
        activeMenu: '/tag-list/index'
      }
    }, {
      path: 'index', // 展示用
      meta: {
        title: '标签',
        icon: 'label',
        disabled: true // 禁止next
      }
    }]
  },
  {
    ...layout(),
    children: [{
      path: 'recycle', // 回收站
      component: () => import('@/views/pm/recycle/index'),
      meta: {
        title: '回收站',
        icon: 'recycle-bin'
      }
    }]
  },
  // ===== P4 外包项目奖金分配 =====
  {
    ...layout('/project', { permissions: ['project'] }),
    children: [{
      path: 'outsource',
      component: () => import('@/views/pm/outsource'),
      meta: { title: '外包项目', sidebarTitle: '外包', icon: 'contract' }
    }]
  },
  // 奖惩和绩效属于项目交付后的管理闭环，入口统一放在“项目与任务”。
  // 接口权限仍沿用原 CRM 权限点，避免扩大可见范围。
  {
    ...layout('/project', { permissions: ['crm', 'reward', 'candidatelist'] }),
    children: [{
      path: 'reward',
      component: () => import('@/views/crm/reward'),
      meta: { title: '奖惩', icon: 'money' }
    }]
  },
  {
    ...layout('/project', { permissions: ['crm', 'performance', 'summarylist'] }),
    children: [{
      path: 'performance',
      component: () => import('@/views/crm/performance'),
      meta: { title: '绩效', icon: 'business-intelligence' }
    }]
  }
]
