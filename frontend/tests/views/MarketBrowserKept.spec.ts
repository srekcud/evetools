import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import type { LocationQuery } from 'vue-router'
import en from '@/i18n/locales/en.json'
import MarketBrowser from '@/views/MarketBrowser.vue'
import { useMarketStore, type MarketAlert, type MarketFavorite } from '@/stores/market'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

const route = reactive<{ query: LocationQuery }>({ query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace: vi.fn() })) as never,
}))

const FAVORITES_ENDPOINT = '/market/favorites'
const ALERTS_ENDPOINT = '/market/alerts'
const MARKER = '[data-testid="market-refreshing"]'
const SCORPION_TYPE_ID = 640
const RAVEN_TYPE_ID = 638
const RIFTER_TYPE_ID = 587

function favorite(typeId: number, typeName: string, jitaSell: number | null, jitaBuy: number | null, change30d: number | null): MarketFavorite {
  return { typeId, typeName, jitaSell, jitaBuy, change30d, createdAt: '2026-12-01T10:00:00+00:00' }
}

function alert(id: string, typeId: number, typeName: string, status: MarketAlert['status'], threshold: number, currentPrice: number | null): MarketAlert {
  return {
    id,
    typeId,
    typeName,
    direction: 'below',
    threshold,
    priceSource: 'jita',
    structureId: null,
    structureName: null,
    status,
    currentPrice,
    triggeredAt: null,
    triggeredPrice: null,
    createdAt: '2026-12-02T10:00:00+00:00',
  }
}

const SCORPION = favorite(SCORPION_TYPE_ID, 'Scorpion', 18_400_000, 17_100_000, 1.5)
const RAVEN = favorite(RAVEN_TYPE_ID, 'Raven', 210_000_000, 195_000_000, -4.2)
const RIFTER = favorite(RIFTER_TYPE_ID, 'Rifter', 1_900_000, 1_700_000, 0.8)
const KEPT_FAVORITES = [SCORPION, RAVEN]
const FRESH_FAVORITES = [SCORPION, RAVEN, RIFTER]
const KEPT_ALERTS = [
  alert('alert-scorpion', SCORPION_TYPE_ID, 'Scorpion', 'active', 16_000_000, 18_400_000),
  alert('alert-raven', RAVEN_TYPE_ID, 'Raven', 'triggered', 190_000_000, 195_000_000),
]
const FRESH_ALERTS = [
  alert('alert-scorpion', SCORPION_TYPE_ID, 'Scorpion', 'active', 16_000_000, 18_400_000),
  alert('alert-rifter', RIFTER_TYPE_ID, 'Rifter', 'active', 1_500_000, 1_900_000),
]

const FRESH_READS: GatedRoutes = url => {
  if (url === `/api${FAVORITES_ENDPOINT}`) return { body: FRESH_FAVORITES }
  if (url === `/api${ALERTS_ENDPOINT}`) return { body: FRESH_ALERTS }
  return undefined
}
const ALERTS_FAILING: GatedRoutes = url => {
  if (url === `/api${FAVORITES_ENDPOINT}`) return { body: FRESH_FAVORITES }
  if (url === `/api${ALERTS_ENDPOINT}`) return { status: 500 }
  return undefined
}

let backend: ReturnType<typeof gatedBackend>

function keepEverything(): void {
  rememberAnswer(FAVORITES_ENDPOINT, KEPT_FAVORITES)
  rememberAnswer(ALERTS_ENDPOINT, KEPT_ALERTS)
}

