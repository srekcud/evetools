import { readonly, ref } from 'vue'
import { isNavigationFailure, NavigationFailureType, type Router } from 'vue-router'

export const NAVIGATION_OVERLAY_DELAY_MS = 200

const isPending = ref(false)
const isOverlayVisible = ref(false)
let overlayTimer: ReturnType<typeof setTimeout> | null = null

function clearOverlayTimer(): void {
  if (overlayTimer !== null) {
    clearTimeout(overlayTimer)
    overlayTimer = null
  }
}

export function startNavigation(): void {
  if (isPending.value) return
  isPending.value = true
  overlayTimer = setTimeout(() => {
    overlayTimer = null
    isOverlayVisible.value = true
  }, NAVIGATION_OVERLAY_DELAY_MS)
}

export function endNavigation(): void {
  clearOverlayTimer()
  isPending.value = false
  isOverlayVisible.value = false
}

export function registerNavigationPending(router: Router): void {
  router.beforeEach(() => {
    startNavigation()
  })
  router.afterEach((_to, _from, failure) => {
    if (isNavigationFailure(failure, NavigationFailureType.cancelled)) return
    endNavigation()
  })
  router.onError(endNavigation)
}

export function useNavigationPending() {
  return {
    isPending: readonly(isPending),
    isOverlayVisible: readonly(isOverlayVisible),
    startNavigation,
    endNavigation,
  }
}
