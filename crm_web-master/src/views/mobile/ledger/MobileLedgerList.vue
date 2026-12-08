<template>
  <div class="mobile-ledger-list">
    <!-- 状态快捷项：单行横向滚动 -->
    <div class="status-chips-wrap">
      <div class="status-chips">
        <button
          v-for="item in statusFilters"
          :key="item.value"
          :class="{ 'is-active': filters.status === item.value }"
          type="button"
          class="status-chip"
          @click="setStatus(item.value)">
          {{ item.label }}
        </button>
      </div>
      <button
        :class="{ 'is-active': advancedFilterCount > 0 }"
        type="button"
        class="status-chip filter-entry"
        @click="drawerOpen = true">
        筛选<span v-if="advancedFilterCount">({{ advancedFilterCount }})</span>
      </button>
    </div>

    <el-input
      v-model.trim="filters.keyword"
      clearable
      placeholder="搜索标题/内容/反馈人"
      class="mobile-search-input"
      @keyup.enter.native="reload"
      @clear="reload" />

    <!-- 首屏骨架 -->
    <div v-if="loading && list.length === 0" class="skeleton-list">
      <div v-for="n in 4" :key="'sk'+n" class="skeleton-card">
        <div class="skeleton-line skeleton-line--short" />
        <div class="skeleton-line" />
        <div class="skeleton-line skeleton-line--thin" />
      </div>
    </div>

    <!-- 加载失败 -->
    <div v-else-if="loadError && list.length === 0" class="state-tip">
      <p>加载失败，请检查网络后重试</p>
      <el-button size="small" type="primary" @click="reload">重新加载</el-button>
    </div>

    <!-- 空结果 -->
    <div v-else-if="!loading && list.length === 0" class="state-tip">
      <p>{{ hasAnyFilter ? '没有符合条件的台账记录' : '暂无台账记录' }}</p>
    </div>

    <template v-else>
      <article
        v-for="item in list"
        :key="item.ledger_id || item.id"
        class="ledger-card"
        @click="openDetail(item)">
        <!-- 首行：分类 / 状态 / 逾期 / 待发布 -->
        <div class="ledger-card__row1">
          <span class="ledger-card__category">{{ item.category || '未分类' }}</span>
          <span
            v-if="item.status"
            :class="[statusTagClass(item.status), statusBadgeClass(item.status)]"
            class="ledger-card__status">
            {{ item.status }}
          </span>
          <span v-if="isStale(item)" class="ledger-card__stale">久未处理</span>
          <template v-if="Number(item.task_id) > 0">
            <router-link
              v-if="canReadTasks"
              :to="{ name: 'mobile-task-detail', params: { id: item.task_id } }"
              class="ledger-card__task-flag"
              @click.native.stop>
              <i class="el-icon-connection" />查看任务
            </router-link>
            <span v-else class="ledger-card__task-flag"><i class="el-icon-connection" />已转任务</span>
          </template>
        </div>
        <!-- 主体：标题 + 摘要 -->
        <div class="ledger-card__title">{{ item.title || '未命名' }}</div>
        <div v-if="summaryText(item)" class="ledger-card__desc">{{ summaryText(item) }}</div>
        <!-- 关系与进度 -->
        <div class="ledger-card__meta">
          <span class="meta-obj">
            <i class="el-icon-office-building" />{{ item.customer_name || '无客户' }}
            <template v-if="contractLabel(item)"> · {{ contractLabel(item) }}</template>
          </span>
        </div>
        <div class="ledger-card__meta">
          处理人：{{ item.handler_user_name || '-' }} · 反馈人：{{ item.feedback_user || '-' }}
        </div>
        <div class="ledger-card__row3">
          <span class="meta-time">{{ formatLedgerDate(item.feedback_time || item.register_time) }}</span>
          <span v-if="Number(item.record_count) > 0" class="meta-count">
            <i class="el-icon-chat-line-round" />{{ item.record_count }} 条记录
          </span>
        </div>
      </article>

      <div v-if="loadError && list.length > 0" class="state-tip state-tip--retry">
        <p>加载更多失败</p>
        <el-button size="small" @click="loadMore">重试</el-button>
      </div>

      <div v-if="total <= list.length && list.length > 0" class="list-end">已显示全部 {{ list.length }} 条</div>
      <div v-if="total > list.length" class="load-more">
        <el-button :loading="loadingMore" size="small" @click="loadMore">加载更多（{{ list.length }}/{{ total }}）</el-button>
      </div>
    </template>

    <!-- 返回顶部 -->
    <transition name="fade">
      <button
        v-if="showBackTop"
        type="button"
        class="back-top"
        aria-label="返回顶部"
        @click="backToTop">
        <i class="el-icon-top" />
      </button>
    </transition>

    <!-- 筛选抽屉 -->
    <el-drawer
      :visible.sync="drawerOpen"
      direction="btt"
      size="70%"
      title="筛选"
      custom-class="ledger-filter-drawer"
      @opened="loadUsers">
      <div class="drawer-body">
        <div class="filter-field">
          <label class="filter-label">问题分类</label>
          <el-select v-model="filters.category" placeholder="全部分类" clearable size="small" class="filter-control">
            <el-option v-for="c in categoryOptions" :key="c" :label="c" :value="c" />
          </el-select>
        </div>
        <div class="filter-field">
          <label class="filter-label">客户</label>
          <el-select
            v-model="filters.customer_id"
            :remote-method="searchCustomers"
            :loading="customerLoading"
            placeholder="全部客户"
            clearable
            filterable
            remote
            size="small"
            class="filter-control">
            <el-option v-for="c in customerOptions" :key="c.customer_id" :label="c.customer_name" :value="c.customer_id" />
          </el-select>
        </div>
        <div class="filter-field">
          <label class="filter-label">登记人</label>
          <el-select v-model="filters.register_user_id" placeholder="全部登记人" clearable filterable size="small" class="filter-control">
            <el-option v-for="u in userOptions" :key="u.id" :label="u.realname" :value="u.id" />
          </el-select>
        </div>
        <div class="filter-field">
          <label class="filter-label">处理人</label>
          <el-select
            v-model="filters.handler_user_id"
            placeholder="全部处理人"
            clearable
            filterable
            size="small"
            class="filter-control">
            <el-option v-for="u in userOptions" :key="u.id" :label="u.realname" :value="u.id" />
          </el-select>
        </div>
        <div class="filter-field">
          <label class="filter-label">反馈时间</label>
          <div class="date-range">
            <el-date-picker
              v-model="filters.start_date"
              type="date"
              value-format="yyyy-MM-dd"
              placeholder="开始日期"
              size="small"
              class="date-input" />
            <span class="date-sep">至</span>
            <el-date-picker
              v-model="filters.end_date"
              type="date"
              value-format="yyyy-MM-dd"
              placeholder="结束日期"
              size="small"
              class="date-input" />
          </div>
        </div>
        <div class="drawer-actions">
          <el-button size="small" @click="resetAdvanced">重置</el-button>
          <el-button size="small" type="primary" @click="applyAdvanced">确定</el-button>
        </div>
      </div>
    </el-drawer>
  </div>
