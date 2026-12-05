'use strict'

const assert = require('assert')
const fs = require('fs')
const path = require('path')
const vm = require('vm')

// Vue 2.5's browser scheduler leaves a MessagePort open on Node 18.
const messageChannel = global.MessageChannel
global.MessageChannel = undefined
const compiler = require('vue-template-compiler')
global.MessageChannel = messageChannel

const root = path.resolve(__dirname, '..')
const read = file => fs.readFileSync(path.join(root, file), 'utf8')

let request
let response
const apiSource = read('src/api/notificationPreview.js').replace('export async function', 'async function')
const readNotificationPreview = vm.runInNewContext(apiSource + '\nreadNotificationPreview', {
  window: { BASE_URL: '/api/' },
  fetch: async (url, options) => {
    request = { url, options }
    return response
  }
})

const component = compiler.parseComponent(read('src/views/notice/NotificationPreview.vue'))
assert.deepStrictEqual(compiler.compile(component.template.content).errors, [])
assert(!component.template.content.includes('v-html'))

const pending = new Map()
const pageSource = component.script.content.replace(/^import .*$/gm, '').replace('export default', 'page =')
const context = {
  readNotificationPreview(token) {
    return new Promise(resolve => pending.set(token, resolve))
  },
  buildLedgerRedirectPath(id) {
    return '/ledger/redirect/' + id
  }
}
vm.runInNewContext(pageSource, context)
const page = context.page

function previewPage(token) {
  const instance = Object.assign(page.data(), { token })
  instance.loadPreview = page.methods.loadPreview.bind(instance)
  return instance
}

async function run() {
  response = {
    status: 200,
    ok: true,
    json: async () => ({ code: 200, data: { type: 'task', id: 27 } })
  }
  assert.deepStrictEqual(await readNotificationPreview('signed.preview'), { type: 'task', id: 27 })
  assert.strictEqual(request.url, '/api/admin/notificationPreview/read')
  assert.strictEqual(request.options.body, '{"token":"signed.preview"}')
  assert.strictEqual(request.options.headers['Content-Type'], 'text/plain;charset=UTF-8')
  assert.strictEqual(request.options.method, 'POST')
  assert.strictEqual(request.options.credentials, 'omit')
  assert.strictEqual(request.options.cache, 'no-store')
  assert.strictEqual(request.options.referrerPolicy, 'no-referrer')
  assert.strictEqual(request.options.redirect, 'error')

  response = { status: 404, ok: false }
  assert.strictEqual(await readNotificationPreview('expired'), null)
  response = { status: 200, ok: true, json: async () => ({ code: 404 }) }
  assert.strictEqual(await readNotificationPreview('expired'), null)
  response = { status: 500, ok: false }
  await assert.rejects(readNotificationPreview('signed.preview'), /request failed/)

  const instance = previewPage('old')
  const old = instance.loadPreview(instance.token)
  instance.token = 'current'
  const current = instance.loadPreview(instance.token)
  pending.get('current')({ type: 'task', id: 27 })
  await current
  pending.get('old')({ type: 'ledger', id: 15 })
  await old
  assert.strictEqual(instance.state, 'ready')
  assert.strictEqual(instance.preview.id, 27)
  const taskRoute = page.computed.detailRoute.call(instance)
  assert.strictEqual(taskRoute.path, '/project/workbench')
  assert.strictEqual(JSON.stringify(taskRoute.query), '{"task_id":"27"}')

  instance.token = 'ledger'
  const ledger = instance.loadPreview(instance.token)
  pending.get('ledger')({ type: 'ledger', id: 15 })
  await ledger
  assert.strictEqual(page.computed.detailRoute.call(instance), '/ledger/redirect/15')

  instance.token = 'invalid'
  const invalid = instance.loadPreview(instance.token)
  pending.get('invalid')(null)
  await invalid
  assert.strictEqual(instance.state, 'invalid')
  assert.strictEqual(instance.preview, null)
  await instance.loadPreview(['duplicate', 'token'])
  assert.strictEqual(instance.state, 'invalid')

  console.log('notificationPreview.test.js: all checks passed')
}

run().catch(error => {
  console.error(error)
  process.exitCode = 1
})
