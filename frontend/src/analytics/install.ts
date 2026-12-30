import { watch } from 'vue'
import { useAnalyticsStore } from '@/stores/analytics'
import { useAuthStore } from '@/stores/auth'

export function installAnalytics(): void {
  const authStore = useAuthStore()
  const analyticsStore = useAnalyticsStore()
  watch(() => authStore.user?.id ?? null, analyticsStore.setUser, { immediate: true, flush: 'sync' })
}
