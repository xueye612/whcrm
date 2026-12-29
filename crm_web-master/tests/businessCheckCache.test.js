'use strict'
/**
 * 客户列表商机弹层缓存回归测试（对应 GIM 二次复核返修单）。
 *
 * 加载真实组件 BusinessCheck.vue 的 options（提取 <script> 并注入 mock 的
 * mapGetters / crmCustomerQueryBusinessAPI），在 Node 中驱动 watch/methods/computed，
 * 覆盖返修单列出的验收场景。属组件逻辑模拟测试，非浏览器实测：
 * 真实页面行为仍需登录后在客户列表人工验收。
 *
 * 场景：
 *   1. 翻页后不显示上一客户的商机（列表整批替换、实例复用换行）
 *   2. 迟到响应不覆盖当前客户（写回所属行缓存）
 *   3. 同一客户刷新后缓存失效（新行对象重新请求）
 *   4. 失败释放请求锁，下次打开可重试
 *   5. 空结果不重复请求（[] 表示已请求无数据）
 *   6. 同一批数据重复开启走缓存
 *   7. 无权限不请求
 *   8. 固定列双份单元格共享一次请求
 */
const fs = require('fs')
const path = require('path')

const check = (cond, msg) => {
  if (!cond) throw new Error('FAIL: ' + msg)
  check.count++
}
check.count = 0


const componentSource = fs.readFileSync(
  path.resolve(__dirname, '../src/views/crm/customer/components/BusinessCheck.vue'),
  'utf8'
)
const indexSource = fs.readFileSync(
  path.resolve(__dirname, '../src/views/crm/customer/index.vue'),
  'utf8'
)
const tableMixinSource = fs.readFileSync(
  path.resolve(__dirname, '../src/views/crm/mixins/Table.js'),
  'utf8'
)

// ===== 源码接线断言 =====
check(indexSource.includes(':key="listBatchId + \'-\' + scope.row.customer_id"'), 'index.vue：弹层 key 由批次标识与客户 ID 组成，翻页/刷新关闭旧弹层')
check(indexSource.includes('listBatchId'), 'index.vue：使用列表批次标识')
check(tableMixinSource.includes('this.listBatchId++'), 'Table.js：客户列表整批替换成功后递增批次标识')
check(!indexSource.includes('.__vue__') && !indexSource.includes('showPopper'), 'index.vue：不残留 __vue__/showPopper 手动控制')
check(tableMixinSource.includes('element.businessDetail = null'), 'Table.js：行初始化 businessDetail 缓存字段')
check(tableMixinSource.includes('element.businessDetailPending = false'), 'Table.js：行初始化请求锁字段')

// ===== 加载真实组件 options =====
const scriptBody = componentSource.match(/<script>([\s\S]*?)<\/script>/)[1]
  .replace(/^import[^\n]*$/gm, '')
  .replace('export default', 'module.exports =')

const loadOptions = api => {
  const mapGetters = keys => keys.reduce((m, k) => {
    m[k] = function() { return this.$store.getters[k] }
    return m
  }, {})
  const factory = new Function('mapGetters', 'crmCustomerQueryBusinessAPI', 'module', scriptBody)
  const mod = { exports: {}}
  factory(mapGetters, api, mod)
  return mod.exports
}

const makeRow = (customerId, count) => ({
  customer_id: customerId,
  customerName: '客户' + customerId,
  business_count: count,
  show: false,
  // 模拟 Table.js getList 的行初始化（真实行字段由混入写入）
  businessDetail: null,
  businessDetailPending: false
})

const createApi = () => {
  const calls = []
  const inflight = []
  const api = params => {
    calls.push(params.customer_id)
    return new Promise((resolve, reject) => inflight.push({ id: params.customer_id, resolve, reject }))
  }
  return { api, calls, inflight }
}

// 组件实例外壳：props(this.data/$store) + 计算属性直连真实组件代码
const createInstance = (options, row, allowed) => {
  const self = {
    $store: { getters: { crm: { business: { index: allowed !== false }}}},
    data: { row }
  }
  Object.defineProperty(self, 'crm', { get: () => options.computed.crm.call(self) })
  Object.defineProperty(self, 'list', { get: () => options.computed.list.call(self) })
  Object.defineProperty(self, 'loading', { get: () => options.computed.loading.call(self) })
  Object.defineProperty(self, 'canShowIndex', { get: () => options.computed.canShowIndex.call(self) })
  Object.keys(options.methods || {}).forEach(name => {
    self[name] = options.methods[name].bind(self)
  })
  return {
    self,
    open() { options.watch.show.call(self, true) },
    close() { options.watch.show.call(self, false) },
    // 模拟翻页/换行：Element 未设 row-key 时按位置复用实例
    swapRow(nextRow) { self.data.row = nextRow }
  }
}

