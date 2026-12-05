<template>
  <div
    :class="{ 'mobile-layout--form': isQuickPage }"
    class="mobile-layout">
    <div class="mobile-layout__inner">
      <header class="mobile-layout__header">
        <button
          v-if="showBack"
          type="button"
          aria-label="返回"
          class="mobile-layout__back"
          @click="goBack">‹</button>
        <div class="mobile-layout__title">{{ pageTitle }}</div>
        <router-link
          v-if="showQuickLink"
          class="mobile-layout__action"
          to="/m/ledger/quick">记一条</router-link>
      </header>
      <main ref="body" class="mobile-layout__body">
        <keep-alive include="MobileTaskList">
          <router-view />
        </keep-alive>
      </main>
      <nav v-if="showTabbar" class="mobile-layout__tabbar" aria-label="移动导航">
        <router-link v-if="canReadLedger" to="/m/ledger" class="mobile-layout__tab" active-class="is-active">台账</router-link>
        <router-link v-if="canReadTasks" to="/m/task" class="mobile-layout__tab" active-class="is-active">任务</router-link>
        <router-link v-if="canSaveLedger" to="/m/ledger/quick" class="mobile-layout__tab mobile-layout__tab--primary" active-class="is-active">录入</router-link>
        <router-link v-if="desktopPath" :to="desktopPath" class="mobile-layout__tab">桌面版</router-link>
      </nav>
    </div>
  </div>
</template>

<script>
import { mapGetters } from 'vuex'
import { hasLedgerIndexAuth, hasLedgerSaveAuth, hasTaskAuth } from '@/utils/mobileClient'
import { bindMobileViewport } from '@/utils/mobileViewport'

export default {
  name: 'MobileLayout',
  data() {
    return { canReturnToList: false }
  },
  computed: {
    ...mapGetters(['allAuth']),
    canReadLedger() {
      return hasLedgerIndexAuth(this.allAuth)
    },
    canSaveLedger() {
      return hasLedgerSaveAuth(this.allAuth)
    },
    canReadTasks() {
      return hasTaskAuth(this.allAuth)
    },
    isTaskPage() {
      return ['mobile-task-list', 'mobile-task-detail'].includes(this.$route.name)
    },
    pageTitle() {
      return (this.$route.meta && this.$route.meta.title) || '移动工作台'
    },
    showBack() {
      return ['mobile-task-detail', 'mobile-ledger-detail'].includes(this.$route.name) ||
        (this.isQuickPage && (this.canReadLedger || this.canReadTasks))
    },
    showQuickLink() {
      return this.$route.name === 'mobile-ledger-list' && this.canSaveLedger
    },
    isQuickPage() {
      return this.$route.name === 'mobile-ledger-quick'
    },
    showTabbar() {
      return !this.isQuickPage
    },
    desktopPath() {
      if (this.isTaskPage || (!this.canReadLedger && this.canReadTasks)) {
        const query = { desktop: '1' }
        if (this.$route.name === 'mobile-task-detail') query.task_id = this.$route.params.id
        return { path: '/project/workbench', query }
      }
      return this.canReadLedger ? '/crm/ledger?desktop=1' : ''
    }
  },
  watch: {
    $route(to, from) {
      if (to.path === from.path) return
      this.canReturnToList = from.name === 'mobile-ledger-list' ||
        from.name === 'mobile-task-list' ||
        (to.name === 'mobile-task-detail' && from.name === 'mobile-ledger-detail')
      this.$refs.body.scrollTop = 0
    }
  },
  mounted() {
    this.unbindViewport = bindMobileViewport(this.$el)
  },
  beforeDestroy() {
    if (this.unbindViewport) {
      this.unbindViewport()
      this.unbindViewport = null
    }
  },
  methods: {
    goBack() {
      if (this.canReturnToList) {
        this.$router.back()
        return
      }
      const path = this.isTaskPage || !this.canReadLedger ? '/m/task' : '/m/ledger'
      this.$router.replace(path)
    }
  }
}
</script>

<style lang="scss" scoped>
.mobile-layout {
  position: fixed;
  z-index: 1;
  top: var(--mvy, 0px);
  left: var(--mvx, 0px);
  width: 100%;
  max-width: var(--mvw, 100%);
  height: var(--mvh, 100%);
  box-sizing: border-box;
  overflow: hidden;
  padding-top: env(safe-area-inset-top, 0px);
  background: #f3f4f6;
  font-size: 16px;
}

.mobile-layout__inner {
  position: relative;
  display: flex;
  flex-direction: column;
  box-sizing: border-box;
  height: 100%;
  min-width: 0;
  margin-left: max(12px, env(safe-area-inset-left, 0px));
  margin-right: max(12px, env(safe-area-inset-right, 0px));
  overflow: hidden;
}

.mobile-layout__header {
  flex: 0 0 auto;
  z-index: 20;
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
  min-height: 48px;
  box-sizing: border-box;
  background: #fff;
  border-bottom: 1px solid #e8eaed;
}

.mobile-layout__back {
  flex-shrink: 0;
  border: none;
  background: transparent;
  font-size: 28px;
  line-height: 1;
  color: #303133;
  padding: 0 4px;
}

.mobile-layout__title {
  flex: 1 1 auto;
  min-width: 0;
  font-size: 16px;
  font-weight: 600;
  color: #303133;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.mobile-layout__action {
  flex-shrink: 0;
  font-size: 14px;
  color: #409eff;
  text-decoration: none;
  white-space: nowrap;
}

.mobile-layout__body {
  flex: 1 1 auto;
  min-width: 0;
  min-height: 0;
  box-sizing: border-box;
  padding-top: 10px;
  padding-bottom: 16px;
  overflow-x: hidden;
  overflow-y: auto;
  -webkit-overflow-scrolling: touch;
  overscroll-behavior: contain;
  touch-action: pan-y;
}

.mobile-layout--form .mobile-layout__body {
  display: flex;
  flex-direction: column;
  padding-top: 10px;
  padding-bottom: 0;
  overflow: hidden;
}

.mobile-layout__tabbar {
  flex: 0 0 auto;
  z-index: 30;
  display: flex;
  align-items: stretch;
  box-sizing: border-box;
  min-height: 48px;
  padding-bottom: env(safe-area-inset-bottom, 0px);
  background: #fff;
  border-top: 1px solid #e8eaed;
  box-shadow: 0 -2px 8px rgba(15, 23, 42, 0.04);
}

.mobile-layout__tab {
  flex: 1 1 0%;
  min-width: 0;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 8px 4px;
  font-size: 14px;
  line-height: 1.2;
  color: #606266;
  text-decoration: none;
  text-align: center;
  white-space: nowrap;
}

.mobile-layout__tab.is-active {
  color: #409eff;
  font-weight: 600;
}

.mobile-layout__tab--primary {
  color: #409eff;
}

.mobile-layout.is-short-viewport .mobile-layout__body {
  display: block;
  overflow-y: auto;
}
</style>
