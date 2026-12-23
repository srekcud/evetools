import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiRevenueTab from '@/components/planetary/PiRevenueTab.vue'
import type { PlanetaryRevenue } from '@/stores/planetary'
import { apiRequest } from '@/services/api'
import { PLANNER_ACCOUNT } from '../../planetaryPlannerFixtures'
import { TEMPLATE_CATALOG } from '../../planetaryTemplatesFixtures'
import { revenueOf } from '../../planetaryFollowHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const NOW = '2026-12-23T10:00:00Z'
const DAYS_SINCE_JANUARY_FIRST = 357
const REALISED_ISK = 4_000_000
const STORED_PERIOD_DAYS = 60
const CHOSEN_PERIOD_DAYS = 14
const ESI_REVENUE_MAXIMUM_DAYS = 365
const STORED_PERIOD_BEYOND_MAXIMUM_DAYS = 800
const PERIOD_STORAGE_KEY = 'ledgerSelectedDays'
const REVENUE_ENDPOINT = '/planetary/revenue'
const PRODUCTION_PROFIT_ENDPOINT = '/planetary/production-profit'

async function mountTab() {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint.startsWith(REVENUE_ENDPOINT)) return revenueOf(REALISED_ISK, Number(new URL(endpoint, 'http://localhost').searchParams.get('days'))) satisfies PlanetaryRevenue
    if (endpoint.startsWith(PRODUCTION_PROFIT_ENDPOINT)) return null
    if (endpoint === '/planetary/templates') return []
    if (endpoint === '/planetary/planner/account') return { id: 'account', ...PLANNER_ACCOUNT }
    return { id: 'planner', ...TEMPLATE_CATALOG }
  }) as never)
  const wrapper = mount(PiRevenueTab, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { RouterLink: RouterLinkStub },
    },
  })
  await flushPromises()
  return wrapper
}

function revenueRequests(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(call => String(call[0])).filter(endpoint => endpoint.startsWith(REVENUE_ENDPOINT))
}

function periodButtons(wrapper: Awaited<ReturnType<typeof mountTab>>) {
  return wrapper.get('[role="group"]').findAll('button')
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date(NOW))
})

afterEach(() => {
  vi.useRealTimers()
})

describe('PiRevenueTab period selector', () => {
  it('offers the periods of the ledger selector, 7, 14, 30, 60 and 90 days then YTD, with the active one announced as pressed', async () => {
    const wrapper = await mountTab()

    expect(periodButtons(wrapper).map(button => [button.text(), button.attributes('aria-pressed')])).toEqual([
      ['7 days', 'false'],
      ['14 days', 'false'],
      ['30 days', 'true'],
      ['60 days', 'false'],
      ['90 days', 'false'],
      ['YTD', 'false'],
    ])
  })

  it('opens on the period remembered from the other revenue screens', async () => {
    localStorage.setItem(PERIOD_STORAGE_KEY, String(STORED_PERIOD_DAYS))

    await mountTab()

    expect(revenueRequests()).toEqual([`/planetary/revenue?days=${STORED_PERIOD_DAYS}`])
  })

  it('remembers the chosen period for the other revenue screens and reloads the revenue on it', async () => {
    const wrapper = await mountTab()

    await periodButtons(wrapper).find(button => button.text() === `${CHOSEN_PERIOD_DAYS} days`)?.trigger('click')
    await flushPromises()

    expect(revenueRequests()).toEqual(['/planetary/revenue?days=30', `/planetary/revenue?days=${CHOSEN_PERIOD_DAYS}`])
    expect(localStorage.getItem(PERIOD_STORAGE_KEY)).toBe(String(CHOSEN_PERIOD_DAYS))
  })

  it('requests the days since January first for YTD', async () => {
    const wrapper = await mountTab()

    await periodButtons(wrapper).find(button => button.text() === 'YTD')?.trigger('click')
    await flushPromises()

    expect(revenueRequests()).toEqual(['/planetary/revenue?days=30', `/planetary/revenue?days=${DAYS_SINCE_JANUARY_FIRST}`])
  })

  it('never asks the revenue for more days than the server accepts when a longer period was chosen elsewhere', async () => {
    localStorage.setItem(PERIOD_STORAGE_KEY, String(STORED_PERIOD_BEYOND_MAXIMUM_DAYS))

    await mountTab()

    expect(revenueRequests()).toEqual([`/planetary/revenue?days=${ESI_REVENUE_MAXIMUM_DAYS}`])
  })
})
