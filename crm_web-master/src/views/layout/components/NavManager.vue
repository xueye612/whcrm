<template>
  <transition
    name="el-drawer-fade">
    <div
      v-loading="loading"
      :style="{ 'z-index': zIndex, 'left': containerLeft }"
      class="nav-manager">

      <div class="nav-manager__content">

        <div class="nav-section">
          <div class="nav-section__title" title="123123">全部应用</div>
          <flexbox
            class="nav-section__content"
            wrap="wrap">
            <div
              v-for="(item, index) in allList"
              :key="index"
              :class="{'is-future': item.future}"
              class="nav-section-item"
              @click="selectClick(item)">
              <div class="nav-section-item__icon">
                <i :class="item.icon" />
              </div>
              <div class="nav-section-item__label">{{ item.title }}</div>
              <i v-if="isEdit && topList.length < 8 && !item.future && !isHasSelect(item.module)" class="el-icon-circle-plus is-handle" @click.stop="moduleTopClick(item, index)" />
              <span v-if="item.future" class="span-future">{{ item.futureLabel }}</span>
            </div>
          </flexbox>
        </div>

        <div v-for="(group, groupIndex) in secondaryGroups" :key="`group-${groupIndex}`" class="nav-section">
          <div class="nav-section__title">{{ group.title }}</div>
          <flexbox class="nav-section__content" wrap="wrap">
            <div
              v-for="(item, index) in group.items"
              :key="`secondary-${index}`"
              class="nav-section-item"
              @click="selectClick(item)">
              <div class="nav-section-item__icon"><i :class="item.icon" /></div>
              <div class="nav-section-item__label">{{ item.title }}</div>
            </div>
          </flexbox>
        </div>

        <div class="nav-section">
          <div class="nav-section__title">置顶应用<span class="nav-section__tips">（最多可设置8个置顶应用，可通过拖拽进行排列）</span>
            <el-button v-if="isEdit" type="primary" @click="saveClick">保存</el-button>
            <el-button v-else @click="isEdit = !isEdit">编辑</el-button>
          </div>
          <draggable
            v-model="topList"
            :options="{ dragClass: 'sortable-drag', forceFallback: false, disabled:!isEdit }"
            style="flex-wrap: wrap;"
            class="vux-flexbox nav-section__content">
            <div
              v-for="(item, index) in topList"
              :key="index"
              class="nav-section-item"
              @click="selectClick(item)">
              <div class="nav-section-item__icon">
                <i :class="item.icon" />
              </div>
              <div class="nav-section-item__label">{{ item.title }}</div>
              <i v-if="isEdit" class="el-icon-remove is-handle" @click.stop="topModuleDelete(item, index)" />
            </div>
          </draggable>

        </div>

      </div>
    </div>
  </transition>
</template>

<script>
import { configSetHeaderModelSortAPI } from '@/api/config'

import { mapGetters } from 'vuex'
import { getMaxIndex } from '@/utils/index'
import Draggable from 'vuedraggable'

function hasGrantedPermission(value) {
  if (value === true || value === 1) return true
  if (!value || typeof value !== 'object') return false
  return Object.keys(value).some(key => hasGrantedPermission(value[key]))
}

