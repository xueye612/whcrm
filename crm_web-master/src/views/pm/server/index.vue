<template>
  <div class="server-ledger app-container">
    <div class="toolbar">
      <el-input
        v-model.trim="filters.keyword"
        clearable
        size="small"
        prefix-icon="el-icon-search"
        placeholder="搜索 IP、域名或站点名"
        class="keyword"
        @keyup.enter.native="search"/>
      <el-select v-model="filters.expires_status" size="small" clearable placeholder="到期时间" class="expiry-filter" @change="search">
        <el-option label="全部到期状态" value="all"/>
        <el-option label="已到期" value="expired"/>
        <el-option label="30 天内到期" value="within_30"/>
        <el-option label="30 天后到期" value="later"/>
      </el-select>
      <el-select v-model="filters.status" size="small" class="status-filter" @change="search">
        <el-option label="使用中" value="active"/>
        <el-option label="已归档" value="archived"/>
        <el-option label="全部状态" value="all"/>
      </el-select>
      <el-button size="small" type="primary" icon="el-icon-search" @click="search">查询</el-button>
      <el-button size="small" @click="reset">重置</el-button>
      <div class="toolbar-spacer"/>
      <el-button v-if="canManage" size="small" type="primary" icon="el-icon-plus" @click="openCreate">新增服务器</el-button>
    </div>

    <el-table v-loading="loading" :data="rows" class="inventory-table" size="small" border stripe>
      <el-table-column prop="ip_address" label="IP 地址" width="145" show-overflow-tooltip/>
      <el-table-column prop="platform" label="平台" width="110" show-overflow-tooltip/>
      <el-table-column prop="panel" label="管理面板" width="90">
        <template slot-scope="scope">{{ panelLabel(scope.row.panel) }}</template>
      </el-table-column>
      <el-table-column label="到期日期" width="118" sortable prop="expires_on">
        <template slot-scope="scope">
          <span :class="expiryClass(scope.row.expires_on)">{{ scope.row.expires_on || '未设置' }}</span>
        </template>
      </el-table-column>
      <el-table-column label="配置" min-width="150" show-overflow-tooltip>
        <template slot-scope="scope">{{ scope.row.configuration || '—' }}</template>
      </el-table-column>
      <el-table-column label="用途" width="66">
        <template slot-scope="scope">{{ usageLabel(scope.row.usage_type) }}</template>
      </el-table-column>
      <el-table-column label="站点" width="90">
        <template slot-scope="scope">
          <el-popover v-if="scope.row.sites && scope.row.sites.length" placement="left" trigger="click" width="280">
            <div class="site-list" style="max-height: 240px; overflow: auto; overflow-wrap: anywhere">
              <div v-for="(site, index) in scope.row.sites" :key="site.site_id || site.domain || index" class="site-line">
                <span>{{ site.name || site.domain || '未命名站点' }}</span>
                <span v-if="site.name && site.domain" class="site-domain">{{ site.domain }}</span>
                <el-tag v-if="site.customer_name" size="mini" type="info">{{ site.customer_name }}</el-tag>
              </div>
            </div>
            <el-button slot="reference" type="text" size="mini">{{ scope.row.sites.length }} 个站点</el-button>
          </el-popover>
          <span v-else class="muted">暂无站点</span>
        </template>
      </el-table-column>
      <el-table-column label="备注" min-width="150" show-overflow-tooltip>
        <template slot-scope="scope">{{ scope.row.remark || '—' }}</template>
      </el-table-column>
      <el-table-column label="状态" width="78">
        <template slot-scope="scope">
          <el-tag :type="scope.row.status === 'archived' ? 'info' : 'success'" size="mini">{{ scope.row.status === 'archived' ? '已归档' : '使用中' }}</el-tag>
        </template>
      </el-table-column>
      <el-table-column label="操作" width="160" fixed="right">
        <template slot-scope="scope">
          <el-button v-if="canManage && scope.row.status !== 'archived'" type="text" size="mini" @click="openEdit(scope.row)">编辑</el-button>
          <el-button v-else type="text" size="mini" @click="openView(scope.row)">查看</el-button>
          <el-button v-if="canManage && scope.row.status !== 'archived'" type="text" size="mini" class="archive-action" @click="archive(scope.row)">归档</el-button>
          <el-button v-if="canManage && scope.row.task_id" type="text" size="mini" @click="openTask(scope.row.task_id)">待办</el-button>
          <el-button v-if="canManage" type="text" size="mini" style="color: #f56c6c" @click="removeServer(scope.row)">删除</el-button>
        </template>
      </el-table-column>
    </el-table>

    <div class="pagination-row">
      <el-pagination
        :current-page.sync="page"
        :page-size="limit"
        :page-sizes="[10, 20, 50]"
        :total="total"
        layout="total, sizes, prev, pager, next, jumper"
        @size-change="sizeChange"
        @current-change="getList"/>
    </div>

    <el-dialog :title="form.server_id ? (readOnly ? '服务器详情' : '编辑服务器') : '新增服务器'" :visible.sync="dialogVisible" :close-on-click-modal="false" width="760px" @closed="clearServerQuery">
      <el-alert v-if="saveError" :closable="false" :title="saveError" type="error" show-icon />
      <el-form ref="serverForm" :model="form" :rules="rules" :disabled="readOnly" label-width="100px" size="small">
        <el-row :gutter="18">
          <el-col :span="12">
            <el-form-item label="IP 地址" prop="ip_address"><el-input v-model.trim="form.ip_address" placeholder="请输入服务器 IP"/></el-form-item>
          </el-col>
          <el-col :span="12">
            <el-form-item label="平台" prop="platform"><el-input v-model.trim="form.platform" placeholder="如阿里云、腾讯云、自建机房"/></el-form-item>
          </el-col>
          <el-col :span="12">
            <el-form-item label="管理面板" prop="panel">
              <el-select v-model="form.panel" style="width:100%"><el-option label="1Panel" value="1panel"/><el-option label="宝塔" value="bt"/><el-option label="其他" value="other"/></el-select>
            </el-form-item>
          </el-col>
          <el-col :span="12">
            <el-form-item label="到期日期" prop="expires_on"><el-date-picker v-model="form.expires_on" type="date" value-format="yyyy-MM-dd" placeholder="选择日期" style="width:100%"/></el-form-item>
          </el-col>
          <el-col :span="12">
            <el-form-item label="用途" prop="usage_type"><el-select v-model="form.usage_type" style="width:100%"><el-option label="自用" value="internal"/><el-option label="客户" value="customer"/><el-option label="混用" value="mixed"/></el-select></el-form-item>
          </el-col>
          <el-col :span="24">
            <el-form-item label="配置"><el-input v-model.trim="form.configuration" :rows="2" type="textarea" placeholder="CPU、内存、磁盘等"/></el-form-item>
          </el-col>
        </el-row>
        <el-form-item v-if="canManage" label="续费账号">
          <el-input v-model.trim="form.renewal_account" :maxlength="190" placeholder="平台登录账号或账号标识，请勿填写密码"/>
        </el-form-item>
        <el-form-item label="备注">
          <el-input v-model.trim="form.remark" :maxlength="1000" :rows="2" type="textarea" placeholder="续费说明、迁移安排等"/>
        </el-form-item>
        <el-form-item label="站点">
          <div v-for="(site, index) in form.sites" :key="index" class="site-form-row">
            <el-input v-model.trim="site.name" placeholder="站点名称" class="site-name"/>
            <el-input v-model.trim="site.domain" placeholder="域名" class="site-domain-input"/>
            <el-select v-model="site.customer_id" :remote-method="searchCustomers" :loading="customerLoading" clearable filterable remote placeholder="关联客户（可选）" class="site-customer">
              <el-option v-for="customer in customers" :key="customer.customer_id || customer.id" :label="customer.customer_name || customer.name" :value="customer.customer_id || customer.id"/>
            </el-select>
            <el-button :disabled="form.sites.length < 2" icon="el-icon-delete" circle plain size="mini" @click="removeSite(index)"/>
          </div>
          <el-button type="text" icon="el-icon-plus" @click="addSite">添加站点</el-button>
        </el-form-item>
      </el-form>
      <span slot="footer">
        <el-button size="small" @click="dialogVisible = false">取消</el-button>
        <el-button v-if="!readOnly" :loading="saving" size="small" type="primary" @click="save">保存</el-button>
      </span>
    </el-dialog>
  </div>
