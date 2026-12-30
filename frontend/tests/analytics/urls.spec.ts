import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import type { BeforeSendFn, CaptureResult } from 'posthog-js'
import { installAnalytics } from '@/analytics/install'
import { analyticsConsentStorageKey } from '@/analytics/consent'
import { trackEvent } from '@/analytics/trackEvent'
import { useAuthStore } from '@/stores/auth'
import type { User } from '@/types'

const CONSENT_KEY = analyticsConsentStorageKey('internal-user-id')

const library = vi.hoisted(() => ({ client: null as unknown }))

vi.mock('posthog-js', async () => {
  const { posthogDouble } = await import('./posthogDouble')
  library.client = posthogDouble()
  return { default: library.client }
})

type Double = ReturnType<typeof import('./posthogDouble').posthogDouble>

const PROJECT_ID = '7f1c2d3e-1111-2222-3333-444455556666'
const PAGE = { template: '<div />' }
const origin = window.location.origin

function client(): Double {
  return library.client as Double
}

async function settle() {
  await vi.dynamicImportSettled()
  await flushPromises()
}

function appRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', name: 'home', component: PAGE },
      { path: '/industry/projects/:id', name: 'industry-project', component: PAGE },
      { path: '/industry/stations/:locationId(\\d+)', name: 'industry-station', component: PAGE },
      { path: '/:pathMatch(.*)*', name: 'not-found', component: PAGE },
    ],
  })
}

async function signedInApp(consent: 'granted' | 'denied') {
  localStorage.setItem(CONSENT_KEY, consent)
  setActivePinia(createPinia())
  const router = appRouter()
  installAnalytics(router)
  useAuthStore().user = { id: 'internal-user-id' } as unknown as User
  await settle()
  return router
}

function beforeSend(): BeforeSendFn {
  return client().init.mock.calls[0]![1].before_send as BeforeSendFn
}

beforeEach(() => {
  vi.stubEnv('VITE_POSTHOG_KEY', 'phc_test')
  if (library.client !== null) Object.values(client()).forEach(method => method.mockClear())
})

describe('Page views', () => {
  it('sends the path template of a parametrised route, without the query string', async () => {
    const router = await signedInApp('granted')

    await router.push(`/industry/projects/${PROJECT_ID}?tab=sales`)
    await settle()

    expect(client().capture.mock.calls).toEqual([['$pageview', {
      route_name: 'industry-project',
      $current_url: `${origin}/industry/projects/:id`,
      $pathname: '/industry/projects/:id',
    }]])
  })

  it('sends the current page as soon as consent is given', async () => {
    const router = await signedInApp('denied')
    await router.push('/industry/stations/60003760')
    const { useAnalyticsStore } = await import('@/stores/analytics')

    useAnalyticsStore().accept()
    await settle()

    expect(client().capture).toHaveBeenCalledWith('$pageview', expect.objectContaining({ $pathname: '/industry/stations/:locationId' }))
  })
})

describe('Outgoing events', () => {
  it('carry no id, query string or title in any URL property', async () => {
    await signedInApp('granted')

    const sent = beforeSend()({
      uuid: 'event',
      event: '$identify',
      properties: {
        $current_url: `${origin}/industry/projects/${PROJECT_ID}?code=secret`,
        $pathname: `/industry/projects/${PROJECT_ID}`,
        $referrer: `${origin}/industry/stations/60003760`,
        $session_entry_url: `${origin}/unknown/95465499`,
        $prev_pageview_pathname: `/industry/projects/${PROJECT_ID}`,
        $referring_domain: '$direct',
        title: 'Thanatos of Pilot Name',
      },
      $set_once: { $initial_referrer: 'https://login.eveonline.com/v2/oauth?state=secret', $initial_current_url: `${origin}/industry/projects/${PROJECT_ID}` },
    } as CaptureResult)

    expect(sent).toEqual({
      uuid: 'event',
      event: '$identify',
      properties: {
        $current_url: `${origin}/industry/projects/:id`,
        $pathname: '/industry/projects/:id',
        $referrer: `${origin}/industry/stations/:locationId`,
        $session_entry_url: `${origin}/unknown/:id`,
        $prev_pageview_pathname: '/industry/projects/:id',
        $referring_domain: '$direct',
      },
      $set_once: { $initial_referrer: 'https://login.eveonline.com/v2/oauth', $initial_current_url: `${origin}/industry/projects/:id` },
    })
  })

  it('are dropped once consent is withdrawn', async () => {
    await signedInApp('granted')
    const { useAnalyticsStore } = await import('@/stores/analytics')

    useAnalyticsStore().refuse()

    expect(beforeSend()({ uuid: 'event', event: '$snapshot', properties: {} } as CaptureResult)).toBeNull()
  })
})

describe('trackEvent', () => {
  it('sends nothing without consent', async () => {
    await signedInApp('denied')

    trackEvent('appraisal_run', {})
    await settle()

    expect(client()?.capture.mock.calls ?? []).toEqual([])
  })

  it('captures the event once consent is given', async () => {
    await signedInApp('granted')

    trackEvent('manual_sync_requested', { sync_type: 'pve' })
    await settle()

    expect(client().capture.mock.calls).toEqual([['manual_sync_requested', { sync_type: 'pve' }]])
  })
})
