<template>
  <div class="mobile-task">
    <form class="task-filters" @submit.prevent="loadTasks">
      <label>
        <span>搜索任务</span>
        <input v-model.trim="filters.search" type="search" placeholder="任务名称或描述">
      </label>
      <label>
        <span>范围</span>
        <select v-model="filters.scope">
          <option value="assigned">我负责+参与</option>
          <option value="related">全部相关</option>
          <option value="responsible">我负责的</option>
          <option value="participated">我参与的</option>
          <option value="created">我创建的</option>
          <option value="pending_acceptance">待我验收</option>
          <option v-if="canViewAllTasks" value="all">全部任务</option>
        </select>
      </label>
      <label>
        <span>状态</span>
        <select v-model="filters.status">
          <option value="">全部未完成</option>
          <option v-for="item in statuses" :key="item.value" :value="item.value">{{ item.label }}</option>
        </select>
      </label>
      <label>
        <span>截止时间</span>
        <select v-model="filters.time_type">
          <option value="">不限</option>
          <option value="today">今天</option>
          <option value="tomorrow">明天</option>
          <option value="week">本周</option>
          <option value="month">本月</option>
          <option value="overdue">已逾期</option>
          <option value="nodeadline">未设置截止</option>
        </select>
      </label>
      <el-button native-type="submit" type="primary">查询</el-button>
    </form>

    <p v-if="loading" class="task-feedback" role="status">正在加载任务…</p>
    <p v-else-if="loadError" class="task-feedback" role="alert">{{ loadError }}</p>
    <p v-else-if="!taskCount" class="task-feedback" role="status">没有符合条件的任务</p>
    <section v-for="group in visibleGroups" :key="group.is_top" class="task-group">
      <h2>{{ group.title }}（{{ group.list.length }}）</h2>
      <router-link
        v-for="task in group.list"
        :key="task.task_id"
        :to="{ name: 'mobile-task-detail', params: { id: task.task_id } }"
        class="task-card">
        <strong>{{ task.name || '未命名任务' }}</strong>
        <el-tag :type="Number(task.status) === 5 ? 'success' : 'info'" size="mini">{{ taskStatus(task) }}</el-tag>
        <span v-if="task.work_name">{{ task.work_name }}</span>
        <span>负责人 {{ task.main_user_name || '未分配' }}</span>
        <span>截止时间 {{ taskDueDate(task.stop_time) }}</span>
      </router-link>
    </section>
  </div>
</template>

<script>
import { workTaskMyTaskAPI } from '@/api/pm/task'
import { TASK_STATUSES, taskStatus, taskDueDate } from './taskDisplay'

export default {
  name: 'MobileTaskList',
  data() {
    return {
      filters: { search: '', scope: 'assigned', status: '', time_type: '' },
      statuses: TASK_STATUSES,
      groups: [],
      canViewAllTasks: false,
      loading: false,
      loadError: '',
      requestId: 0
    }
  },
  computed: {
    visibleGroups() {
      return this.groups.filter(group => group.list && group.list.length)
    },
    taskCount() {
      return this.visibleGroups.reduce((count, group) => count + group.list.length, 0)
    }
  },
  created() {
    this.loadTasks()
  },
  methods: {
    taskStatus,
    taskDueDate,
    async loadTasks() {
      const requestId = ++this.requestId
      this.loading = true
      this.loadError = ''
      this.groups = []
      try {
        const { data } = await workTaskMyTaskAPI({ ...this.filters, sort_field: 3 })
        if (requestId !== this.requestId) return
        this.groups = Array.isArray(data) ? data : []
        const meta = this.groups[0]
        this.canViewAllTasks = !!meta &&
          Number(meta.can_view_all_tasks === undefined ? meta.is_admin : meta.can_view_all_tasks) === 1
      } catch (err) {
        if (requestId === this.requestId) this.loadError = err.error || err.msg || '任务加载失败，请重新查询'
      } finally {
        if (requestId === this.requestId) this.loading = false
      }
    }
  }
}
</script>

<style lang="scss" scoped>
.task-filters,
.task-card {
  display: grid;
  gap: 8px;
  padding: 12px;
  border-radius: 8px;
  background: #fff;
}

.task-filters label {
  display: grid;
  gap: 4px;
  min-width: 0;
  font-size: 14px;
  color: #303133;
}

.task-filters input,
.task-filters select {
  width: 100%;
  min-width: 0;
  min-height: 44px;
  padding: 6px 10px;
  border: 1px solid #dcdfe6;
  border-radius: 4px;
  background: #fff;
  color: #303133;
  font: inherit;
  font-size: 16px;
}

.task-group h2,
.task-feedback {
  margin: 16px 0 8px;
  color: #606266;
  font-size: 14px;
}

.task-card {
  margin-bottom: 8px;
  align-items: start;
  justify-items: start;
  overflow-wrap: anywhere;
  color: #606266;
  font-size: 14px;
}

.task-card strong {
  color: #303133;
  font-size: 16px;
}
</style>
