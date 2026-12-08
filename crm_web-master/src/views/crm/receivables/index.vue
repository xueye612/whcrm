<template>
  <div class="receivables-page">
    <el-tabs v-model="activeTab">
      <el-tab-pane v-if="canReadFinance" label="已到账回款" name="linked">
        <finance-record-panel v-if="activeTab === 'linked'" :default-income="true" :disable-default-date-range="true" receipt-type="all" />
      </el-tab-pane>
      <el-tab-pane v-if="canReadLegacy" label="原回款单（兼容）" name="legacy">
        <legacy-receivables v-if="activeTab === 'legacy'" />
      </el-tab-pane>
    </el-tabs>
    <el-alert v-if="!canReadFinance && !canReadLegacy" :closable="false" title="暂无回款查看权限" type="info" />
  </div>
</template>

<script>
import FinanceRecordPanel from '@/views/finance/Record'
import LegacyReceivables from './Legacy'
import { mapGetters } from 'vuex'

export default {
  name: 'ReceivablesIndex',
  components: { FinanceRecordPanel, LegacyReceivables },
  data() {
    return { activeTab: 'linked' }
  },
  computed: {
    ...mapGetters(['crm', 'allAuth']),
    canReadFinance() {
      const finance = (this.allAuth && this.allAuth.finance) || {}
      return !!(finance.record && finance.record.index)
    },
    canReadLegacy() {
      return !!(this.crm && this.crm.receivables && this.crm.receivables.index)
    }
  },
  mounted() {
    if (!this.canReadFinance && this.canReadLegacy) this.activeTab = 'legacy'
  }
}
</script>

<style scoped>
.receivables-page {
  width: 100%;
  min-width: 0;
  padding: 0 12px;
  box-sizing: border-box;
}
</style>
