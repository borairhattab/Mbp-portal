import { useEffect, useRef, useCallback } from 'react'

const TIMEOUT_MS = 30 * 60 * 1000  // 30 min → logout
const WARN_MS    = 28 * 60 * 1000  // 28 min → visa varning

const ACTIVITY_EVENTS = ['mousemove', 'mousedown', 'keydown', 'scroll', 'touchstart', 'click'] as const

export function useInactivityLogout(
  onLogout: () => void,
  onWarn: () => void,
  onWarnDismiss: () => void,
) {
  const logoutTimer = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)
  const warnTimer   = useRef<ReturnType<typeof setTimeout> | undefined>(undefined)

  const reset = useCallback(() => {
    clearTimeout(logoutTimer.current)
    clearTimeout(warnTimer.current)
    onWarnDismiss()

    warnTimer.current = setTimeout(() => onWarn(), WARN_MS)
    logoutTimer.current = setTimeout(() => onLogout(), TIMEOUT_MS)
  }, [onLogout, onWarn, onWarnDismiss])

  useEffect(() => {
    ACTIVITY_EVENTS.forEach(e => window.addEventListener(e, reset, { passive: true }))
    reset()
    return () => {
      ACTIVITY_EVENTS.forEach(e => window.removeEventListener(e, reset))
      clearTimeout(logoutTimer.current)
      clearTimeout(warnTimer.current)
    }
  }, [reset])
}
