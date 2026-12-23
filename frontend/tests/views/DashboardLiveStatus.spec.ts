import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { useSyncStore } from '@/stores/sync'
import Dashboard from '@/views/Dashboard.vue'

async function mountDashboard(connected: boolean, locale: 'en' | 'fr' = 'en') {
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify([]), { status: 200 })))
  useSyncStore().isConnected = connected
  const wrapper = mount(Dashboard, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

describe('Dashboard live updates status', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('says in text that live updates are connected', async () => {
    const wrapper = await mountDashboard(true)

    const status = wrapper.find('[data-testid="live-updates-status"]')
    expect(status.exists()).toBe(true)
    expect(status.classes()).toContain('sr-only')
    expect(status.text()).toBe('Live updates connected')
  })

  it('says in text that live updates are disconnected', async () => {
    const wrapper = await mountDashboard(false)

    expect(wrapper.find('[data-testid="live-updates-status"]').text()).toBe('Live updates disconnected')
  })

  it('translates the status', async () => {
    const wrapper = await mountDashboard(true, 'fr')

    expect(wrapper.find('[data-testid="live-updates-status"]').text()).not.toBe('Live updates connected')
    expect(wrapper.find('[data-testid="live-updates-status"]').text().length).toBeGreaterThan(0)
  })

  it('keeps the coloured dot out of the accessibility tree', async () => {
    const wrapper = await mountDashboard(true)

    const dot = wrapper.find('[data-testid="live-updates-dot"]')
    expect(dot.exists()).toBe(true)
    expect(dot.attributes('aria-hidden')).toBe('true')
  })
})
