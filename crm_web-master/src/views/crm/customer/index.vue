<template>
  <div>
    <c-r-m-list-head
      :search.sync="search"
      :crm-type="crmType"
      :create-fun="createClick"
      title="客户管理"
      placeholder="请输入客户名称/手机/电话/合作阶段"
      main-title="新建客户"
      @on-handle="listHeadHandle"
      @on-search="crmSearch"
      @on-export="exportInfos">
      <el-menu
        slot="icon"
        ref="elMenu"
        :default-active="crmType"
        mode="horizontal"
        active-text-color="#2362FB"
        @select="menuSelect" >
        <el-menu-item
          v-for="(item, index) in menuItems"
          :key="index"
          :index="item.path">
          <img :src="item.icon">
          <span>{{ item.title }}</span>
        </el-menu-item>
      </el-menu>
    </c-r-m-list-head>
    <div
      v-empty="!crm.customer.index"
      xs-empty-icon="nopermission"
      xs-empty-text="暂无权限"
      class="crm-container">
      <c-r-m-table-head
        ref="crmTableHead"
        :crm-type="crmType"
        :sort-data="sortData"
        @filter="handleFilter"
        @handle="handleHandle"
        @scene="handleScene"/>
      <el-table
        v-loading="loading"
        id="crm-table"
        :row-height="40"
        :data="list"
        :height="tableHeight"
        :cell-class-name="cellClassName"
        class="n-table--border"
        use-virtual
        stripe
        border
        highlight-current-row
        style="width: 100%"
        @row-click="handleRowClick"
        @sort-change="sortChange"
        @header-dragend="handleHeaderDragend"
        @selection-change="handleSelectionChange">
        <el-table-column
          show-overflow-tooltip
          type="selection"
          align="center"
          width="55"/>
        <el-table-column
          :resizable="false"
          :sortable="dealStatusField ? 'custom' : false"
          prop="businessCheck"
          fixed
          label=""
          align="center"
          label-class-name="customer-deal-business-th"
          width="76">
          <template
            slot="header"
            slot-scope="slot">
            <div class="deal-business-head">
              <el-tooltip
                v-if="dealStatusField"
                content="成交"
                effect="dark"
                placement="top">
                <i
                  :aria-label="'成交'"
                  class="wk wk-success head-deal-icon"/>
              </el-tooltip>
              <el-tooltip
                content="商机"
                effect="dark"
                placement="top">
                <i
                  :aria-label="'商机'"
                  class="wk wk-business head-business-icon"/>
              </el-tooltip>
            </div>
          </template>
          <template slot-scope="scope">
            <div class="deal-business-cell">
              <el-tooltip
                v-if="dealStatusField"
                :content="scope.row.deal_status | dealName"
                effect="dark"
                placement="top">
                <i
                  :aria-label="scope.row.deal_status | dealName"
                  :class="scope.row.deal_status | dealIcon"/>
              </el-tooltip>
              <el-popover
                :key="listBatchId + '-' + scope.row.customer_id"
                :disabled="scope.row.business_count == 0"
                :offset="250"
                placement="right"
                popper-class="no-padding-popover"
                width="500"
                trigger="click"
                @show="businessPopoverShow(scope)"
                @hide="businessPopoverHide(scope)">
                <business-check
                  :data="scope"
                  :show="scope.row.show"
                  @click="relativeBusinessClick"
                  @close="businessClose(scope)"/>
                <el-tooltip
                  slot="reference"
                  :content="scope.row.business_count > 0 ? scope.row.business_count + ' 个关联商机' : '无关联商机'"
                  effect="dark"
                  placement="top">
                  <i
                    :aria-label="scope.row.business_count > 0 ? scope.row.business_count + ' 个关联商机' : '无关联商机'"
                    :class="['wk', 'wk-business', 'business-icon', { 'business-icon-empty': scope.row.business_count == 0 }]"/>
                </el-tooltip>
              </el-popover>
            </div>
          </template>
        </el-table-column>
        <el-table-column
          v-for="(item, index) in displayFieldList"
          :key="index"
          :fixed="index==0"
          :prop="item.prop"
          :label="displayHeaderLabel(item)"
          :width="displayColumnWidth(item)"
          :sortable="item.prop != 'pool_day' ? 'custom' : false"
          show-overflow-tooltip>
          <template slot-scope="{ row, column, $index }">
            <template v-if="item.prop == 'deal_status'">
              <i :class="row[item.prop] | dealIcon"/>
              <span>{{ row[item.prop] | dealName }}</span>
            </template>
            <template v-else-if="item.prop == 'is_lock'">
              <i
                v-if="row.is_lock == 1"
                class="wk wk-circle-password customer-lock"/>
            </template>
            <template v-else-if="item.prop == 'name' || item.prop == 'customer_name'">
              <div class="customer-name-cell">
                <span class="customer-name-cell__text">
                  {{ fieldFormatter(row, column, row[column.property], item) }}
                </span>
                <el-tag
                  v-if="isCooperationCustomer(row)"
                  :type="cooperationStageTagType(row)"
                  :class="cooperationStageTagClass(row)"
                  class="customer-name-cell__stage"
                  size="mini">
                  {{ cooperationStage(row) }}
                </el-tag>
              </div>
            </template>
            <wk-field-view
              v-else
              :props="item"
              :form_type="item.form_type"
              :value="row[column.property]"
            >
              <template slot-scope="{ data }">
                {{ fieldFormatter(row, column, row[column.property], item) }}
              </template>
            </wk-field-view>
          </template>
        </el-table-column>
        <el-table-column/>
        <el-table-column
          label="关注"
          align="center"
          fixed="right"
          width="60">
          <template slot-scope="scope">
            <el-tooltip :content="scope.row.star == 0 ? '添加关注' : '取消关注'" effect="dark" placement="top">
              <i
                :class="{active: scope.row.star != 0}"
                class="wk wk-focus-on focus-icon"
                @click="toggleStar(scope.row)" />
            </el-tooltip>
          </template>
        </el-table-column>
        <el-table-column
          :resizable="false"
          fixed="right"
          width="40">
          <template
            slot="header"
            slot-scope="slot">
            <field-set
              :crm-type="crmType"
              @change="setSave"/>
          </template>
        </el-table-column>
        <wk-empty
          slot="empty"
          :props="{
            buttonTitle: '新建客户',
            showButton: saveAuth
          }"
          @click="createClick"
        />
      </el-table>
      <div class="p-contianer">
        <el-pagination
          :current-page="currentPage"
          :page-sizes="pageSizes"
          :page-size.sync="pageSize"
          :total="total"
          :pager-count="5"
          class="p-bar"
          background
          layout="prev, pager, next, sizes, total, jumper"
          @size-change="handleSizeChange"
          @current-change="handleCurrentChange"/>
      </div>
    </div>
    <!-- 相关详情页面 -->
    <c-r-m-all-detail
      :visible.sync="showDview"
      :crm-type="rowType"
      :id.sync="rowID"
      :page-list="crmType == rowType ? list : []"
      :page-index.sync="rowIndex"
      class="d-view"
      @handle="handleHandle"/>

    <!-- 新建 -->
    <c-r-m-all-create
      v-if="createShow"
      :crm-type="createType"
      :action="createAction"
      @close="createShow = false"
      @save-success="saveSuccess"
    />
  </div>
