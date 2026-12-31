import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { i18n } from '@/i18n'
import { installAnalytics } from '@/analytics/install'
import { analyticsConsentStorageKey } from '@/analytics/consent'
import ConsentBanner from '@/components/analytics/ConsentBanner.vue'
import AccountSettings from '@/components/settings/AccountSettings.vue'
import { useAuthStore } from '@/stores/auth'
import { AUTH_LOGOUT_EVENT } from '@/services/api'
import type { User } from '@/types'

const CONSENT_KEY = analyticsConsentStorageKey('internal-user-id')

const library = vi.hoisted(() => ({ imports: 0, client: null as unknown }))

vi.mock('posthog-js', async () => {
  const { posthogDouble } = await import('./posthogDouble')
  library.imports += 1
  library.client = posthogDouble()
  return { default: library.client }
})

type Double = ReturnType<typeof import('./posthogDouble').posthogDouble>

const PROJECT_KEY = 'phc_test'
const SIGNED_IN = { id: 'internal-user-id', mainCharacter: { name: 'Pilot Name' } } as unknown as User

function client(): Double {
  return library.client as Double
}

async function settle() {
  await vi.dynamicImportSettled()
  await flushPromises()
}

async function signIn() {
  const authStore = useAuthStore()
  authStore.user = SIGNED_IN
  await settle()
  return authStore
}

function mountBanner() {
  return mount(ConsentBanner, { global: { plugins: [i18n], stubs: { RouterLink: RouterLinkStub } } })
}

function mountSettings() {
  return mount(AccountSettings, { global: { plugins: [i18n], stubs: { StartupRefreshSettings: true, CorpVisibilityPanel: true } } })
}

function startAnalytics() {
  setActivePinia(createPinia())
  installAnalytics(createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<div />' } }] }))
}

beforeEach(() => {
  vi.stubEnv('VITE_POSTHOG_KEY', PROJECT_KEY)
})

afterEach(() => {
  vi.unstubAllEnvs()
  vi.restoreAllMocks()
  if (library.client !== null) Object.values(client()).forEach(method => method.mockClear())
})

describe('Without a PostHog key', () => {
  it('never imports the library and asks nothing, even with a stored consent', async () => {
    vi.stubEnv('VITE_POSTHOG_KEY', '')
    localStorage.setItem(CONSENT_KEY, 'granted')
    startAnalytics()
    await signIn()

    expect(library.imports).toBe(0)
    expect(mountBanner().find('[data-testid="analytics-consent-banner"]').exists()).toBe(false)
    expect(mountSettings().find('[data-testid="analytics-settings"]').exists()).toBe(false)
  })
})

describe('With a PostHog key and no choice yet', () => {
  it('asks the signed-in user and loads nothing', async () => {
    startAnalytics()
    const banner = mountBanner()
    expect(banner.find('[data-testid="analytics-consent-banner"]').exists()).toBe(false)

    await signIn()

    expect(banner.find('[data-testid="analytics-consent-banner"]').exists()).toBe(true)
    expect(library.imports).toBe(0)
  })

  it('never initialises PostHog after Refuse, and the banner goes away', async () => {
    startAnalytics()
    const banner = mountBanner()
    await signIn()

    await banner.get('[data-testid="analytics-consent-refuse"]').trigger('click')
    await settle()

    expect(banner.find('[data-testid="analytics-consent-banner"]').exists()).toBe(false)
    expect(library.imports).toBe(0)
    expect(localStorage.getItem(CONSENT_KEY)).toBe('denied')
  })

  it('shows the banner and loads nothing when storage cannot be read', async () => {
    const getItem = localStorage.getItem.bind(localStorage)
    localStorage.getItem = () => {
      throw new Error('blocked')
    }
    startAnalytics()
    const banner = mountBanner()
    await signIn()

    expect(banner.find('[data-testid="analytics-consent-banner"]').exists()).toBe(true)
    expect(library.imports).toBe(0)
    localStorage.getItem = getItem
  })

  it('initialises through the ingestion path of our own domain and identifies with the internal id only after Accept', async () => {
    startAnalytics()
    const banner = mountBanner()
    await signIn()

    await banner.get('[data-testid="analytics-consent-accept"]').trigger('click')
    await settle()

    expect(client().init).toHaveBeenCalledWith(PROJECT_KEY, expect.objectContaining({
      api_host: '/ingest',
      ui_host: 'https://eu.posthog.com',
      person_profiles: 'identified_only',
      autocapture: false,
      capture_pageview: false,
    }))
    expect(client().identify.mock.calls).toEqual([['internal-user-id']])
  })
})

describe('Another account on the same browser', () => {
  it('does not inherit the consent of the previous one', async () => {
    localStorage.setItem(CONSENT_KEY, 'granted')
    startAnalytics()
    const authStore = await signIn()
    authStore.logout()
    client().identify.mockClear()
    const banner = mountBanner()

    authStore.user = { id: 'other-user-id' } as unknown as User
    await settle()

    expect(banner.find('[data-testid="analytics-consent-banner"]').exists()).toBe(true)
    expect(client().identify).not.toHaveBeenCalled()
  })
})

describe('With consent given', () => {
  beforeEach(async () => {
    localStorage.setItem(CONSENT_KEY, 'granted')
    startAnalytics()
  })

  it('opts out then resets when consent is withdrawn from the settings', async () => {
    await signIn()
    const settings = mountSettings()

    await settings.get('[data-testid="analytics-consent-toggle"]').setValue(false)

    expect(client().opt_out_capturing).toHaveBeenCalledTimes(2)
    expect(client().reset).toHaveBeenCalledTimes(1)
    expect(client().opt_out_capturing.mock.invocationCallOrder.at(-1)!).toBeGreaterThan(client().reset.mock.invocationCallOrder[0]!)
    expect(client().opt_out_capturing.mock.invocationCallOrder[0]!).toBeLessThan(client().reset.mock.invocationCallOrder[0]!)
    expect(localStorage.getItem(CONSENT_KEY)).toBe('denied')
  })

  it('resets on logout', async () => {
    const authStore = await signIn()

    authStore.logout()

    expect(client().reset).toHaveBeenCalledTimes(1)
  })

  it('resets on the logout raised by a 401', async () => {
    const authStore = await signIn()
    await authStore.init()

    window.dispatchEvent(new CustomEvent(AUTH_LOGOUT_EVENT))
    authStore.teardownLogoutListener()

    expect(client().reset).toHaveBeenCalledTimes(1)
  })
})
