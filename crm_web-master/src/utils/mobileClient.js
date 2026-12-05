export function isMobileClient() {
  if (typeof window === 'undefined') return false
  const ua = navigator.userAgent || ''
  const mobileUa = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini|Mobile|mobile/i.test(ua)
  const touchTablet = /Macintosh/i.test(ua) && navigator.maxTouchPoints > 1
  return mobileUa || touchTablet || window.innerWidth <= 768
}

export function hasLedgerIndexAuth(authInfo) {
  return !!(authInfo && authInfo.ledger && authInfo.ledger.ledger && authInfo.ledger.ledger.index)
}

export function hasLedgerSaveAuth(authInfo) {
  return !!(authInfo && authInfo.ledger && authInfo.ledger.ledger && authInfo.ledger.ledger.save)
}

export function hasTaskAuth(authInfo) {
  return !!(authInfo && authInfo.project)
}

export function resolveMobileLedgerPath(authInfo) {
  if (isMobileClient() && hasLedgerIndexAuth(authInfo)) {
    return '/m/ledger'
  }
  return ''
}

export function resolveMobileHomePath(authInfo) {
  if (!isMobileClient()) return ''
  if (hasLedgerIndexAuth(authInfo)) return '/m/ledger'
  if (hasTaskAuth(authInfo)) return '/m/task'
  if (hasLedgerSaveAuth(authInfo)) return '/m/ledger/quick'
  return ''
}

function safeRedirect(redirect) {
  if (typeof redirect !== 'string' || !redirect.startsWith('/') || redirect.startsWith('//')) return ''
  const path = redirect.split(/[?#]/, 1)[0]
  let decodedPath
  try {
    decodedPath = decodeURIComponent(path)
  } catch (_) {
    return ''
  }
  const hasUnsafeCharacters = value => [...value].some(char => char === '\\' || char.charCodeAt(0) < 32 || char.charCodeAt(0) === 127)
  if (hasUnsafeCharacters(redirect) || hasUnsafeCharacters(decodedPath) || decodedPath.startsWith('//')) return ''
  if (decodedPath.split('/').some(part => part === '.' || part === '..')) return ''
  if (/^\/(?:login|welcome|preview|notice\/preview|file\/preview)(?:\/|$)/i.test(decodedPath)) return ''
  return redirect
}

export function resolvePostLoginPath(redirect, authInfo) {
  const target = safeRedirect(redirect)
  if (target && target !== '/') return target
  const mobilePath = resolveMobileHomePath(authInfo)
  if (mobilePath) return mobilePath
  return '/'
}

export function resolveDefaultHomePath(fallback, authInfo) {
  const mobilePath = resolveMobileHomePath(authInfo)
  if (mobilePath) return mobilePath
  return fallback || '/'
}