</template>

<script>
import { crmCustomerIndexAPI } from '@/api/crm/customer'
import {
  workServerArchiveAPI,
  workServerDeleteAPI,
  workServerIndexAPI,
  workServerReadAPI,
  workServerSaveAPI,
  workServerUpdateAPI
} from '@/api/pm/server'

const emptyForm = () => ({
  server_id: '', ip_address: '', platform: '', panel: 'other', expires_on: '',
  configuration: '', renewal_account: '', remark: '', usage_type: 'internal', sites: [{ name: '', domain: '', customer_id: '' }], status: 'active'
})

export default {
  name: 'ServerLedger',
  data() {
    return {
      loading: false,
      saving: false,
      customerLoading: false,
      dialogVisible: false,
      readOnly: false,
      rows: [],
      customers: [],
      total: 0,
      page: 1,
      limit: 10,
      filters: { keyword: '', expires_status: 'all', status: 'active' },
      form: emptyForm(),
      saveError: '',
      rules: {
        ip_address: [{ required: true, message: '请输入 IP 地址', trigger: 'blur' }],
        platform: [{ required: true, message: '请输入平台', trigger: 'blur' }],
        panel: [{ required: true, message: '请选择管理面板', trigger: 'change' }],
        expires_on: [{ required: true, message: '请选择到期日期', trigger: 'change' }],
        usage_type: [{ required: true, message: '请选择用途', trigger: 'change' }]
      }
    }
  },
  computed: {
    canManage() {
      const auth = this.$store.getters.allAuth
      return !!(auth && auth.serverInventory && auth.serverInventory.manage)
    }
  },
  created() {
    this.getList()
    if (this.$route.query.server_id) this.openEdit({ server_id: this.$route.query.server_id })
  },
  methods: {
    getList() {
      this.loading = true
      workServerIndexAPI({ ...this.filters, page: this.page, limit: this.limit })
        .then(res => {
          const data = res.data || {}
          this.rows = data.list || []
          this.total = Number(data.count) || 0
          this.page = Number(data.page) || this.page
          this.limit = Number(data.limit) || this.limit
        })
        .finally(() => { this.loading = false })
    },
    search() {
      this.page = 1
      this.getList()
    },
    reset() {
      this.filters = { keyword: '', expires_status: 'all', status: 'active' }
      this.search()
    },
    sizeChange(value) {
      this.limit = value
      this.page = 1
      this.getList()
    },
    openCreate() {
      this.saveError = ''
      this.form = emptyForm()
      this.readOnly = false
      this.dialogVisible = true
      this.$nextTick(() => this.$refs.serverForm && this.$refs.serverForm.clearValidate())
    },
    openEdit(row) {
      this.loadServer(row, false)
    },
    openView(row) {
      this.loadServer(row, true)
    },
    loadServer(row, readOnly) {
      this.saveError = ''
      workServerReadAPI({ server_id: row.server_id }).then(res => {
        const data = res.data || {}
        this.form = { ...emptyForm(), ...data, sites: (data.sites || []).map(site => ({ ...site, customer_id: site.customer_id || '' })) }
        this.readOnly = readOnly || !this.canManage || data.status === 'archived'
        this.customers = this.form.sites.filter(site => site.customer_id && site.customer_name).map(site => ({
          customer_id: site.customer_id,
          customer_name: site.customer_name
        }))
        this.dialogVisible = true
        this.$nextTick(() => this.$refs.serverForm && this.$refs.serverForm.clearValidate())
      })
    },
    clearServerQuery() {
      if (!this.$route.query.server_id) return
      const query = { ...this.$route.query }
      delete query.server_id
      this.$router.replace({ path: this.$route.path, query })
    },
    save() {
      this.saveError = ''
      this.$refs.serverForm.validate((valid, invalidFields) => {
        if (!valid) {
          this.saveError = Object.values(invalidFields || {}).map(errors => errors[0].message).join('；')
          return
        }
        const payload = {
          ...this.form,
          sites: this.form.sites.filter(site => site.name || site.domain || site.customer_id).map(site => ({
            name: site.name || '', domain: site.domain || '', customer_id: site.customer_id || ''
          }))
        }
        this.saving = true
        const action = payload.server_id ? workServerUpdateAPI(payload) : workServerSaveAPI(payload)
        action.then(() => {
          this.$message.success('保存成功')
          this.dialogVisible = false
          this.getList()
        }).catch(error => {
          this.saveError = error.error || error.msg || '保存请求失败，请检查网络后重试'
        }).finally(() => { this.saving = false })
      })
    },
    archive(row) {
      this.$confirm(`确认归档服务器 ${row.ip_address} 吗？`, '归档确认', { type: 'warning' }).then(() => {
        return workServerArchiveAPI({ server_id: row.server_id })
      }).then(() => {
        this.$message.success('已归档')
        this.getList()
      }).catch(() => {})
    },
    removeServer(row) {
      this.$confirm(`删除 ${row.ip_address} 的台账记录并停止到期提醒？`, '删除确认', {
        type: 'warning',
        confirmButtonText: '删除'
      }).then(() => workServerDeleteAPI({ server_id: row.server_id })).then(() => {
        this.$message.success('已删除')
        if (this.rows.length === 1 && this.page > 1) this.page--
        this.getList()
      }).catch(() => {})
    },
    addSite() {
      this.form.sites.push({ name: '', domain: '', customer_id: '' })
    },
    removeSite(index) {
      this.form.sites.splice(index, 1)
    },
    searchCustomers(keyword) {
      this.customerLoading = true
      crmCustomerIndexAPI({ page: 1, limit: 30, search: keyword || '' }).then(res => {
        const data = res.data || {}
        this.customers = Array.isArray(data.list) ? data.list : (Array.isArray(res.data) ? res.data : [])
      }).finally(() => { this.customerLoading = false })
    },
    panelLabel(value) {
      return { '1panel': '1Panel', bt: '宝塔', other: '其他' }[value] || value || '—'
    },
    usageLabel(value) {
      return { internal: '自用', customer: '客户', mixed: '混用' }[value] || '—'
    },
    expiryClass(value) {
      if (!value) return 'muted'
      const now = new Date()
      const today = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, '0')}-${String(now.getDate()).padStart(2, '0')}`
      return value < today ? 'expired' : ''
    },
    openTask(taskId) {
      this.$router.push({ path: '/project/workbench', query: { task_id: taskId }})
    }
  }
}
</script>

<style scoped>
.server-ledger { padding: 12px 16px; min-width: 0; }
.toolbar { display: flex; align-items: center; gap: 8px; margin-bottom: 10px; flex-wrap: wrap; }
.toolbar ::v-deep .el-button + .el-button { margin-left: 0; }
.keyword { width: 230px; }
.expiry-filter { width: 138px; }
.status-filter { width: 108px; }
.toolbar-spacer { flex: 1; }
.inventory-table { width: 100%; }
.inventory-table ::v-deep th,
.inventory-table ::v-deep td { padding: 6px 0; }
.inventory-table ::v-deep .el-button--text { padding-top: 3px; padding-bottom: 3px; }
.inventory-table ::v-deep .el-button + .el-button { margin-left: 7px; }
.pagination-row { display: flex; justify-content: flex-end; margin-top: 10px; }
.site-list { line-height: 1.8; }
.site-line { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
.site-domain, .muted { color: #909399; }
.expired { color: #f56c6c; font-weight: 600; }
.site-form-row { display: flex; align-items: center; gap: 8px; margin-bottom: 8px; }
.site-name { width: 150px; }
.site-domain-input { width: 180px; }
.site-customer { width: 210px; }
.archive-action { color: #e6a23c; }
@media (max-width: 720px) {
  .site-form-row { flex-wrap: wrap; }
  .site-name, .site-domain-input, .site-customer { width: 100%; }
}
</style>
