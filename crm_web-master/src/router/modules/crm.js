/** 客户管理路由 */
import Layout from '@/views/layout/CrmLayout'

const layout = function(meta = {}) {
  return {
    path: '/crm',
    component: Layout,
    meta: {
      requiresAuth: true,
      ...meta
    }
  }
}

export default [
  {
    ...layout({
      permissions: ['crm']
    }),
    hidden: true,
    children: [{
      path: 'workbench', // 仪表盘
      component: () => import('@/views/crm/workbench'),
      meta: {
        title: '仪表盘',
        icon: 'board'
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm']
    }),
    children: [{
      path: 'follow',
      component: () => import('@/views/workLog/FollowIndex'),
      meta: {
        title: '跟进记录',
        sidebarTitle: '跟进',
        icon: 'message',
        requiresAuth: true,
        permissions: ['crm', 'followRecord', 'read']
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm']
    }),
    children: [{
      path: 'message', // 待办事项
      component: () => import('@/views/crm/message'),
      meta: {
        title: '待办事项',
        sidebarTitle: '待办',
        icon: 'message',
        num: 0
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm', 'leads']
    }),
    children: [{
      path: 'leads', // 线索列表
      component: () => import('@/views/crm/leads/AllIndex'),
      meta: {
        title: '线索',
        icon: 'leads'
      }
    }]
  },
  {
    ...layout({
      // permissions: ['crm', 'customer']
      permissionList: [['crm', 'customer'], ['crm', 'pool'], ['crm', 'customer', 'nearbyCustomer']]
    }),
    children: [{
      path: 'customer', // 客户列表
      component: () => import('@/views/crm/customer/AllIndex'),
      meta: {
        title: '客户',
        icon: 'customer'
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm', 'contacts']
    }),
    children: [{
      path: 'contacts', // 联系人
      component: () => import('@/views/crm/contacts/index'),
      meta: {
        title: '联系人',
        icon: 'contacts'
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm', 'business']
    }),
    children: [{
      path: 'business', // 商机列表
      component: () => import('@/views/crm/business'),
      meta: {
        title: '商机',
        icon: 'business'
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm', 'contract']
    }),
    children: [{
      path: 'contract', // 合同列表
      component: () => import('@/views/crm/contract'),
      meta: {
        title: '合同',
        icon: 'contract'
      }
    }]
  },
  {
    ...layout({
      permissionList: [
        ['crm', 'receivables', 'index'],
        ['finance', 'record', 'index']
      ]
    }),
    hidden: true,
    children: [{
      path: 'receivables', // 回款列表
      component: () => import('@/views/crm/receivables'),
      meta: {
        title: '回款',
        icon: 'receivables',
        requiresAuth: true,
        permissionList: [
          ['crm', 'receivables', 'index'],
          ['finance', 'record', 'index']
        ]
      }
    }]
  },
  {
    ...layout({
      permissions: ['ledger', 'ledger', 'index']
    }),
    hidden: true,
    children: [{
      path: 'ledger',
      component: () => import('@/views/crm/ledger'),
      meta: {
        title: '台账',
        activeMenu: '/project/ledger'
      }
    }]
  },
  {
    ...layout({
      permissionList: [
        ['finance', 'type', 'index'],
        ['finance', 'record', 'index'],
        ['finance', 'plan', 'index']
      ]
    }),
    children: [{
      path: 'finance',
      component: () => import('@/views/finance/RecordPage'),
      meta: {
        title: '收支',
        icon: 'money',
        permissionList: [
          ['finance', 'type', 'index'],
          ['finance', 'record', 'index'],
          ['finance', 'plan', 'index']
        ]
      }
    },
    {
      path: 'finance/type',
      hidden: true,
      component: () => import('@/views/finance/TypePage'),
      meta: {
        title: '收支类型',
        activeMenu: '/crm/finance',
        permissionList: [
          ['finance', 'type', 'index']
        ]
      }
    }]
  },
  {
    path: '/finance',
    redirect: '/crm/finance',
    hidden: true
  },
  {
    name: 'print',
    path: '/print', // 打印
    hidden: true,
    component: () => import('@/views/crm/components/Print'),
    meta: {
      permissionList: [['crm', 'receivables', 'print'], ['crm', 'contract', 'print'], ['crm', 'business', 'print']],
      title: '打印',
      icon: 'print'
    }
  },
  {
    ...layout({
      permissions: ['crm', 'invoice']
    }),
    children: [{
      path: 'invoice', // 发票列表
      component: () => import('@/views/crm/invoice'),
      meta: {
        title: '发票',
        icon: 'invoice'
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm', 'visit']
    }),
    children: [{
      path: 'visit', // 回访列表
      component: () => import('@/views/crm/visit'),
      meta: {
        title: '回访',
        icon: 'house'
      }
    }]
  },
  {
    ...layout({
      permissions: ['crm', 'product']
    }),
    children: [{
      path: 'product', // 产品列表
      component: () => import('@/views/crm/product'),
      meta: {
        title: '产品',
        icon: 'product'
      }
    }]
  }
  // ===== P2 原始数据池已合并至正式线索 /crm/leads（不重复维护）=====
  // P3 行业机会已合并至正式商机 /crm/business（不重复维护）=====
]

