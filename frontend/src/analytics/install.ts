import { watch } from 'vue'
import type { Router } from 'vue-router'
import { useAnalyticsStore } from '@/stores/analytics'
import { useAuthStore } from '@/stores/auth'

export function installAnalytics(router: Router): void {
  const authStore = useAuthStore()
  const analyticsStore = useAnalyticsStore()
  analyticsStore.attachRouter(router)
  watch(() => authStore.user?.id ?? null, analyticsStore.setUser, { immediate: true, flush: 'sync' })
  router.afterEach((to, _from, failure) => {
    if (!failure) analyticsStore.capturePageview(to)
  })
}

export function reportComponentError(error: unknown): void {
  console.error(error)
  useAnalyticsStore().captureException(error)
}