export default {
  // 模块管理
  name: 'NavManager',
  components: {
    Draggable
  },
  props: {
    collapse: Boolean,
    topModule: Array
  },
  data() {
    return {
      zIndex: getMaxIndex(),
      loading: false,
      isEdit: false,
      topList: [],
      allList: []
    }
  },
  computed: {
    ...mapGetters([
      'userInfo',
      'bi',
      'crm',
      'manage',
      'oa',
      'project',
      'allAuth',
      'crmRouters',
      'headerModule'
    ]),

    containerLeft() {
      if (this.collapse) {
        return '79px'
      }

      return '215px'
    },

    topModules() {
      return this.topList.map(item => item.module)
    },

    hasCrmWorkbench() {
      return this.crm && Object.keys(this.crm)
        .some(key => key !== 'followRecord' && hasGrantedPermission(this.crm[key]))
    },

    workbenchPath() {
      if (this.hasCrmWorkbench) return '/crm/workbench'
      if (this.oa && this.oa.taskExamine) return '/taskExamine/examine-index/my'
      if (this.oa && this.oa.log) return '/workLog'
      return ''
    },

    crmEntryPath() {
      if (this.crm && this.crm.customer && this.crm.customer.index) return '/crm/customer'
      for (const group of this.crmRouters || []) {
        if (group.hidden || group.ignore || !group.children) continue
        const child = group.children.find(item => !item.hidden && !item.ignore && item.path && item.path !== 'workbench')
        if (child) return `${group.path}/${child.path}`.replace(/\/{2,}/g, '/')
      }
      if (this.crm && this.crm.followRecord && this.crm.followRecord.read) return '/crm/follow'
      return '/crm'
    },

    secondaryGroups() {
      const groups = []
      const workbenchItems = []
      if (this.oa && this.oa.taskExamine) {
        workbenchItems.push({ title: '审批中心', module: 'workbench', path: '/taskExamine/examine-index/my', icon: 'wk wk-office' })
      }
      if (this.oa && this.oa.log) {
        workbenchItems.push({ title: '工作日志', module: 'workbench', path: '/workLog', icon: 'wk wk-log' })
      }
      if (workbenchItems.length) groups.push({ title: '工作台', items: workbenchItems })
      if (this.crm && this.crm.followRecord && this.crm.followRecord.read) {
        groups.push({ title: '客户经营', items: [{ title: '跟进记录', module: 'crm', path: '/crm/follow', icon: 'wk wk-message' }] })
      }
      if (this.oa && this.oa.book && this.oa.book.index) {
        groups.push({ title: '其他应用', items: [{ title: '通讯录', module: 'book', path: '/addressBook', icon: 'wk wk-address-book' }] })
      }
      if (this.allAuth && this.allAuth.serverInventory && this.allAuth.serverInventory.index) {
        groups.push({ title: '项目与任务', items: [{ title: '服务器台账', module: 'project', path: '/project/server', icon: 'wk wk-project' }] })
      }
      return groups
    },

    allItemsObj() {
      var tempsItems = {}
      if (this.workbenchPath) {
        tempsItems.workbench = {
          title: '工作台',
          type: 0,
          module: 'workbench',
          path: this.workbenchPath,
          icon: 'wk wk-workbench',
          fontSize: '17px'
        }
      }
      if (this.crm) {
        tempsItems.crm = {
          title: '客户经营',
          type: 1,
          module: 'crm',
          path: this.crmEntryPath,
          icon: 'wk wk-customer',
          fontSize: '17px'
        }
      }

      if (this.project) {
        tempsItems.project = {
          title: '项目与任务',
          type: 2,
          module: 'project',
          path: '/project/workbench',
          icon: 'wk wk-project',
          fontSize: '15px'
        }
      } else if (this.allAuth && this.allAuth.serverInventory && this.allAuth.serverInventory.index) {
        tempsItems.project = {
          title: '服务器台账',
          module: 'project',
          path: '/project/server',
          icon: 'wk wk-project',
          fontSize: '15px'
        }
      }

      if (this.bi) {
        tempsItems.bi = {
          title: '数据分析',
          type: 5,
          path: '/bi',
          module: 'bi',
          icon: 'wk wk-business-intelligence',
          fontSize: '18px'
        }
      }

      if (this.oa && this.oa.calendar) {
        tempsItems.calendar = {
          title: '日历',
          type: 8,
          module: 'calendar',
          path: '/calendar/index',
          icon: 'wk wk-calendar',
          fontSize: '20px'
        }
      }
      return tempsItems
    }
  },
  watch: {},
  created() {
    const allList = []
    for (const key in this.allItemsObj) {
      allList.push(this.allItemsObj[key])
    }
    this.allList = allList

    this.getHeaderModelSortList()
  },
  mounted() {
    // document.body.appendChild(this.$el)
  },

  beforeDestroy() {
    // if (this.appendToBody && this.$el && this.$el.parentNode) {
    //   this.$el.parentNode.removeChild(this.$el)
    // }
  },
  methods: {
    /**
     * 获取置顶应用
     */
    getHeaderModelSortList() {
      if (this.headerModule.length) {
        const allList = []
        for (let index = 0; index < this.headerModule.length; index++) {
          const key = this.headerModule[index]
          const menu = this.allItemsObj[key]
          if (menu && allList.length < 8) {
            allList.push(menu)
          }
        }
        if (allList.length === 0) {
          for (const key in this.allItemsObj) {
            if (allList.length < 8) allList.push(this.allItemsObj[key])
          }
        }
        this.topList = allList
      } else {
        const allList = []
        for (const key in this.allItemsObj) {
          if (allList.length < 8) {
            allList.push(this.allItemsObj[key])
          }
        }
        if (allList.length === 0 && this.secondaryGroups.length) {
          const firstSecondary = this.secondaryGroups[0].items[0]
          allList.push({
            title: '工作台',
            module: 'workbench',
            path: firstSecondary.path,
            icon: 'wk wk-workbench'
          })
        }
        this.topList = allList
      }
    },

    /**
     * 保存
     */
    saveClick() {
      const keys = this.topList.map(item => item.module)
      this.loading = true
      configSetHeaderModelSortAPI(keys).then(res => {
        this.isEdit = false
        this.$store
          .dispatch('WKHeaderModule')
          .then(res => {
            this.$message.success('操作成功')
            this.loading = false
            this.$emit('change')
          })
          .catch(() => {
            this.loading = false
          })
      }).catch(() => {
        this.loading = false
      })
    },

    /**
     * 判断是否有选择
     */
    isHasSelect(module) {
      return this.topModules.includes(module)
    },

    /**
     * 删除
     */
    topModuleDelete(item, index) {
      if (this.topList.length > 1) {
        this.topList.splice(index, 1)
      }
    },

    /**
     * 模块添加
     */
    moduleTopClick(item, index) {
      if (this.topList.length < 8) {
        this.topList.push(item)
      }
    },

    /**
     * 选择模块
     */
    selectClick(item) {
      if (!item.future && !this.isEdit) {
        this.$emit('select', item)
      }
    }
  }
}
</script>