</template>

<script>
import CRMAllCreate from '../components/CRMAllCreate'
import { mapGetters } from 'vuex'
import CRMAllDetail from '@/views/crm/components/CRMAllDetail'
import BusinessCheck from './components/BusinessCheck' // 相关商机
import TableMixin from '../mixins/Table'
import {
  getCooperationStageTagType,
  isCooperationEnterprise
} from './cooperation'

export default {
  /** 客户管理 的 客户列表 */
  name: 'CustomerIndex',
  components: {
    CRMAllDetail,
    BusinessCheck,
    CRMAllCreate
  },
  filters: {
    dealIcon(statu) {
      return statu == '已成交' ? 'wk wk-success deal-suc' : 'wk wk-close deal-un'
    },

    dealName(statu) {
      return statu == '已成交' ? '已成交' : '未成交'
    }
  },
  mixins: [TableMixin],
  data() {
    return {
      crmType: 'customer',
      createType: 'customer',
      createAction: {
        type: 'save',
        id: '',
        data: {}
      },
      createShow: false
    }
  },
  computed: {
    ...mapGetters(['CRMConfig']),
    /** 成交字段是否可见（列设置/字段权限控制，仅展示层合并） */
    dealStatusField() {
      return this.fieldList.some(item => item.prop === 'deal_status')
    },
    /** 展示列：成交状态并入合并列，fieldList 原始数据保持不变 */
    displayFieldList() {
      return this.fieldList.filter(item => item.prop !== 'deal_status')
    },
    menuItems() {
      const temp = []
      if (this.crm && this.crm.customer) {
        temp.push({
          title: '客户',
          path: 'customer',
          icon: require('@/assets/img/crm/customer.png')
        })
      }

      if (this.crm && this.crm.pool) {
        temp.push({
          title: '公海',
          path: 'seas',
          icon: require('@/assets/img/crm/seas_not.png')
        })
      }

      return temp
    }
  },
  mounted() {},
  activated() {
    if (this.isRequested) {
      this.getList()
    }
  },
  deactivated() {
    this.$refs.elMenu.activeIndex = this.crmType
  },
  methods: {
    isCooperationCustomer(row) {
      return isCooperationEnterprise(row.cooperation_type)
    },

    cooperationStage(row) {
      return row.cooperation_stage || '初筛'
    },

    cooperationStageTagType(row) {
      return getCooperationStageTagType(this.cooperationStage(row))
    },

    cooperationStageTagClass(row) {
      const stageClass = {
        '初筛': 'customer-name-cell__stage--screening',
        '已核实': 'customer-name-cell__stage--verified',
        '有效联系': 'customer-name-cell__stage--effective'
      }
      return stageClass[this.cooperationStage(row)] || ''
    },

    /**
     * 左侧菜单选择
     */
    menuSelect(key, keyPath) {
      this.$emit('menu-select', key, keyPath)
    },

    relativeBusinessClick(data) {
      this.rowID = data.business_id
      this.rowType = 'business'
      this.showDview = true
    },

    /**
     * 通过回调控制class
     */
    cellClassName({ row, column, rowIndex, columnIndex }) {
      if (column.property === 'name' || column.property === 'customer_name') {
        return 'can-visit--underline'
      } else if (column.property === 'businessCheck') {
        return 'can-visit'
      } else {
        return ''
      }
    },
    // 商机弹层：走 Element 公开事件同步行内状态（不再读取 DOM 节点 __vue__）。
    // trigger=click 由组件自身切换，仅点击的那份单元格弹层会打开（固定列副本不会同时弹出）
    businessPopoverShow(scope) {
      this.$set(scope.row, 'show', true)
    },
    businessPopoverHide(scope) {
      this.$set(scope.row, 'show', false)
    },
    // BusinessCheck 内部关闭按钮：其自身触发的 #app 点击已让 Element 关闭弹层并触发 hide，
    // 此处仅保证行内状态一致
    businessClose(scope) {
      this.$set(scope.row, 'show', false)
    },

    /**
     * 表头短名：仅对“客户行业/客户级别/客户来源”三个默认标签精确匹配简化，
     * 自定义名称与其他字段原样返回（fieldList、列设置、导出仍用原名）。
     */
    displayHeaderLabel(item) {
      const headerShortNames = {
        'industry|客户行业': '行业',
        'level|客户级别': '级别',
        'source|客户来源': '来源'
      }
      return headerShortNames[item.prop + '|' + item.label] || item.label
    },

    /**
     * 列宽：短标题三列（行业/级别/来源）默认宽度 105px 缩窄为 75px。
     * 仅当显示短名与原标签不同且宽度未设置、为零或等于旧默认 105（兼容字符串 "105"）时
     * 返回 75；已保存的 105px 与旧默认无法区分，一并按 75 展示、不回写配置；
     * 其他手动宽度原样生效。
     */
    displayColumnWidth(item) {
      const displayLabel = this.displayHeaderLabel(item)
      if (displayLabel === item.label) {
        return item.width
      }
      const width = Number(item.width)
      if (!item.width || width === 0 || isNaN(width) || width === 105) {
        return 75
      }
      return item.width
    },

    /**
     * 排序：合并列（businessCheck）映射为成交字段 deal_status，其余沿用公共逻辑
     */
    sortChange(data) {
      if (data && data.prop === 'businessCheck') {
        data = { ...data, prop: 'deal_status' }
      }
      this.currentPage = 1
      this.sortData = data || {}
      this.getList()
    },

    /**
     * 新建点击
     */
    createClick() {
      this.createType = this.crmType
      this.createAction = {
        type: 'save',
        id: '',
        data: {}
      }
      this.createShow = true
    },

    /**
     * 创建成功
     */
    saveSuccess(data) {
      if (data.type == 'customer') {
        this.handleHandle(data)
        if (data.createContacts) {
          this.createType = 'contacts'
          this.createAction = {
            type: 'relative',
            crmType: 'customer',
            data: {
              customer: data.data
            }
          }
          this.createShow = true
        }
      }
    }
  }
}
</script>

