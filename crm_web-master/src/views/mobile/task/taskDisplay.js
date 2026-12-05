import { formatLedgerDate } from '@/utils/ledgerFormat'

export const TASK_STATUSES = [
  { value: '1', label: '未开始' },
  { value: '2', label: '进行中' },
  { value: '5', label: '已完成' },
  { value: 'delayed', label: '已延期' }
]

export function taskStatus(task) {
  if (task.mainStatus || task.main_status) return task.mainStatus || task.main_status
  const option = TASK_STATUSES.find(item => item.value === String(task.status))
  return option ? option.label : '—'
}

export function taskDueDate(value) {
  if (!value || value === '0') return '未设置'
  return formatLedgerDate(/^\d+$/.test(String(value)) ? Number(value) : value)
}
