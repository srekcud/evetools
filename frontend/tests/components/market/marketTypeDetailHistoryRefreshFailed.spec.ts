import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import MarketTypeDetail from '@/components/market/MarketTypeDetail.vue'
import { useMarketStore, type MarketTypeDetail as TypeDetailType } from '@/stores/market'

const NOTICE = '[data-testid="history-refresh-failed"]'
const LATEST_DATE = '2026-02-10'

const DETAIL: TypeDetailType = {
  typeId: 34,
  typeName: 'Tritanium',
  groupName: 'Mineral',
  categoryName: 'Material',
  jitaSell: 1_200_000,
  jitaBuy: 1_100_000,
  spread: 9.1,
  sellOrders: [],
  buyOrders: [],
  structureSellOrders: [],
  structureBuyOrders: [],
  structureSell: null,
  structureBuy: null,
  structureName: null,
  structurePrices: [],
  hasPreferredStructure: false,
  avgDailyVolume: 5000,
  change30d: 0,
  isFavorite: false,
}

function mountDetail(refreshFailed: boolean, latestDate: string | null) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const store = useMarketStore()
  vi.spyOn(store, 'fetchHistory').mockResolvedValue()
  store.historyRefreshFailed = refreshFailed
  store.historyLatestDate = latestDate
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  return mount(MarketTypeDetail, {
    global: {
      plugins: [pinia, i18n],
      stubs: { MarketHistoryChart: true, OrderBookPanel: true, PriceComparisonTable: true, AlertFormModal: true, OpenInGameButton: true },
    },
    props: { detail: DETAIL },
  })
}

describe('MarketTypeDetail history refresh failure', () => {
  it('tells that the series is stale and gives the date of its latest point', () => {
    const notice = mountDetail(true, LATEST_DATE).find(NOTICE)

    expect(notice.exists()).toBe(true)
    expect(notice.text()).toContain(LATEST_DATE)
  })

  it('tells that the history is unavailable when the series is empty', () => {
    const notice = mountDetail(true, null).find(NOTICE)

    expect(notice.exists()).toBe(true)
    expect(notice.text()).not.toContain('null')
  })

  it('shows nothing when the refresh did not fail', () => {
    expect(mountDetail(false, LATEST_DATE).find(NOTICE).exists()).toBe(false)
  })
})