<style lang="scss" scoped>
@import '../styles/table.scss';

.deal-business-head,
.deal-business-cell {
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.deal-business-head {
  gap: 4px;

  i {
    font-size: 14px;
    cursor: default;
  }

  .head-deal-icon {
    color: #67c23a;
  }

  .head-business-icon {
    color: #fc6e51;
  }
}

.deal-business-cell {
  gap: 10px;

  .business-icon {
    color: #fc6e51;
    cursor: pointer;
  }

  .business-icon-empty {
    color: #9da9c2;
    cursor: not-allowed;
  }
}

/* 合并列表头（含固定列副本）：仅收紧该列的内边距、图标间距与排序箭头占位，
   避免双图标 + 上下箭头在 76px 列宽下溢出裁切；不改全局表头样式 */
::v-deep .customer-deal-business-th {
  .cell {
    padding: 0 4px;
  }

  .caret-wrapper {
    width: 16px;
  }
}

.customer-name-cell {
  display: flex;
  align-items: center;
  min-width: 0;
  white-space: nowrap;
}

.customer-name-cell__text {
  overflow: hidden;
  min-width: 0;
  text-overflow: ellipsis;
}

.customer-name-cell__stage {
  flex: none;
  margin-left: 8px;
  border-radius: 10px;
}

.customer-name-cell__stage--screening {
  border-color: #f3d19e;
  background-color: #fdf6ec;
  color: #d98216;
}

.customer-name-cell__stage--verified {
  border-color: #c9b8f4;
  background-color: #f2edff;
  color: #6f42c1;
}

.customer-name-cell__stage--effective {
  border-color: #9edfd5;
  background-color: #e9f8f5;
  color: #078676;
}
</style>
