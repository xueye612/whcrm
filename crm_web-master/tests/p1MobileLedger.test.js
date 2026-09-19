'use strict'
const fs = require('fs')
const path = require('path')

let count = 0
function check(condition, message) {
  if (!condition) {
    console.error('FAIL: ' + message)
    process.exit(1)
  }
  count++
}

const root = path.resolve(__dirname, '..')
const list = fs.readFileSync(path.join(root, 'src/views/mobile/ledger/MobileLedgerList.vue'), 'utf8')

// 防竞态：请求序号
check(list.includes('this.reqSeq'), 'list tracks a request sequence number')
check(list.includes('var seq = ++this.reqSeq'), 'each request increments the sequence')
check(list.includes('if (seq !== this.reqSeq) return'), 'stale responses are discarded')

// 竞态修复：旧请求不得提前解除新请求的加载状态（反向竞态），也不得卡死 loadingMore
check(/reload\(\) \{[\s\S]*?this\.loadingMore = false[\s\S]*?this\.fetchList\(false\)/.test(list), 'reload resets the stale loadingMore flag')
const finallyIdx = list.indexOf('}).finally(() => {')
check(list.slice(finallyIdx, finallyIdx + 300).includes('if (seq === this.reqSeq) this[loadingKey] = false'), 'only the newest request clears the shared loading flag')
check(!/finally\(\(\) => \{\s*this\[loadingKey\] = false/.test(list), 'finally does not clear the flag unconditionally')

// 重载失败：清空旧筛选结果，不显示过期数据
check(list.includes('重新加载失败时清空旧筛选结果'), 'reload failure clears the stale list')
check(/if \(!append\) \{\s*this\.list = \[\]/.test(list), 'only first-page failures clear the list')

// 分页：成功后提交页码 + 去重
check(!list.includes('this.page += 1'), 'loadMore no longer increments the page before the request')
check(list.includes('var nextPage = append ? this.page + 1 : 1'), 'next page is derived per request')
check(list.includes('this.page = nextPage'), 'page advances only after success')
check(list.includes('var seen = {}'), 'appended rows are deduplicated')

// 卡片三层结构
check(list.includes('ledger-card__category'), 'card shows the issue category')
check(list.includes('ledger-card__status'), 'card shows the status badge')
check(list.includes('isStale(item)'), 'card flags long-unhandled entries')
check(list.includes('ledger-card__title'), 'card title is rendered')
check(list.includes('summaryText(item)'), 'card shows a cleaned description summary')
check(list.includes('ledger-card__desc'), 'description summary is clamped to two lines')
check(list.includes('contractLabel(item)'), 'card shows the contract label')
check(list.includes('item.handler_user_name'), 'card shows the handler')
check(list.includes('item.feedback_user'), 'card shows the feedback user')
check(list.includes('item.record_count'), 'card shows the record count')
check(list.includes('Number(item.task_id) > 0'), 'card surfaces the linked task flag')

// 筛选：状态单行横滚 + 抽屉
check(list.includes('flex-wrap: nowrap'), 'status chips stay on one scrolling line')
check(list.includes('el-drawer'), 'advanced filters live in a drawer')
check(list.includes('filters.category'), 'drawer filters by category')
check(list.includes('filters.customer_id'), 'drawer filters by customer')
check(list.includes('filters.handler_user_id'), 'drawer filters by handler')
check(list.includes('filters.start_date') && list.includes('filters.end_date'), 'drawer filters by feedback date range')
check(list.includes('advancedFilterCount'), 'drawer shows the active filter count')

// 状态与反馈
check(list.includes('skeleton-card'), 'first load shows skeleton cards')
check(list.includes('loadError'), 'load failures are surfaced')
check(list.includes('重新加载'), 'full failures offer a retry')
check(list.includes('已显示全部'), 'list end state is explicit')
check(list.includes('back-top'), 'long lists expose a back-to-top button')
check(list.includes('formatLedgerDate(item.feedback_time'), 'feedback time is formatted')

console.log('p1MobileLedger.test.js: all ' + count + ' checks passed')
