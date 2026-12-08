import request from '@/utils/request'

const jsonPost = (url, data) => request({
  url,
  method: 'post',
  data,
  headers: { 'Content-Type': 'application/json;charset=UTF-8' }
})

export function workServerIndexAPI(data) {
  return jsonPost('work/server/index', data)
}

export function workServerReadAPI(data) {
  return jsonPost('work/server/read', data)
}

export function workServerSaveAPI(data) {
  const { platform, ...payload } = data
  return jsonPost('work/server/save', { ...payload, server_platform: platform })
}

export function workServerUpdateAPI(data) {
  const { platform, ...payload } = data
  return jsonPost('work/server/update', { ...payload, server_platform: platform })
}

export function workServerArchiveAPI(data) {
  return jsonPost('work/server/archive', data)
}

export function workServerDeleteAPI(data) {
  return jsonPost('work/server/delete', data)
}
