import router from './router'
import store from './store'
import NProgress from 'nprogress' // Progress 进度条
import 'nprogress/nprogress.css' // Progress 进度条样式
import {
  Message
} from 'element-ui'
import {
  getAuth
} from '@/utils/auth' // 验权
import { hasTaskAuth, isMobileClient } from '@/utils/mobileClient'

let loadAsyncRouter = false
const whiteList = ['/login', '/welcome'] // 不重定向白名单
router.beforeEach((to, from, next) => {
  if (to.meta.disabled) {
    next(false)
    return
  }
  NProgress.start()
  if (to.name === 'notification-preview') {
    next()
    return
  }
  /** 请求头包含授权信息 并且 页面必须授权 直接进入 */
  if (getAuth()) {
    if (whiteList.includes(to.path)) {
      next({
        path: '/'
      })
      NProgress.done()
    } else {
      if (!loadAsyncRouter) { // 判断当前用户是否获取权限
        loadAsyncRouter = true
        if (store.getters.allAuth) {
          store.dispatch('GenerateRoutes', store.getters.allAuth).then(() => { // 根据auths权限生成可访问的路由表
            router.addRoutes(store.getters.addRouters) // 动态添加可访问路由表
            if (to.path === '/404') {
              next({
                path: to.redirectedFrom || '/',
                replace: true
              })
            } else {
              next({
                ...to,
                replace: true
              })
            }
          })
        } else {
          store.dispatch('getAuth').then(auths => { // 拉取user_info
            store.dispatch('GenerateRoutes', auths).then(() => { // 根据auths权限生成可访问的路由表
              router.addRoutes(store.getters.addRouters) // 动态添加可访问路由表
              if (to.path === '/404') {
                next({
                  path: to.redirectedFrom || '/',
                  replace: true
                })
              } else {
                next({
                  ...to,
                  replace: true
                })
              }
            })
          }).catch((err) => {
            loadAsyncRouter = false
            store.dispatch('LogOut').then(() => {
              Message.error(err.msg || '获取用户信息失败')
              next({
                path: '/'
              })
            })
          })
        }
      } else {
        const canViewTasks = hasTaskAuth(store.getters.allAuth)
        if ((to.name === 'mobile-task-list' || to.name === 'mobile-task-detail') && !canViewTasks) {
          next({ path: '/404', replace: true })
          return
        }
        const taskId = to.query.task_id
        if (canViewTasks && to.path === '/project/workbench' && to.query.desktop !== '1' &&
            typeof taskId === 'string' && /^[1-9]\d*$/.test(taskId) && isMobileClient()) {
          next({ name: 'mobile-task-detail', params: { id: taskId }, replace: true })
          return
        }
        next()
      }
    }
  } else {
    if (whiteList.indexOf(to.path) !== -1) {
      next()
    } else {
      next({ path: '/login', query: { redirect: to.redirectedFrom || to.fullPath }})
      NProgress.done()
    }
  }
})

router.afterEach(() => {
  NProgress.done() // 结束Progress
})

router.onError((error) => {
  const pattern = /Loading chunk (\d)+ failed/g
  const isChunkLoadFailed = error.message.match(pattern)
  const targetPath = router.history.pending.fullPath
  if (isChunkLoadFailed) {
    router.replace(targetPath)
  }
})