</template>

<script>
import { mapGetters } from 'vuex'
import { hasTaskAuth } from '@/utils/mobileClient'
import { ledgerIndexAPI, ledgerCustomerListAPI } from '@/api/ledger/ledger'
import { userListAPI } from '@/api/common'
import { ledgerCategoryListAPI } from '@/api/admin/other'
import {
  formatLedgerDate,
  statusTagType,
  statusTagClass,
  LEDGER_STATUS_OPTIONS
} from '@/utils/ledgerFormat'

const STALE_DAYS = 7
const CLOSED_STATUSES = ['已完成', '已关闭']

export default {
  name: 'MobileLedgerList',
  data() {
    return {
      loading: false,
      loadingMore: false,
      loadError: false,
      list: [],
      page: 1,
      limit: 20,
      total: 0,
      // 请求序号：只有最后一次请求可更新列表，防止旧响应回跳
      reqSeq: 0,
      filters: {
        status: '',
        keyword: '',
        category: '',
        customer_id: '',
        handler_user_id: '',
        register_user_id: '',
        start_date: '',
        end_date: ''
      },
      drawerOpen: false,
      categoryOptions: [],
      customerOptions: [],
      customerLoading: false,
      userOptions: [],
      showBackTop: false,
      statusFilters: [
        { label: '全部', value: '' },
        ...LEDGER_STATUS_OPTIONS.map(item => ({ label: item, value: item }))
      ]
    }
  },
  computed: {
    ...mapGetters(['allAuth']),
    canReadTasks() {
      return hasTaskAuth(this.allAuth)
    },
    advancedFilterCount() {
      var f = this.filters
      var c = 0
      if (f.category) c++
      if (f.customer_id) c++
      if (f.handler_user_id) c++
      if (f.register_user_id) c++
      if (f.start_date) c++
      if (f.end_date) c++
      return c
    },
    hasAnyFilter() {
      var f = this.filters
      return !!(f.status || f.keyword || this.advancedFilterCount)
    }
  },
  created() {
    this.reload()
    this.loadCategories()
    this.searchCustomers('')
  },
  mounted() {
    this.scrollBody = this.$el.closest('.mobile-layout__body')
    if (this.scrollBody) this.scrollBody.addEventListener('scroll', this.onScroll, { passive: true })
  },
  beforeDestroy() {
    if (this.scrollBody) this.scrollBody.removeEventListener('scroll', this.onScroll)
  },
  methods: {
    formatLedgerDate,
    statusTagType,
    statusTagClass,
    statusBadgeClass(status) {
      const type = statusTagType(status)
      return type ? `status-badge--${type}` : 'status-badge--default'
    },
    onScroll() {
      this.showBackTop = this.scrollBody.scrollTop > 400
    },
    backToTop() {
      this.scrollBody.scrollTop = 0
    },
    /** 问题描述摘要：清洗 HTML，最多两行由 CSS 控制 */
    summaryText(item) {
      var raw = item.description || item.completed_reply || ''
      if (!raw) return ''
      var text = String(raw)
        .replace(/<style[\s\S]*?<\/style>/gi, '')
        .replace(/<script[\s\S]*?<\/script>/gi, '')
        .replace(/<[^>]+>/g, '')
        .replace(/&nbsp;/g, ' ')
        .replace(/&amp;/g, '&')
        .replace(/&lt;/g, '<')
        .replace(/&gt;/g, '>')
        .replace(/\s+/g, ' ')
        .trim()
      return text.length > 80 ? text.slice(0, 80) + '…' : text
    },
    contractLabel(item) {
      return item.contract_name || item.contract_num || ''
    },
    /** 未完成且反馈超过 STALE_DAYS 天视为久未处理 */
    isStale(item) {
      if (!item.feedback_time && !item.register_time) return false
      if (CLOSED_STATUSES.indexOf(item.status) !== -1) return false
      var t = Date.parse((item.feedback_time || item.register_time).replace(/-/g, '/'))
      if (isNaN(t)) return false
      return Date.now() - t > STALE_DAYS * 86400000
    },
    setStatus(status) {
      if (this.filters.status === status) return
      this.filters.status = status
      this.reload()
    },
    loadCategories() {
      ledgerCategoryListAPI()
        .then(res => {
          this.categoryOptions = (res.data || []).filter(function(c) {
            return c && String(c).trim() !== ''
          })
        })
        .catch(() => {})
    },
    searchCustomers(keyword) {
      this.customerLoading = true
      ledgerCustomerListAPI({ keyword: keyword || '' })
        .then(res => {
          this.customerOptions = res.data || []
        })
        .catch(() => {})
        .finally(() => {
          this.customerLoading = false
        })
    },
    loadUsers() {
      if (this.userOptions.length) return
      userListAPI({ page: 1, limit: 200, status: 1 })
        .then(res => {
          var data = res.data || {}
          this.userOptions = Array.isArray(data) ? data : (data.list || data.userList || [])
        })
        .catch(() => {})
    },
    applyAdvanced() {
      this.drawerOpen = false
      this.reload()
    },
    resetAdvanced() {
      this.filters.category = ''
      this.filters.customer_id = ''
      this.filters.handler_user_id = ''
      this.filters.register_user_id = ''
      this.filters.start_date = ''
      this.filters.end_date = ''
    },
    reload() {
      this.page = 1
      // 放弃在途的加载更多请求，复位其 loading 标志，避免竞态后卡住
      this.loadingMore = false
      this.fetchList(false)
    },
    /** 成功后才提交页码：失败可原页重试，不会跳页 */
    loadMore() {
      if (this.loading || this.loadingMore) return
      this.fetchList(true)
    },
    fetchList(append) {
      var nextPage = append ? this.page + 1 : 1
      var seq = ++this.reqSeq
      var loadingKey = append ? 'loadingMore' : 'loading'
      this[loadingKey] = true
      if (!append) this.loadError = false
      ledgerIndexAPI({
        page: nextPage,
        limit: this.limit,
        status: this.filters.status,
        keyword: this.filters.keyword,
        category: this.filters.category,
        customer_id: this.filters.customer_id || '',
        handler_user_id: this.filters.handler_user_id || '',
        register_user_id: this.filters.register_user_id || '',
        start_date: this.filters.start_date || '',
        end_date: this.filters.end_date || ''
      }).then(res => {
        if (seq !== this.reqSeq) return
        const data = res.data || {}
        const rows = data.list || []
        this.total = Number(data.dataCount || 0)
        if (append) {
          // 按 ledger_id 去重，避免分页边界重复
          var seen = {}
          var merged = []
          this.list.forEach(function(item) {
            seen[item.ledger_id || item.id] = true
            merged.push(item)
          })
          rows.forEach(function(item) {
            var key = item.ledger_id || item.id
            if (!seen[key]) {
              seen[key] = true
              merged.push(item)
            }
          })
          this.list = merged
          this.page = nextPage
        } else {
          this.list = rows
          this.page = 1
        }
      }).catch(() => {
        if (seq !== this.reqSeq) return
        this.loadError = true
        // 重新加载失败时清空旧筛选结果，不展示过期数据
        if (!append) {
          this.list = []
          this.total = 0
        }
      }).finally(() => {
        // 仅最新请求清理共享 loading 标志：旧请求提前清理会解除新请求的加载状态、允许重复触发
        if (seq === this.reqSeq) this[loadingKey] = false
      })
    },
    openDetail(item) {
      const id = item.ledger_id || item.id
      if (!id) return
      this.$router.push(`/m/ledger/${id}`)
    }
  }
}
</script>