function openMarket(): VueWrapper {
  const pinia = createPinia()
  setActivePinia(pinia)
  return mount(MarketBrowser, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        MarketSearch: true,
        MarketResultsTable: true,
        MarketTypeDetail: true,
        AlertsPanel: true,
        LoadingSpinner: true,
        RouterLink: true,
      },
    },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  const alertsTab = wrapper.findAll('button').find(button => button.text().startsWith(en.market.tabs.alerts))
  return {
    favorites: wrapper.findAll('span[role="button"]').map(chip => chip.text()),
    alertsTab: alertsTab?.text().replace(/\s+/g, ' ').trim(),
    marker: wrapper.find(MARKER).exists(),
  }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  sessionStorage.clear()
  localStorage.clear()
  localStorage.setItem('jwt_token', 'token-a')
  route.query = {}
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('MarketBrowser kept favorites and alerts', () => {
  it('shows the kept favorites and the active alerts count with the marker while the server is silent, then the fresh ones without the marker', async () => {
    keepEverything()

    const wrapper = openMarket()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ favorites: ['Scorpion', 'Raven'], alertsTab: 'Alerts 1', marker: true })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(FRESH_READS)

    expect(shown(wrapper)).toEqual({ favorites: ['Scorpion', 'Raven', 'Rifter'], alertsTab: 'Alerts 2', marker: false })
  })

  it('shows the existing error when the alerts read fails, without the kept alerts, and keeps nothing for the next visit', async () => {
    keepEverything()
    const wrapper = openMarket()
    await flushPromises()

    await serve(ALERTS_FAILING)

    const store = useMarketStore()
    expect(store.error).toBe('API error: 500')
    expect(wrapper.text()).toContain('API error: 500')
    expect(store.alerts).toEqual([])
    expect(shown(wrapper)).toEqual({ favorites: ['Scorpion', 'Raven', 'Rifter'], alertsTab: 'Alerts', marker: false })
    expect(recallAnswer(ALERTS_ENDPOINT)).toBeUndefined()
  })

  it('shows no favorite and no marker on a first visit or when the kept answers belong to another session, and the kept ones again for their own session', async () => {
    const firstVisit = openMarket()
    await flushPromises()
    expect(shown(firstVisit)).toEqual({ favorites: [], alertsTab: 'Alerts', marker: false })
    firstVisit.unmount()

    keepEverything()
    localStorage.setItem('jwt_token', 'token-b')
    const otherSession = openMarket()
    await flushPromises()

    expect(shown(otherSession)).toEqual({ favorites: [], alertsTab: 'Alerts', marker: false })
    otherSession.unmount()

    localStorage.setItem('jwt_token', 'token-a')
    const sameSession = openMarket()
    await flushPromises()

    expect(shown(sameSession)).toEqual({ favorites: ['Scorpion', 'Raven'], alertsTab: 'Alerts 1', marker: true })
  })

  it('never replaces favorites already loaded with the kept ones, and only flags the alerts that came from the kept answer', () => {
    setActivePinia(createPinia())
    const store = useMarketStore()
    store.favorites = [RIFTER]
    keepEverything()

    store.showKeptMarket()

    expect(store.favorites).toEqual([RIFTER])
    expect(store.alerts).toEqual(KEPT_ALERTS)
    expect(store.isShowingKeptMarket).toBe(true)
  })

  it('removes a favorite from the displayed state without changing the kept answer', async () => {
    setActivePinia(createPinia())
    const store = useMarketStore()
    keepEverything()
    store.showKeptMarket()
    backend.serve(url => (url === `/api${FAVORITES_ENDPOINT}/${RAVEN_TYPE_ID}` ? { body: {} } : undefined))

    await store.removeFavorite(RAVEN_TYPE_ID)

    expect(store.favorites).toEqual([SCORPION])
    expect(recallAnswer(FAVORITES_ENDPOINT)).toEqual(KEPT_FAVORITES)
  })

  it('keeps unknown prices of the kept favorites and alerts null instead of 0', () => {
    setActivePinia(createPinia())
    const store = useMarketStore()
    const unpricedFavorite = favorite(RIFTER_TYPE_ID, 'Rifter', null, null, null)
    const unpricedAlert = alert('alert-rifter', RIFTER_TYPE_ID, 'Rifter', 'active', 1_500_000, null)
    rememberAnswer(FAVORITES_ENDPOINT, [SCORPION, unpricedFavorite])
    rememberAnswer(ALERTS_ENDPOINT, [unpricedAlert])

    store.showKeptMarket()

    expect(store.favorites).toStrictEqual([SCORPION, unpricedFavorite])
    expect(store.favorites[1].jitaSell).toBeNull()
    expect(store.favorites[1].jitaBuy).toBeNull()
    expect(store.favorites[1].change30d).toBeNull()
    expect(store.alerts[0].currentPrice).toBeNull()
  })

  it('takes the kept answers out of the store when the page closes before the fresh ones arrive, and keeps them for the next visit', async () => {
    keepEverything()
    const wrapper = openMarket()
    await flushPromises()
    const store = useMarketStore()
    expect(store.favorites).toEqual(KEPT_FAVORITES)

    wrapper.unmount()

    expect(store.favorites).toEqual([])
    expect(store.alerts).toEqual([])
    expect(store.isShowingKeptMarket).toBe(false)
    expect(recallAnswer(FAVORITES_ENDPOINT)).toEqual(KEPT_FAVORITES)
    expect(recallAnswer(ALERTS_ENDPOINT)).toEqual(KEPT_ALERTS)
  })
})
