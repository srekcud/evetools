import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { CaptureResult, PostHog, Properties } from 'posthog-js'
import type { RouteLocationNormalizedLoaded, Router } from 'vue-router'
import { analyticsConsentStorageKey, readAnalyticsConsent, writeAnalyticsConsent, type AnalyticsConsent } from '@/analytics/consent'
import { posthogOptions } from '@/analytics/options'
import { replayOptions, routerAddressSanitiser } from '@/analytics/replay'
import { pagePath, pageQuery, routeTemplate, sanitiseEvent } from '@/analytics/urls'

const DEFAULT_POSTHOG_HOST = 'https://eu.i.posthog.com'

export const useAnalyticsStore = defineStore('analytics', () => {
  const projectKey = import.meta.env.VITE_POSTHOG_KEY ?? ''
  const apiHost = import.meta.env.VITE_POSTHOG_HOST || DEFAULT_POSTHOG_HOST
  const isAvailable = projectKey !== ''

  const consent = ref<AnalyticsConsent | null>(null)
  const userId = ref<string | null>(null)
  const needsChoice = computed(() => isAvailable && userId.value !== null && consent.value === null)

  let library: Promise<PostHog> | null = null
  let client: PostHog | null = null
  let router: Router | null = null
  let lastPagePath: string | null = null

  function isCapturing(): boolean {
    return isAvailable && consent.value === 'granted' && userId.value !== null
  }

  function beforeSend(event: CaptureResult | null): CaptureResult | null {
    if (event === null || router === null || !isCapturing()) return null
    return sanitiseEvent(router, event)
  }

  function attachRouter(appRouter: Router): void {
    router = appRouter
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
        posthog.init(projectKey, posthogOptions(apiHost, beforeSend, replayOptions(routerAddressSanitiser(() => router))))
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
      posthog.startSessionRecording()
    })
  }

  function capture(name: string, properties: Properties): void {
    void withClient(posthog => {
      posthog.capture(name, properties)
    })
  }

  function captureException(error: unknown): void {
    void withClient(posthog => {
      posthog.captureException(error)
    })
  }

  function capturePageview(route: RouteLocationNormalizedLoaded): void {
    const template = routeTemplate(route)
    if (template === null || !isCapturing()) return
    const path = pagePath(template, route.query)
    if (path === lastPagePath) return
    lastPagePath = path
    const { tab, page } = pageQuery(route.query)
    capture('$pageview', {
      route_name: route.name,
      ...(tab === undefined ? {} : { page_tab: tab }),
      ...(page === undefined ? {} : { help_page: page }),
      $current_url: `${window.location.origin}${path}`,
      $pathname: path,
    })
  }

  function setUser(id: string | null): void {
    if (id === userId.value) return
    if (userId.value !== null) {
      client?.stopSessionRecording()
      client?.reset()
    }
    userId.value = id
    lastPagePath = null
    consent.value = id === null ? null : readAnalyticsConsent(id)
    identifyUser()
  }

  function withdraw(): void {
    client?.opt_out_capturing()
    client?.stopSessionRecording()
    client?.reset()
    client?.opt_out_capturing()
  }

  function choose(choice: AnalyticsConsent): void {
    if (userId.value === null) return
    writeAnalyticsConsent(userId.value, choice)
    consent.value = choice
  }

  function accept(): void {
    choose('granted')
    lastPagePath = null
    identifyUser()
    if (router !== null) capturePageview(router.currentRoute.value)
  }

  function refuse(): void {
    choose('denied')
    withdraw()
  }

  window.addEventListener('storage', event => {
    if (userId.value === null || event.key !== analyticsConsentStorageKey(userId.value)) return
    consent.value = readAnalyticsConsent(userId.value)
    if (consent.value === 'granted') identifyUser()
    else withdraw()
  })

  return { isAvailable, consent, needsChoice, setUser, attachRouter, capture, captureException, capturePageview, accept, refuse }
})