<style lang="scss" scoped>
.mobile-ledger-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
  max-width: 100%;
  box-sizing: border-box;
  padding-bottom: 20px;
}

.mobile-ledger-list ::v-deep .mobile-search-input {
  display: block;
  max-width: 100%;
}

.mobile-ledger-list ::v-deep .mobile-search-input .el-input__inner {
  max-width: 100%;
  box-sizing: border-box;
  font-size: 16px;
  min-height: 44px;
}

/* ===== 状态快捷项：单行横向滚动 ===== */
.status-chips-wrap {
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: 100%;
  box-sizing: border-box;
}

.status-chips {
  display: flex;
  flex-wrap: nowrap;
  gap: 8px;
  overflow-x: auto;
  -webkit-overflow-scrolling: touch;
  flex: 1;
  min-width: 0;
  padding-bottom: 2px;

  &::-webkit-scrollbar {
    display: none;
  }
}

.status-chip {
  border: 1px solid #dcdfe6;
  background: #fff;
  border-radius: 16px;
  padding: 8px 14px;
  font-size: 14px;
  color: #606266;
  white-space: nowrap;
  flex-shrink: 0;
  min-height: 36px;
  box-sizing: border-box;
  cursor: pointer;
}

.status-chip.is-active {
  border-color: #409eff;
  color: #409eff;
  background: #ecf5ff;
}

