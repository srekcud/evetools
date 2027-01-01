import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import StockpileDashboard from '@/components/industry/StockpileDashboard.vue'
import { apiRequest } from '@/services/api'
import { stockpileStatusEndpoint } from '@/services/keptEndpoints'
import type { StockpileItemStatus, StockpileStatus } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const MEXALLON_TYPE_ID = 36
const RUNNING_JOBS_KEY = 'evetools_stockpile_count_running_jobs'
const SELL_ORDERS_KEY = 'evetools_stockpile_count_sell_orders'

const MEXALLON_TARGET: StockpileItemStatus = {
  priceSources: { stock: null, deficit: null },
  stage: 'raw_material',
  deficit: 1,
  suggestedProjectRuns: null,
  id: '00000000-0000-4000-8000-000000000036',
  typeId: MEXALLON_TYPE_ID,
  typeName: 'Mexallon',
  targetQuantity: 10,
  remainingTargetQuantity: 10,
  stock: 9,
  percent: 90,
  status: 'partial',
  unitPrice: 50,
  stockValue: 450,
  deficitCost: 50,
  sourceProductTypeId: null,
  inProduction: 3,
  onSale: 2,
  locations: [],
}

function statusWith(incomingSources: StockpileStatus['incomingSources']): StockpileStatus {
  return {
    assetsReadState: 'ok',
    assetsStaleAfterHours: 48,
    targetCount: 1,
    stages: {
      raw_material: { items: [MEXALLON_TARGET], totalValue: 450, healthPercent: 0 },
      intermediate: { items: [], totalValue: 0, healthPercent: 100 },
      component: { items: [], totalValue: 0, healthPercent: 100 },
      final_product: { items: [], totalValue: 0, healthPercent: 100 },
    },
    kpis: { pipelineHealth: 0, totalInvested: 450, bottleneck: null, estOutput: { ready: 0, total: 0, readyNames: [] } },
    shoppingList: [],
    importsWithoutPlan: [],
    failedProducts: [],
    missingPriceTypeIds: [],
    incomingSources,
  }
}

const BOTH_COUNTED = { runningJobs: true, sellOrders: true, charactersToReconnect: [], jobsWithUnknownOutput: 0 }

async function mountDashboard(status: StockpileStatus) {
  vi.mocked(apiRequest).mockResolvedValue(status)
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(StockpileDashboard, {
    global: { plugins: [i18n], stubs: { ProductSearch: true, ConfirmModal: true } },
  })
  await flushPromises()
  return { wrapper, t: i18n.global.t }
}

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('stockpileStatusEndpoint', () => {
  it.each([
    [{ runningJobs: false, sellOrders: false }, '/industry/stockpile-status'],
    [{ runningJobs: true, sellOrders: false }, '/industry/stockpile-status?runningJobs=1'],
    [{ runningJobs: false, sellOrders: true }, '/industry/stockpile-status?sellOrders=1'],
    [{ runningJobs: true, sellOrders: true }, '/industry/stockpile-status?runningJobs=1&sellOrders=1'],
  ])('asks only for the checked sources (%j)', (sources, expected) => {
    expect(stockpileStatusEndpoint(sources)).toBe(expected)
  })
})

describe('StockpileDashboard incoming sources', () => {
  it('reads the status without any source until one is checked', async () => {
    await mountDashboard(statusWith({ ...BOTH_COUNTED, runningJobs: false, sellOrders: false }))

    expect(apiRequest).toHaveBeenCalledWith('/industry/stockpile-status')
  })

  it('asks for the sources checked in a previous visit', async () => {
    localStorage.setItem(RUNNING_JOBS_KEY, '1')
    localStorage.setItem(SELL_ORDERS_KEY, '1')

    await mountDashboard(statusWith(BOTH_COUNTED))

    expect(apiRequest).toHaveBeenCalledWith('/industry/stockpile-status?runningJobs=1&sellOrders=1')
  })

  it('rereads the status with the source that was just checked and remembers it', async () => {
    const { wrapper } = await mountDashboard(statusWith({ ...BOTH_COUNTED, runningJobs: false, sellOrders: false }))
    vi.mocked(apiRequest).mockClear()

    await wrapper.get('[data-testid="stockpile-count-running-jobs"]').setValue(true)
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith('/industry/stockpile-status?runningJobs=1')
    expect(localStorage.getItem(RUNNING_JOBS_KEY)).toBe('1')
    expect(localStorage.getItem(SELL_ORDERS_KEY)).toBe('0')
  })

  it('shows the units in production and on sale next to the stock of a target', async () => {
    const { wrapper, t } = await mountDashboard(statusWith(BOTH_COUNTED))

    const breakdown = wrapper.get('[data-testid="stockpile-incoming-breakdown"]').text()
    expect(breakdown).toContain(t('industry.stockpile.incoming.inProduction', { count: '3' }))
    expect(breakdown).toContain(t('industry.stockpile.incoming.onSale', { count: '2' }))
  })

  it('names the characters whose sell orders cannot be read and the jobs that could not be counted', async () => {
    const { wrapper } = await mountDashboard(statusWith({ ...BOTH_COUNTED, charactersToReconnect: ['Brann Holt'], jobsWithUnknownOutput: 2 }))

    expect(wrapper.get('[data-testid="stockpile-orders-to-reconnect"]').text()).toContain('Brann Holt')
    expect(wrapper.get('[data-testid="stockpile-jobs-unknown-output"]').text()).toContain('2')
  })

  it('shows no warning when every source can be read', async () => {
    const { wrapper } = await mountDashboard(statusWith(BOTH_COUNTED))

    expect(wrapper.find('[data-testid="stockpile-orders-to-reconnect"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="stockpile-jobs-unknown-output"]').exists()).toBe(false)
  })
})
