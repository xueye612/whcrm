export function getMobileViewportWidth() {
  if (typeof window === 'undefined') return 0
  if (window.visualViewport && window.visualViewport.width > 0) {
    return Math.round(window.visualViewport.width)
  }
  return Math.round(window.innerWidth)
}

export function getMobileViewportHeight() {
  if (typeof window === 'undefined') return 0
  if (window.visualViewport && window.visualViewport.height > 0) {
    return Math.round(window.visualViewport.height)
  }
  return Math.round(window.innerHeight)
}

export function bindMobileViewport(rootEl, isActive = () => true) {
  const viewport = window.visualViewport
  let previousHeight
  let focusFrame
  const run = () => {
    const height = getMobileViewportHeight()
    rootEl.style.setProperty('--mvw', `${getMobileViewportWidth()}px`)
    rootEl.style.setProperty('--mvh', `${height}px`)
    rootEl.style.setProperty('--mvx', `${viewport ? viewport.offsetLeft : 0}px`)
    rootEl.style.setProperty('--mvy', `${viewport ? viewport.offsetTop : 0}px`)
    rootEl.classList.toggle('is-short-viewport', height < 360)
    const field = document.activeElement
    if (isActive() && height < previousHeight && field && rootEl.contains(field) && field.matches('input, textarea')) {
      window.cancelAnimationFrame(focusFrame)
      focusFrame = window.requestAnimationFrame(() => {
        if (document.activeElement === field) field.scrollIntoView({ block: 'nearest' })
      })
    }
    previousHeight = height
  }
  run()
  window.addEventListener('resize', run)
  window.addEventListener('orientationchange', run)
  if (viewport) {
    viewport.addEventListener('resize', run)
    viewport.addEventListener('scroll', run)
  }
  return () => {
    window.cancelAnimationFrame(focusFrame)
    window.removeEventListener('resize', run)
    window.removeEventListener('orientationchange', run)
    if (viewport) {
      viewport.removeEventListener('resize', run)
      viewport.removeEventListener('scroll', run)
    }
  }
}