.filter-entry {
  flex-shrink: 0;
}

/* ===== 骨架屏 ===== */
.skeleton-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.skeleton-card {
  background: #fff;
  border-radius: 10px;
  padding: 14px 12px;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.skeleton-line {
  height: 14px;
  border-radius: 4px;
  background: linear-gradient(90deg, #f2f3f5 25%, #e9ebee 50%, #f2f3f5 75%);
  background-size: 200% 100%;
  animation: skeleton-loading 1.2s ease-in-out infinite;

  &--short {
    width: 40%;
  }

  &--thin {
    width: 70%;
    height: 10px;
  }
}

@keyframes skeleton-loading {
  0% { background-position: 200% 0; }
  100% { background-position: -200% 0; }
}

/* ===== 状态块 ===== */
.state-tip {
  text-align: center;
  color: #909399;
  padding: 28px 12px;
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 12px;
  font-size: 14px;

  p {
    margin: 0;
  }
}

.list-end {
  text-align: center;
  color: #c0c4cc;
  font-size: 13px;
  padding: 12px 0;
}

.load-more {
  text-align: center;
  padding: 8px 0;

  ::v-deep .el-button {
    min-height: 40px;
  }
}

/* ===== 卡片：三层结构 ===== */
.ledger-card {
  background: #fff;
  border-radius: 10px;
  padding: 12px;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.06);
  max-width: 100%;
  min-width: 0;
  box-sizing: border-box;
  cursor: pointer;
}

.ledger-card__row1 {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  margin-bottom: 8px;
  min-width: 0;
}

.ledger-card__category {
  display: inline-block;
  padding: 2px 8px;
  border-radius: 4px;
  background: #ecf5ff;
  color: #409eff;
  font-size: 12px;
  line-height: 1.5;
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ledger-card__status {
  display: inline-block;
  flex-shrink: 0;
  padding: 2px 8px;
  border-radius: 4px;
  border: 1px solid transparent;
  font-size: 12px;
  line-height: 1.5;
  white-space: nowrap;
}

.ledger-card__stale {
  display: inline-block;
  padding: 2px 8px;
  border-radius: 4px;
  background: #fef0f0;
  border: 1px solid #fde2e2;
  color: #f56c6c;
  font-size: 12px;
  line-height: 1.5;
  white-space: nowrap;
}

.ledger-card__task-flag {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 2px 8px;
  border-radius: 4px;
  background: #f0f9eb;
  border: 1px solid #e1f3d8;
  color: #67c23a;
  font-size: 12px;
  line-height: 1.5;
  white-space: nowrap;
}

.ledger-card__title {
  width: 100%;
  font-size: 16px;
  font-weight: 600;
  color: #303133;
  line-height: 1.4;
  word-break: break-word;
  overflow-wrap: anywhere;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-bottom: 4px;
}

.ledger-card__desc {
  font-size: 13px;
  color: #606266;
  line-height: 1.5;
  word-break: break-word;
  overflow-wrap: anywhere;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
  margin-bottom: 6px;
}

.ledger-card__meta {
  font-size: 13px;
  color: #909399;
  line-height: 1.6;
  max-width: 100%;
  word-break: break-word;
  overflow-wrap: anywhere;

  .meta-obj {
    display: block;
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
  }
}

.ledger-card__row3 {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-top: 6px;
  font-size: 12px;
  color: #c0c4cc;

  .meta-count {
    display: inline-flex;
    align-items: center;
    gap: 2px;
    flex-shrink: 0;
    color: #909399;
  }
}

/* ===== 状态色 ===== */
.status-badge--success {
  color: #67c23a;
  background: #f0f9eb;
  border-color: #e1f3d8;
}

.status-badge--warning {
  color: #e6a23c;
  background: #fdf6ec;
  border-color: #faecd8;
}

.status-badge--info {
  color: #909399;
  background: #f4f4f5;
  border-color: #e9e9eb;
}

.status-badge--danger {
  color: #f56c6c;
  background: #fef0f0;
  border-color: #fde2e2;
}

.status-badge--default {
  color: #606266;
  background: #fff;
  border-color: #dcdfe6;
}

.ledger-card__status.status-tag-release {
  color: #8e44ad;
  background-color: #f4ecf7;
  border-color: #e8daef;
}

.ledger-card__status.status-tag-closed {
  color: #909399;
  background-color: #f4f4f5;
  border-color: #e9e9eb;
}

/* ===== 返回顶部 ===== */
.back-top {
  position: fixed;
  right: 16px;
  bottom: 80px;
  width: 44px;
  height: 44px;
  border-radius: 50%;
  border: 1px solid #dcdfe6;
  background: #fff;
  color: #606266;
  box-shadow: 0 2px 8px rgba(0, 0, 0, 0.12);
  font-size: 18px;
  z-index: 20;
  cursor: pointer;
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity 0.2s;
}

.fade-enter,
.fade-leave-to {
  opacity: 0;
}

/* ===== 筛选抽屉 ===== */
.drawer-body {
  padding: 0 16px 16px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.filter-field {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.filter-label {
  font-size: 13px;
  color: #606266;
}

.filter-control {
  width: 100%;

  ::v-deep .el-input__inner {
    min-height: 40px;
    font-size: 14px;
  }
}

.date-range {
  display: flex;
  align-items: center;
  gap: 8px;
  max-width: 100%;

  .date-input {
    flex: 1;
    min-width: 0;

    ::v-deep .el-input__inner {
      min-height: 40px;
      font-size: 13px;
      padding-left: 8px;
    }
  }

  .date-sep {
    flex-shrink: 0;
    color: #909399;
    font-size: 13px;
  }
}

.drawer-actions {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  padding-top: 6px;

  ::v-deep .el-button {
    min-height: 40px;
  }
}
</style>
