import { readonly, ref } from 'vue'
import type { Router } from 'vue-router'

export const NAVIGATION_OVERLAY_DELAY_MS = 200

const isPending = ref(false)
const isOverlayVisible = ref(false)

export function startNavigation(): void {}

export function endNavigation(): void {}

export function registerNavigationPending(_router: Router): void {}

export function useNavigationPending() {
  return {
    isPending: readonly(isPending),
    isOverlayVisible: readonly(isOverlayVisible),
    startNavigation,
    endNavigation,
  }
}
