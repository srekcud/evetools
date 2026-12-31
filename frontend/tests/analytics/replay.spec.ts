import { beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { installAnalytics } from '@/analytics/install'
import { analyticsConsentStorageKey } from '@/analytics/consent'
import { useAnalyticsStore } from '@/stores/analytics'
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

const PAGE = { template: '<div />' }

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
  installAnalytics(createRouter({
    history: createMemoryHistory(),
    routes: [{ path: '/', component: PAGE }, { path: '/industry/projects/:id', component: PAGE }],
  }))
  useAuthStore().user = { id: 'internal-user-id' } as unknown as User
  await settle()
}

function initOptions() {
  return client().init.mock.calls[0]![1]
}

function maskedAttribute(name: string, value: string, tag = 'div'): string {
  return initOptions().session_recording.maskAttributeFn(name, value, document.createElement(tag))
}

beforeEach(() => {
  vi.stubEnv('VITE_POSTHOG_KEY', 'phc_test')
  if (library.client !== null) Object.values(client()).forEach(method => method.mockClear())
})

describe('Session replay', () => {
  it('masks every text and input and records no console log', async () => {
    await signedInApp('granted')

    expect(initOptions()).toEqual(expect.objectContaining({
      disable_session_recording: false,
      enable_recording_console_log: false,
      session_recording: expect.objectContaining({ maskAllInputs: true, maskTextSelector: '*', recordHeaders: false, recordBody: false }),
    }))
  })

  it.each([
    ['title', 'Pilot Name', 'div', '**********'],
    ['alt', 'Corp', 'img', '****'],
    ['data-pilot', 'Pilot', 'div', '*****'],
    ['src', 'https://images.evetech.net/characters/95465499/portrait?size=64', 'img', 'https://images.evetech.net/characters/1/portrait?size=64'],
    ['src', 'https://images.evetech.net/types/34/icon?size=32', 'img', 'https://images.evetech.net/types/34/icon?size=32'],
    ['href', '/industry/projects/7f1c2d3e-1111-2222-3333-444455556666?tab=sales', 'a', '/industry/projects/:id?tab=sales'],
    ['href', '/industry/projects/7f1c2d3e-1111-2222-3333-444455556666?search=thanatos', 'a', '/industry/projects/:id'],
    ['id', 'row-95465499', 'div', 'row-:id'],
    ['class', 'w-4 h-4', 'div', 'w-4 h-4'],
  ])('leaves no name or id in the %s attribute %s', async (name, value, tag, expected) => {
    await signedInApp('granted')

    expect(maskedAttribute(name, value, tag)).toBe(expected)
  })

  it('records addresses as route templates', async () => {
    await signedInApp('granted')

    const request = initOptions().session_recording.maskCapturedNetworkRequestFn({ name: `${window.location.origin}/industry/projects/7f1c2d3e-1111-2222-3333-444455556666` })

    expect(request.name).toBe(`${window.location.origin}/industry/projects/:id`)
  })

  it('does not start without consent', async () => {
    await signedInApp('denied')

    expect(client()?.startSessionRecording.mock.calls ?? []).toEqual([])
  })

  it('starts once consent is given and stops when it is withdrawn', async () => {
    await signedInApp('denied')

    useAnalyticsStore().accept()
    await settle()
    useAnalyticsStore().refuse()

    expect(client().startSessionRecording).toHaveBeenCalledTimes(1)
    expect(client().stopSessionRecording).toHaveBeenCalledTimes(1)
  })

  it('stops on logout', async () => {
    await signedInApp('granted')

    useAuthStore().logout()

    expect(client().stopSessionRecording).toHaveBeenCalledTimes(1)
  })
})
