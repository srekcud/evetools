import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { PostHog } from 'posthog-js'
import { ANALYTICS_CONSENT_STORAGE_KEY, readAnalyticsConsent, writeAnalyticsConsent } from '@/analytics/consent'
import { posthogOptions } from '@/analytics/options'

const DEFAULT_POSTHOG_HOST = 'https://eu.i.posthog.com'

export const useAnalyticsStore = defineStore('analytics', () => {
  const projectKey = import.meta.env.VITE_POSTHOG_KEY ?? ''
  const apiHost = import.meta.env.VITE_POSTHOG_HOST || DEFAULT_POSTHOG_HOST
  const isAvailable = projectKey !== ''

  const consent = ref(readAnalyticsConsent())
  const userId = ref<string | null>(null)
  const needsChoice = computed(() => isAvailable && userId.value !== null && consent.value === null)

  let library: Promise<PostHog> | null = null
  let client: PostHog | null = null

  function isCapturing(): boolean {
    return isAvailable && consent.value === 'granted' && userId.value !== null
  }

  function loadLibrary(): Promise<PostHog> {
    library ??= import('posthog-js').then(module => module.default).catch((error: unknown) => {
      library = null
      throw error
    })
    return library
  }

  async function withClient(action: (posthog: PostHog) => void): Promise<void> {
    if (!isCapturing()) return
    try {
      const posthog = await loadLibrary()
      if (!isCapturing()) return
      if (client === null) {
        posthog.init(projectKey, posthogOptions(apiHost))
        client = posthog
      }
      action(client)
    } catch (error) {
      console.error('Failed to send to the analytics service:', error)
    }
  }

  function identifyUser(): void {
    const id = userId.value
    if (id === null) return
    void withClient(posthog => {
      posthog.opt_in_capturing({ captureEventName: false })
      posthog.identify(id)
    })
  }

  function setUser(id: string | null): void {
    if (id === userId.value) return
    if (userId.value !== null) client?.reset()
    userId.value = id
    identifyUser()
  }

  function withdraw(): void {
    client?.opt_out_capturing()
    client?.reset()
  }

  function accept(): void {
    writeAnalyticsConsent('granted')
    consent.value = 'granted'
    identifyUser()
  }

  function refuse(): void {
    writeAnalyticsConsent('denied')
    consent.value = 'denied'
    withdraw()
  }

  window.addEventListener('storage', event => {
    if (event.key !== ANALYTICS_CONSENT_STORAGE_KEY) return
    consent.value = readAnalyticsConsent()
    if (consent.value === 'granted') identifyUser()
    else withdraw()
  })

  return { isAvailable, consent, needsChoice, setUser, accept, refuse }
})
