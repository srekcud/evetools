import { reactive } from 'vue'
import type { LocationQuery } from 'vue-router'
import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PlanetaryInteraction from '@/views/PlanetaryInteraction.vue'
import { apiRequest } from '@/services/api'

const route = reactive<{ path: string; params: Record<string, string>; query: LocationQuery }>({ path: '/planetary', params: {}, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SYNC_FAILURE = 'ESI is unavailable'
const SYNC_BUTTON = '[data-testid="sync-button"]'

async function mountOnTab(tab: string | undefined): Promise<VueWrapper> {
  route.query = tab === undefined ? {} : { tab }
  localStorage.clear()
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/sync') return Promise.reject(new Error(SYNC_FAILURE))
    if (endpoint === '/planetary') return Promise.resolve([])
    return new Promise(() => {})
  })
  setActivePinia(createPinia())
  const wrapper = mount(PlanetaryInteraction, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        PiAlertsBanner: true,
        PiProductionTable: true,
        PiColonyCard: true,
        PiTierLegend: true,
        PiKpiCards: true,
        PiPlannerTab: true,
        PiStockTab: true,
        PiSupplyTab: true,
        PiRevenueTab: true,
        PiLayoutsTab: true,
        RouterLink: RouterLinkStub,
      },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

describe('PlanetaryInteraction sync error', () => {
  it.each(['stock', 'revenue', 'colonies'])('shows a failed sync in the shared header on the %s tab', async tab => {
    const wrapper = await mountOnTab(tab)

    await wrapper.get(SYNC_BUTTON).trigger('click')
    await flushPromises()

    const alerts = wrapper.findAll('[role="alert"]')
    expect(alerts).toHaveLength(1)
    expect(alerts[0].text()).toContain(SYNC_FAILURE)
  })

  it('places the error banner above the tabs, not inside the colonies tab', async () => {
    const wrapper = await mountOnTab('stock')

    await wrapper.get(SYNC_BUTTON).trigger('click')
    await flushPromises()

    const html = wrapper.html()
    expect(html.indexOf('role="alert"')).toBeGreaterThan(-1)
    expect(html.indexOf('role="alert"')).toBeLessThan(html.indexOf('pi-stock-tab-stub'))
  })

  it('labels the header button Synchronise colonies', async () => {
    const wrapper = await mountOnTab('stock')

    expect(wrapper.get(SYNC_BUTTON).text()).toBe('Synchronise colonies')
  })

  it('shows no banner without a failure', async () => {
    const wrapper = await mountOnTab(undefined)

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  })
})