const tick = () => new Promise(r => setTimeout(r, 0))

async function main() {
  // ===== 场景 1：翻页后展示当前客户，无残留 =====
  {
    const { api, calls, inflight } = createApi()
    const options = loadOptions(api)
    const row2 = makeRow(2, 2)
    const inst = createInstance(options, row2)
    inst.open()
    check(calls.join() === '2', '首次打开请求客户 2')
    inflight[0].resolve({ data: { list: [{ business_id: 20, name: 'DEAL-2' }] }})
    await tick()
    check(inst.self.list.length === 1 && inst.self.list[0].business_id === 20, '客户 2 展示自己的商机')
    inst.close()
    // 翻页：整批替换数据，第二行变成客户 102，组件实例复用
    const row102 = makeRow(102, 1)
    inst.swapRow(row102)
    check(inst.self.list.length === 0, '翻页后新行不显示上一客户的商机（计算属性读当前行）')
    inst.open()
    check(calls.join() === '2,102', '打开新行请求客户 102（不请求 2）')
    inflight[1].resolve({ data: { list: [{ business_id: 1020, name: 'DEAL-102' }] }})
    await tick()
    check(inst.self.list[0].business_id === 1020, '点击详情得到 1020（归属客户 102）')
  }

  // ===== 场景 2：迟到响应不覆盖当前客户 =====
  {
    const { api, calls, inflight } = createApi()
    const options = loadOptions(api)
    const row2 = makeRow(2, 2)
    const inst = createInstance(options, row2)
    inst.open() // 客户 2 请求挂起（模拟 1600ms 延迟）
    inst.close()
    const row102 = makeRow(102, 1)
    inst.swapRow(row102)
    inst.open() // 客户 102 请求（模拟 30ms 先返回）
    check(calls.join() === '2,102', '换行后请求客户 102')
    inflight[1].resolve({ data: { list: [{ business_id: 1020, name: 'DEAL-102' }] }})
    await tick()
    check(inst.self.list[0].business_id === 1020, '先展示 DEAL-102')
    inflight[0].resolve({ data: { list: [{ business_id: 20, name: 'DEAL-2' }] }}) // 迟到的客户 2 响应
    await tick()
    check(inst.self.list[0].business_id === 1020, '迟到响应不覆盖当前客户展示')
    check(row2.businessDetail[0].business_id === 20, '迟到响应仅写回客户 2 自己的行缓存')
    check(row102.businessDetail[0].business_id === 1020, '客户 102 行缓存不受影响')
  }

  // ===== 场景 2b：弹层打开期间同 ID 行被替换（新批次，模拟 GIM 三次复核场景）=====
  {
    const { api, calls, inflight } = createApi()
    const options = loadOptions(api)
    const rowA = makeRow(15, 1)
    const inst = createInstance(options, rowA)
    inst.open() // 弹层打开，客户 15 请求挂起
    check(calls.join() === '15' && rowA.businessDetailPending === true, '打开时请求客户 15 且请求锁生效')
    // 保持弹层打开，整批替换后同位置仍是客户 15（新批次行：show=false、缓存 null）
    const rowB = makeRow(15, 1)
    inst.swapRow(rowB)
    check(inst.self.list.length === 0, '新批次行缓存为 null，不展示旧数据')
    check(rowA.businessDetailPending === true, '旧行请求锁与展示互不影响')
    // key 重建后重新打开（只请求一次）
    inst.open()
    check(calls.join() === '15,15', '重新打开仅请求一次客户 15')
    check(rowB.businessDetailPending === true, '新行请求锁生效')
    inflight[1].resolve({ data: { list: [{ business_id: 1500, name: 'DEAL-15-new' }] }})
    await tick()
    check(inst.self.list[0].business_id === 1500, '展示新批次返回的商机')
    inflight[0].resolve({ data: { list: [{ business_id: 150, name: 'DEAL-15-old' }] }}) // 旧批次迟到响应
    await tick()
    check(inst.self.list[0].business_id === 1500, '旧批次迟到响应不覆盖新内容')
    check(rowA.businessDetail[0].business_id === 150, '旧响应写回旧批次行缓存')
    check(rowB.businessDetail[0].business_id === 1500, '新批次行缓存正确')
  }

  // ===== 场景 3：同一客户刷新后缓存失效 =====
  {
    const calls = []
    const api = params => {
      calls.push(params.customer_id)
      return Promise.resolve({ data: { list: [{ business_id: 70, name: 'DEAL-7' }] }})
    }
    const options = loadOptions(api)
    const rowOld = makeRow(7, 1)
    const inst = createInstance(options, rowOld)
    inst.open()
    await tick()
    check(inst.self.list[0].business_id === 70, '首次展示 DEAL-7')
    // 刷新列表：同一客户的新行对象（缓存字段重新初始化）
    const rowFresh = makeRow(7, 1)
    inst.swapRow(rowFresh)
    check(inst.self.list.length === 0, '刷新后同 ID 新行不使用旧对象缓存')
    inst.open()
    await tick()
    check(calls.join() === '7,7', '刷新后重新请求同一客户')
    check(inst.self.list[0].business_id === 70, '刷新后展示新数据')
  }

  // ===== 场景 4：失败释放请求锁可重试 =====
  {
    const calls = []
    const responses = [
      Promise.reject(new Error('network')),
      Promise.resolve({ data: { list: [{ business_id: 90, name: 'DEAL-9' }] }})
    ]
    const api = params => { calls.push(params.customer_id); return responses.shift() }
    const options = loadOptions(api)
    const row = makeRow(9, 1)
    const inst = createInstance(options, row)
    inst.open()
    await tick()
    check(row.businessDetailPending === false && row.businessDetail === null, '失败释放锁且不写缓存')
    inst.open()
    await tick()
    check(calls.length === 2, '失败后再次打开重新请求')
    check(inst.self.list[0].business_id === 90, '重试成功后展示')
  }

  // ===== 场景 5：空结果不重复请求 =====
  {
    const calls = []
    const api = params => { calls.push(params.customer_id); return Promise.resolve({ data: { list: [] }}) }
    const options = loadOptions(api)
    const row = makeRow(11, 2)
    const inst = createInstance(options, row)
    inst.open()
    await tick()
    check(Array.isArray(row.businessDetail) && row.businessDetail.length === 0, '空结果写入 []（已请求无数据）')
    inst.close()
    inst.open()
    await tick()
    check(calls.length === 1, '空结果重开不重复请求')
  }

  // ===== 场景 6：同一批数据重复开启走缓存 =====
  {
    const calls = []
    const api = params => { calls.push(params.customer_id); return Promise.resolve({ data: { list: [] }}) }
    const options = loadOptions(api)
    const row = makeRow(12, 1)
    row.businessDetail = [{ business_id: 120, name: 'DEAL-12' }]
    const inst = createInstance(options, row)
    inst.open()
    await tick()
    check(calls.length === 0, '已有缓存不请求')
    check(inst.self.list[0].business_id === 120, '直接展示缓存数据')
  }

  // ===== 场景 7：无权限不请求 =====
  {
    const calls = []
    const api = params => { calls.push(params.customer_id); return Promise.resolve({ data: { list: [] }}) }
    const options = loadOptions(api)
    const row = makeRow(13, 1)
    const inst = createInstance(options, row, false)
    inst.open()
    await tick()
    check(calls.length === 0, '无商机查看权限不发起请求')
  }

  // ===== 场景 8：固定列双份单元格共享一次请求 =====
  {
    const { api, calls, inflight } = createApi()
    const options = loadOptions(api)
    const row = makeRow(14, 2)
    const main = createInstance(options, row)
    const fixedCopy = createInstance(options, row) // 固定列副本：同一行对象
    main.open()
    check(calls.length === 1, '主表格发起一次请求')
    check(main.self.loading === true && fixedCopy.self.loading === true, '两份单元格共享行请求锁')
    fixedCopy.open() // 请求进行中打开副本
    check(calls.length === 1, '请求锁阻止副本重复请求')
    inflight[0].resolve({ data: { list: [{ business_id: 140, name: 'DEAL-14' }] }})
    await tick()
    check(fixedCopy.self.list[0].business_id === 140 && main.self.list[0].business_id === 140, '两份单元格展示同一行缓存')
    check(main.self.loading === false, '完成后行请求锁复位')
  }

  console.log('businessCheckCache.test.js: all ' + check.count + ' checks passed')
}

main().then(() => process.exit(0), err => {
  console.error('' + err)
  process.exit(1)
})