<style lang="scss" scoped>

.nav-manager {
  position: absolute;
  top: 61px;
  right: 15px;
  background-color: white;
  box-shadow: 0px 8px 11px 1px rgba(0, 0, 0, 0.1);
  border-bottom-left-radius: 4px;
  border-bottom-right-radius: 4px;

  padding: 20px 15px 40px;

  &__content {
    position: relative;
  }

  &__handle {
    position: absolute;
    right: 20px;
    top: -5px;
  }

  .nav-section {
    &__title {
      font-weight: bold;
    }

    &__tips {
      color: #ccc;
      font-weight: normal;
    }

    &__content {
      margin-top: 20px;
    }
  }

  .nav-section + .nav-section {
    margin-top: 20px;
    border-top: 1px solid $xr-border-line-color;
    .nav-section__title {
      margin-top: 20px;
    }
  }

  .nav-section-item {
    text-align: center;
    width: 70px;
    height: 70px;
    margin: 10px;
    cursor: pointer;
    position: relative;

    &__icon {
      width: 40px;
      height: 40px;
      display: inline-block;
      line-height: 40px;
      border-radius: 4px;
      background-color: #F0F0F0;
      border-radius: 4px;

      i {
        font-size: 18px;
        color: $xr-color-primary;
      }
    }

    &__label {
      font-size: 13px;
      margin-top: 10px;
    }

    .el-icon-circle-plus,
    .el-icon-remove {
      color: #F94E4E;
      cursor: pointer;
    }
    .is-handle {
      position: absolute;
      right: 10px;
      top: -6px;
    }

    .span-future {
      position: absolute;
      top: -6px;
      left: 35px;
      font-size: 12px;
      background: #D9D9D9;
      display: inline-block;
      color: white;
      padding: 2px 3px;
      border-radius: 2px;
      white-space: nowrap;
      transform: scale(0.9);
    }

    &.is-future {
      cursor: initial;

      .nav-section-item__icon {
        i {
          color: #999;
        }
      }

      .nav-section-item__label {
        color: #666;
      }
    }

  }
}


</style>
