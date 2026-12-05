<template>
  <div class="mobile-task-detail">
    <p v-if="loading" role="status">正在加载任务…</p>
    <div v-else-if="loadError" role="alert">
      <p>{{ loadError }}</p>
      <el-button size="small" @click="loadTask">重新加载</el-button>
    </div>
    <article v-else-if="task">
      <h2>{{ task.name || '未命名任务' }}</h2>
      <el-tag :type="Number(task.status) === 5 ? 'success' : 'info'" size="small">{{ taskStatus(task) }}</el-tag>
      <dl>
        <dt>所属项目</dt>
        <dd>{{ task.work_name || '—' }}</dd>
        <dt>负责人</dt>
        <dd>{{ task.main_user_name || '未分配' }}</dd>
        <dt>参与人</dt>
        <dd>{{ participantNames || '—' }}</dd>
        <dt>截止时间</dt>
        <dd>{{ taskDueDate(task.stop_time) }}</dd>
      </dl>
      <h3>任务描述</h3>
      <p>{{ stripHtml(task.description) || '暂无描述' }}</p>
      <template v-if="task.subTaskList && task.subTaskList.length">
        <h3>子任务</h3>
        <ul>
          <li v-for="child in task.subTaskList" :key="child.task_id">
            <router-link :to="{ name: 'mobile-task-detail', params: { id: child.task_id } }">
              {{ child.name }} · {{ taskStatus(child) }}
            </router-link>
          </li>
        </ul>
      </template>
    </article>
  </div>
</template>

<script>
import { detailsTaskAPI } from '@/api/task/task'
import { workflowReadAPI } from '@/api/task/workflow'
import { stripHtml } from '@/utils/ledgerFormat'
import { taskStatus, taskDueDate } from './taskDisplay'

export default {
  name: 'MobileTaskDetail',
  data() {
    return { task: null, loading: false, loadError: '', requestId: 0 }
  },
  computed: {
    taskId() {
      return this.$route.params.id
    },
    participantNames() {
      return (this.task.owner_list || []).map(user => user.realname).filter(Boolean).join('、')
    }
  },
  watch: {
    taskId: {
      immediate: true,
      handler: 'loadTask'
    }
  },
  beforeDestroy() {
    this.requestId++
  },
  methods: {
    stripHtml,
    taskStatus,
    taskDueDate,
    async loadTask() {
      const requestId = ++this.requestId
      const taskId = Number(this.taskId)
      this.task = null
      if (!/^[1-9]\d*$/.test(this.taskId) || !Number.isSafeInteger(taskId)) {
        this.loading = false
        this.loadError = '任务编号无效'
        return
      }
      this.loading = true
      this.loadError = ''
      try {
        const { data } = await detailsTaskAPI({ task_id: taskId })
        if (requestId !== this.requestId) return
        if (!data || !data.task_id) {
          this.loadError = '任务不存在或已删除'
          return
        }
        this.task = data
        this.loadWorkflowStatus(taskId, requestId)
      } catch (err) {
        if (requestId === this.requestId) this.loadError = err.error || err.msg || '任务详情加载失败'
      } finally {
        if (requestId === this.requestId) this.loading = false
      }
    },
    async loadWorkflowStatus(taskId, requestId) {
      try {
        const { data } = await workflowReadAPI({ task_id: taskId })
        if (requestId === this.requestId && data && data.main_status) {
          this.$set(this.task, 'main_status', data.main_status)
        }
      } catch (_) {
        // 详情接口的基础状态仍可显示。
      }
    }
  }
}
</script>

<style lang="scss" scoped>
.mobile-task-detail {
  color: #303133;
  overflow-wrap: anywhere;
}

article {
  padding: 16px;
  background: #fff;
  border-radius: 8px;
}

h2 {
  margin: 0 0 12px;
  font-size: 20px;
}

dl {
  display: grid;
  grid-template-columns: max-content minmax(0, 1fr);
  gap: 10px 14px;
  font-size: 14px;
}

dt {
  color: #606266;
}

dd {
  margin: 0;
}

p,
li {
  line-height: 1.5;
}

li a {
  color: #2c65b7;
}
</style>
