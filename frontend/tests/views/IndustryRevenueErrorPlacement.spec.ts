import { defineComponent, h } from 'vue'
import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import IndustryRevenue from '@/views/IndustryRevenue.vue'
import { apiRequest } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const DASHBOARD_FAILURE = 'The ledger could not be loaded'

async function mountView(): Promise<VueWrapper> {
  const wrapper = mount(IndustryRevenue, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: defineComponent({ setup: (_, { slots }) => () => h('div', slots.default?.()) }),
        IndustryModuleTabs: true,
        IndustryRevenueTab: true,
        LedgerPeriodSelector: true,
        RouterLink: RouterLinkStub,
      },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('IndustryRevenue error banner', () => {
  it('sits right under the period selector, before the revenue content', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error(DASHBOARD_FAILURE))

    const html = (await mountView()).html()
    const selector = html.indexOf('ledger-period-selector-stub')
    const banner = html.indexOf('role="alert"')
    const content = html.indexOf('industry-revenue-tab-stub')

    expect(banner).toBeGreaterThan(-1)
    expect(selector).toBeLessThan(banner)
    expect(banner).toBeLessThan(content)
  })

  it('shows the failure message and no banner when the dashboard loads', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error(DASHBOARD_FAILURE))
    expect((await mountView()).get('[role="alert"]').text()).toContain(DASHBOARD_FAILURE)

    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockResolvedValue(null as never)
    expect((await mountView()).find('[role="alert"]').exists()).toBe(false)
  })
})
