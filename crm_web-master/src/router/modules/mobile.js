/** Mobile routes (H5) */
const mobileRouter = {
  path: '/m',
  component: () => import('@/views/mobile/Layout'),
  hidden: true,
  meta: {
    title: '移动工作台',
    requiresAuth: true
  },
  children: [
    {
      path: 'task',
      name: 'mobile-task-list',
      component: () => import('@/views/mobile/task/MobileTaskList'),
      meta: {
        title: '我的任务',
        requiresAuth: true,
        permissions: ['project']
      }
    },
    {
      path: 'task/:id',
      name: 'mobile-task-detail',
      component: () => import('@/views/mobile/task/MobileTaskDetail'),
      meta: {
        title: '任务详情',
        requiresAuth: true,
        permissions: ['project']
      }
    },
    {
      path: 'ledger',
      name: 'mobile-ledger-list',
      component: () => import('@/views/mobile/ledger/MobileLedgerList'),
      meta: {
        title: '台账列表',
        requiresAuth: true,
        permissions: ['ledger', 'ledger', 'index']
      }
    },
    {
      path: 'ledger/quick',
      name: 'mobile-ledger-quick',
      component: () => import('@/views/mobile/ledger/MobileLedgerQuick'),
      meta: {
        title: '记台账',
        requiresAuth: true,
        permissions: ['ledger', 'ledger', 'save']
      }
    },
    {
      path: 'ledger/:id',
      name: 'mobile-ledger-detail',
      component: () => import('@/views/mobile/ledger/MobileLedgerDetail'),
      meta: {
        title: '台账详情',
        requiresAuth: true,
        permissions: ['ledger', 'ledger', 'index']
      }
    }
  ]
}

export default mobileRouter
