import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import type { LocationQuery } from 'vue-router'
import en from '@/i18n/locales/en.json'
import MarketBrowser from '@/views/MarketBrowser.vue'
import MarketResultsTable from '@/components/market/MarketResultsTable.vue'
import { apiRequest } from '@/services/api'
import { useMarketStore, type MarketSearchItem, type MarketTypeDetail } from '@/stores/market'
import { deferred } from '../deferred'

const route = reactive<{ query: LocationQuery }>({ query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SCORPION_TYPE_ID = 640
const OSPREY_TYPE_ID = 620
const BUSY = '[aria-busy="true"]'

function searchItem(typeId: number, typeName: string, jitaSell: number, jitaBuy: number): MarketSearchItem {
  return {
    typeId,
    typeName,
    groupName: 'Cruiser',
    categoryName: 'Ship',
    jitaSell,
    jitaBuy,
    spread: jitaSell - jitaBuy,
    avgDailyVolume: 410,
    change30d: 1.5,
  }
}

function typeDetail(typeId: number, typeName: string): MarketTypeDetail {
  return {
    typeId,
    typeName,
    groupName: 'Cruiser',
    categoryName: 'Ship',
    jitaSell: 18_400_000,
    jitaBuy: 17_100_000,
    spread: 1_300_000,
    sellOrders: [],
    buyOrders: [],
    structureSellOrders: [],
    structureBuyOrders: [],
    structureSell: null,
    structureBuy: null,
    structureName: null,
    structurePrices: [],
    hasPreferredStructure: false,
    avgDailyVolume: null,
    change30d: null,
    isFavorite: false,
  }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  route.query = {}
  setActivePinia(createPinia())
})

describe('MarketBrowser results overlay', () => {
  it('keeps the results table under a busy veil while a type detail loads', async () => {
    const detailAnswer = deferred<MarketTypeDetail>()
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === `/market/types/${SCORPION_TYPE_ID}`) {
        return detailAnswer.promise
      }
      if (endpoint === '/me/settings') {
        return { effectiveMarketStructureName: null }
      }
      return []
    })
    const wrapper = mount(MarketBrowser, {
      global: {
        plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
        stubs: {
          MainLayout: { template: '<div><slot /></div>' },
          ErrorBanner: true,
          MarketSearch: true,
          MarketResultsTable: true,
          MarketTypeDetail: true,
          AlertsPanel: true,
          LoadingSpinner: true,
          RouterLink: true,
        },
      },
    })
    await flushPromises()
    useMarketStore().searchResults = [
      searchItem(SCORPION_TYPE_ID, 'Scorpion', 18_400_000, 17_100_000),
      searchItem(OSPREY_TYPE_ID, 'Osprey', 3_900_000, 3_600_000),
    ]
    await flushPromises()
    expect(wrapper.find(BUSY).exists()).toBe(false)

    wrapper.getComponent(MarketResultsTable).vm.$emit('select', SCORPION_TYPE_ID)
    await flushPromises()

    expect(useMarketStore().isLoading).toBe(true)
    expect(wrapper.get(BUSY).findComponent(MarketResultsTable).exists()).toBe(true)
    expect(wrapper.get(BUSY).find('[data-testid="loading-overlay"]').exists()).toBe(true)

    detailAnswer.resolve(typeDetail(SCORPION_TYPE_ID, 'Scorpion'))
    await flushPromises()

    expect(wrapper.find(BUSY).exists()).toBe(false)
  })
})
