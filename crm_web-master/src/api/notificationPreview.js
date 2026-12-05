export async function readNotificationPreview(token) {
  const response = await fetch(window.BASE_URL + 'admin/notificationPreview/read', {
    method: 'POST',
    headers: { 'Content-Type': 'text/plain;charset=UTF-8' },
    body: JSON.stringify({ token }),
    credentials: 'omit',
    cache: 'no-store',
    redirect: 'error',
    referrerPolicy: 'no-referrer'
  })

  if (response.status >= 400 && response.status < 500) return null
  if (!response.ok) throw new Error('Notification preview request failed')

  const result = await response.json()
  if (result.code >= 400 && result.code < 500) return null
  if (result.code !== 200 || !result.data) throw new Error('Unexpected notification preview response')
  return result.data
}
