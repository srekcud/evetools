import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { defineComponent, h } from 'vue'
import type { BeforeSendFn, CaptureResult } from 'posthog-js'
import { installAnalytics, reportComponentError } from '@/analytics/install'
import { analyticsConsentStorageKey } from '@/analytics/consent'
import { useAuthStore } from '@/stores/auth'
import { ApiError } from '@/services/api'
import type { User } from '@/types'

const CONSENT_KEY = analyticsConsentStorageKey('internal-user-id')

const library = vi.hoisted(() => ({ client: null as unknown }))

vi.mock('posthog-js', async () => {
  const { posthogDouble } = await import('./posthogDouble')
  library.client = posthogDouble()
  return { default: library.client }
})

type Double = ReturnType<typeof import('./posthogDouble').posthogDouble>

const PAGE = { template: '<div />' }
const failure = new Error('render failed')

const Failing = defineComponent({
  setup() {
    return () => h('button', {
      onClick: () => {
        throw failure
      },
    })
  },
})

function client(): Double {
  return library.client as Double
}

async function settle() {
  await vi.dynamicImportSettled()
  await flushPromises()
}

async function signedInApp(consent: 'granted' | 'denied') {
  localStorage.setItem(CONSENT_KEY, consent)
  setActivePinia(createPinia())
  installAnalytics(createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: PAGE }] }))
  useAuthStore().user = { id: 'internal-user-id' } as unknown as User
  await settle()
}

async function failInAComponent() {
  const wrapper = mount(Failing, { global: { config: { errorHandler: reportComponentError } } })
  await wrapper.get('button').trigger('click')
  await settle()
}

beforeEach(() => {
  vi.stubEnv('VITE_POSTHOG_KEY', 'phc_test')
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
  if (library.client !== null) Object.values(client()).forEach(method => method.mockClear())
})

describe('Error tracking', () => {
  it('captures unhandled errors and rejections but not console errors', async () => {
    await signedInApp('granted')

    expect(client().init.mock.calls[0]![1].capture_exceptions).toEqual({
      capture_unhandled_errors: true,
      capture_unhandled_rejections: true,
      capture_console_errors: false,
    })
  })

  it('forwards a component error once consent is given, and keeps it in the console', async () => {
    await signedInApp('granted')

    await failInAComponent()

    expect(client().captureException.mock.calls).toEqual([[failure]])
    expect(console.error).toHaveBeenCalledWith(failure)
  })

  it('sends nothing without consent', async () => {
    await signedInApp('denied')

    await failInAComponent()

    expect(client()?.captureException.mock.calls ?? []).toEqual([])
  })

  it('removes ids, query strings and server wording from the messages', async () => {
    await signedInApp('granted')
    const beforeSend = client().init.mock.calls[0]![1].before_send as BeforeSendFn
    const apiError = new ApiError('Character Pilot Name has no token', 403)

    const sent = beforeSend({
      uuid: 'event',
      event: '$exception',
      properties: {
        $exception_list: [
          { type: 'TypeError', value: 'no station 1035466617946 at /industry/projects?code=secret' },
          { type: apiError.name, value: apiError.message },
          { type: 'Error', value: 'Structure of Pilot Name is unreachable' },
        ],
      },
    } as CaptureResult)

    expect(sent?.properties.$exception_list).toEqual([
      { type: 'TypeError', value: 'no station :id at /industry/projects' },
      { type: 'ApiError', value: 'ApiError' },
      { type: 'Error', value: 'Error' },
    ])
  })
})
