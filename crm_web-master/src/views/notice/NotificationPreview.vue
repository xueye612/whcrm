<template>
  <main class="notification-preview">
    <article class="preview-card" aria-labelledby="preview-heading">
      <h1 id="preview-heading">{{ previewHeading }}</h1>

      <p v-if="state === 'loading'" role="status">正在加载通知内容…</p>

      <template v-else-if="state === 'ready'">
        <h2>{{ preview.title }}</h2>
        <dl>
          <div v-if="preview.status" class="preview-field">
            <dt>状态</dt>
            <dd>{{ preview.status }}</dd>
          </div>
          <div v-if="preview.user_name" class="preview-field">
            <dt>负责人</dt>
            <dd>{{ preview.user_name }}</dd>
          </div>
          <div v-if="preview.time_text" class="preview-field">
            <dt>{{ preview.type === 'task' ? '截止时间' : '登记时间' }}</dt>
            <dd>{{ preview.time_text }}</dd>
          </div>
          <div v-if="preview.customer_name" class="preview-field">
            <dt>客户</dt>
            <dd>{{ preview.customer_name }}</dd>
          </div>
          <div v-if="preview.summary" class="preview-field">
            <dt>摘要</dt>
            <dd class="preview-summary">{{ preview.summary }}</dd>
          </div>
        </dl>
        <router-link :to="detailRoute" class="preview-action">打开系统详情</router-link>
      </template>

      <template v-else>
        <p role="status">{{ state === 'invalid' ? '预览链接已过期或无效，请登录系统查看。' : '暂时无法加载通知内容，请稍后重试。' }}</p>
        <div class="preview-actions">
          <button v-if="state === 'error'" type="button" class="preview-action" @click="loadPreview(token)">重试</button>
          <router-link to="/login" class="preview-action">前往登录</router-link>
        </div>
      </template>
    </article>
  </main>
</template>

<script>
import { readNotificationPreview } from '@/api/notificationPreview'
import { buildLedgerRedirectPath } from '@/utils/ledgerLink'

export default {
  name: 'NotificationPreview',
  data() {
    return {
      state: 'loading',
      preview: null,
      requestId: 0
    }
  },
  computed: {
    token() {
      return this.$route.query.token
    },
    previewHeading() {
      if (!this.preview) return '通知预览'
      return this.preview.type === 'task' ? '任务预览' : '台账预览'
    },
    detailRoute() {
      if (!this.preview) return ''
      if (this.preview.type === 'ledger') return buildLedgerRedirectPath(this.preview.id)
      return { path: '/project/workbench', query: { task_id: String(this.preview.id) }}
    }
  },
  watch: {
    token: {
      immediate: true,
      handler: 'loadPreview'
    }
  },
  beforeDestroy() {
    this.requestId++
  },
  methods: {
    async loadPreview(token) {
      const requestId = ++this.requestId
      this.preview = null
      if (typeof token !== 'string' || !token.trim()) {
        this.state = 'invalid'
        return
      }

      this.state = 'loading'
      try {
        const preview = await readNotificationPreview(token)
        if (requestId !== this.requestId || token !== this.token) return
        if (!preview || !['task', 'ledger'].includes(preview.type) || !/^[1-9]\d*$/.test(String(preview.id))) {
          this.state = 'invalid'
          return
        }
        this.preview = preview
        this.state = 'ready'
      } catch (error) {
        if (requestId === this.requestId && token === this.token) this.state = 'error'
      }
    }
  }
}
</script>

<style scoped>
.notification-preview {
  box-sizing: border-box;
  min-height: 100vh;
  padding: 48px 16px;
  color: #1f2937;
  background: #f2f5fa;
}

.preview-card {
  box-sizing: border-box;
  max-width: 600px;
  margin: 0 auto;
  padding: 32px;
  border: 1px solid #dce4ef;
  border-radius: 12px;
  background: #fff;
  overflow-wrap: break-word;
}

.preview-card h1 {
  margin: 0 0 20px;
  color: #435470;
  font-size: 16px;
  line-height: 1.5;
}

.preview-card h2 {
  margin: 0;
  font-size: 24px;
  line-height: 1.4;
}

.preview-card p {
  margin: 0 0 20px;
  line-height: 1.6;
}

.preview-card dl {
  margin: 20px 0 24px;
}

.preview-field {
  display: flex;
  gap: 12px;
  padding: 10px 0;
  border-top: 1px solid #e6ecf3;
  line-height: 1.5;
}

.preview-field dt {
  flex: 0 0 4em;
  color: #435470;
}

.preview-field dd {
  min-width: 0;
  margin: 0;
}

.preview-summary {
  white-space: pre-wrap;
}

.preview-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 12px;
}

.preview-action {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  min-height: 44px;
  padding: 0 16px;
  border: 1px solid #185ac7;
  border-radius: 6px;
  background: #185ac7;
  color: #fff;
  font-family: inherit;
  font-size: 14px;
  line-height: 1.4;
  text-decoration: none;
  cursor: pointer;
}

.preview-action:hover {
  border-color: #12499f;
  background: #12499f;
  color: #fff;
}

.preview-action:focus {
  outline: 2px solid #185ac7;
  outline-offset: 3px;
}

@media (max-width: 480px) {
  .notification-preview {
    padding: 16px 12px;
  }

  .preview-card {
    padding: 20px 16px;
  }

  .preview-card h2 {
    font-size: 21px;
  }
}
</style>
