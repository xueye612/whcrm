<template>
  <el-tabs v-model="returnTab" class="relative-return-tabs">
    <el-tab-pane v-if="canReadFinance" label="已到账收支" name="linked">
      <finance-record-panel
        v-if="returnTab === 'linked' && (crmType === 'customer' || crmType === 'contract')"
        :customer-id="crmType === 'customer' ? id : ''"
        :contract-id="crmType === 'contract' ? id : ''"
        :customer-detail="detail"
        :default-income="true"
        :disable-default-date-range="true"
        :hide-customer-filter="true"
        receipt-type="all"
        display-mode="embedded" />
      <div v-else class="empty-tip">当前对象暂不支持查看回款流水</div>
    </el-tab-pane>
    <el-tab-pane v-if="canReadLegacy" label="原回款与计划" name="legacy">
      <legacy-relative-return-money v-if="returnTab === 'legacy'" :id="id" :crm-type="crmType" :is-seas="isSeas" :detail="detail" />
    </el-tab-pane>
  </el-tabs>
</template>

<script>
import FinanceRecordPanel from '@/views/finance/Record'
import LegacyRelativeReturnMoney from './LegacyRelativeReturnMoney'
import { mapGetters } from 'vuex'

export default {
  name: 'RelativeReturnMoney',
  components: { FinanceRecordPanel, LegacyRelativeReturnMoney },
  props: {
    id: [String, Number],
    crmType: { type: String, default: '' },
    isSeas: { type: Boolean, default: false },
    detail: { type: Object, default: () => ({}) }
  },
  data() {
    return { returnTab: 'linked' }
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
    if (!this.canReadFinance && this.canReadLegacy) this.returnTab = 'legacy'
  }
}
</script>
