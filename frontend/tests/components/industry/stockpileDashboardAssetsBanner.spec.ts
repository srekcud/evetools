import { flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import StockpileDashboard from '@/components/industry/StockpileDashboard.vue'
import { apiRequest } from '@/services/api'
import type { StockpileStatus } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const STALE_AFTER_HOURS = 48
const BANNER = '[data-testid="stockpile-assets-banner"]'

type AssetsReadState = StockpileStatus['assetsReadState']

function stockpileStatusWith(assetsReadState: AssetsReadState): StockpileStatus {
  return {
    targetCount: 1,
    stages: {
      raw_material: {
        items: [{
          id: '00000000-0000-4000-8000-000000000034',
          typeId: 34,
          typeName: 'Tritanium',
          targetQuantity: 10,
          remainingTargetQuantity: 10,
          stock: 10,
          percent: 100,
          status: 'met',
          unitPrice: 4,
          stockValue: 40,
          deficit: 0,
          deficitCost: 0,
          sourceProductTypeId: null, inProduction: 0, onSale: 0,
          locations: [],
          suggestedProjectRuns: null,
          stage: 'raw_material',
          priceSources: { stock: null, deficit: null },
        }],
        totalValue: 40,
        healthPercent: 100,
      },
      intermediate: { items: [], totalValue: 0, healthPercent: 100 },
      component: { items: [], totalValue: 0, healthPercent: 100 },
      final_product: { items: [], totalValue: 0, healthPercent: 100 },
    },
    kpis: {
      pipelineHealth: 100,
      totalInvested: 40,
      bottleneck: null,
      estOutput: { ready: 0, total: 0, readyNames: [] },
    },
    shoppingList: [],
    importsWithoutPlan: [],
    failedProducts: [],
    missingPriceTypeIds: [],
    incomingSources: { runningJobs: false, sellOrders: false, charactersToReconnect: [], jobsWithUnknownOutput: 0 },
    assetsReadState,
    assetsStaleAfterHours: STALE_AFTER_HOURS,
  }
}

async function mountDashboard(locale: 'en' | 'fr', assetsReadState: AssetsReadState) {
  vi.mocked(apiRequest).mockResolvedValue(stockpileStatusWith(assetsReadState))
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(StockpileDashboard, {
    global: {
      plugins: [i18n],
      stubs: { ProductSearch: true, ConfirmModal: true, RouterLink: RouterLinkStub },
    },
  })
  await flushPromises()
  return { wrapper, t: i18n.global.t }
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('StockpileDashboard assets banner', () => {
  it.each([['en'], ['fr']] as const)('names that the assets were never synchronised (%s)', async locale => {
    const { wrapper, t } = await mountDashboard(locale, 'never_synced')

    const banner = wrapper.get(BANNER)
    expect(banner.text()).toContain(t('industry.stockpile.assetsBanner.neverSynced'))
  })

  it.each([['en'], ['fr']] as const)('names the age threshold when the last sync is stale (%s)', async locale => {
    const { wrapper, t } = await mountDashboard(locale, 'stale')

    const banner = wrapper.get(BANNER)
    expect(banner.text()).toContain(t('industry.stockpile.assetsBanner.stale', { hours: STALE_AFTER_HOURS }))
    expect(banner.text()).toContain(String(STALE_AFTER_HOURS))
  })

  it.each([['never_synced'], ['stale']] as const)('links to the assets refresh when the state is %s', async state => {
    const { wrapper, t } = await mountDashboard('en', state)

    const link = wrapper.getComponent(RouterLinkStub)
    expect(link.props('to')).toEqual({ name: 'assets' })
    expect(link.text()).toBe(t('industry.stockpile.assetsBanner.refresh'))
  })

  it.each([['ok'], [null]] as const)('shows no banner when the state is %s and keeps the figures', async state => {
    const { wrapper } = await mountDashboard('en', state)

    expect(wrapper.find(BANNER).exists()).toBe(false)
    expect(wrapper.text()).toContain('100%')
  })
})
