const assert = require('assert')
const fs = require('fs')
const path = require('path')
const vm = require('vm')

const createVue = fs.readFileSync(path.resolve(__dirname, '../src/views/crm/business/Create.vue'), 'utf8')
const script = createVue.match(/<script>([\s\S]*?)<\/script>/)[1]
  .replace(/^import[\s\S]*? from '[^']+'$/gm, '')
  .replace('export default', 'component =')
const { methods } = vm.runInNewContext(script, {
  component: null,
  XrCreate: {},
  CreateSections: {},
  CrmRelativeCell: {},
  XhBusinessStatus: {},
  XhProduct: {},
  WkFormItems: {},
  CustomFieldsMixin: {},
  isEmpty: value => value == null || (typeof value === 'string' && value.trim() === ''),
  console: { log() {} }
})

function form(money) {
  return {
    action: { type: 'save' },
    fieldForm: { money },
    fieldList: [[{ field: 'money', show: true, disabled: false }]],
    moneyFromProducts: false,
    $refs: { crmForm: { validate: callback => callback(true), validateField() {} }},
    $set: (object, key, value) => { object[key] = value },
    getSubmiteParams(fields, data) {
      return { money: data.money, ...data.product }
    },
    submiteParams(params) {
      return Object.assign(this, { submitted: params })
    }
  }
}

function changeProducts(context, total, product = [{ product_id: 1 }]) {
  methods.otherChange.call(context, { value: { product, total_price: total }}, { field: 'product', form_type: 'product' })
}

const automatic = form(undefined)
changeProducts(automatic, '360.00')
assert.strictEqual(automatic.fieldForm.money, 360)
changeProducts(automatic, '320.00')
assert.strictEqual(automatic.fieldForm.money, 320)
methods.saveClick.call(automatic)
assert.strictEqual(automatic.submitted.total_price, '320.00')
assert.strictEqual(Object.prototype.hasOwnProperty.call(automatic.submitted, 'money'), false)
changeProducts(automatic, 0, [])
assert.strictEqual(automatic.fieldForm.money, undefined)

const manual = form(undefined)
changeProducts(manual, '360.00')
manual.fieldForm.money = 0
methods.formChange.call(manual, { field: 'money' }, 0, 0)
changeProducts(manual, '320.00')
assert.strictEqual(manual.fieldForm.money, 0)
methods.saveClick.call(manual)
assert.strictEqual(manual.submitted.money, 0)
changeProducts(manual, 0, [])
assert.strictEqual(manual.fieldForm.money, 0)

const historical = form('0.00')
changeProducts(historical, '360.00')
assert.strictEqual(historical.fieldForm.money, '0.00')

const discountedToZero = form(undefined)
changeProducts(discountedToZero, '0.00')
assert.strictEqual(discountedToZero.fieldForm.money, 0)
assert.strictEqual(discountedToZero.moneyFromProducts, true)

const invalid = form(undefined)
changeProducts(invalid, 'NaN')
assert.strictEqual(invalid.fieldForm.money, undefined)

console.log('商机金额表单回归测试通过')
