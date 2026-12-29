import { reactive } from 'vue'
import type { LocationQuery } from 'vue-router'
import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PlanetaryInteraction from '@/views/PlanetaryInteraction.vue'
import PiPlannerTab from '@/components/planetary/PiPlannerTab.vue'
import PiRevenueTab from '@/components/planetary/PiRevenueTab.vue'
import PiSupplyTab from '@/components/planetary/PiSupplyTab.vue'
import PiSupplyPendingBlocks from '@/components/planetary/PiSupplyPendingBlocks.vue'
import PiSupplyStockTransfer from '@/components/planetary/PiSupplyStockTransfer.vue'
import type { Colony } from '@/stores/planetary'
import { apiRequest } from '@/services/api'
import { forgetAnswer } from '@/services/keptAnswers'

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

enableAutoUnmount(afterEach)

const ROW = '[data-testid="skeleton-row"]'
const CARD = '[data-testid="skeleton-card"]'
const SPINNER = '.animate-spin'
const STATUS = '[role="status"]'
const DEFAULT_ROWS = 6
const DEFAULT_CARDS = 3
const KNOWN_COLONY_COUNT = 2
const COLONIES_ENDPOINT = '/planetary'

function colonyOf(id: string, planetId: number): Colony {
  return {
    id,
    characterId: 2112000002,
    characterName: 'Doran Vex',
    planetId,
    planetName: `Perimeter ${id}`,
    planetType: 'gas',
    solarSystemId: 30000144,
    solarSystemName: 'Perimeter',
    solarSystemSecurity: 0.9,
    upgradeLevel: 3,
    numPins: 9,
    lastUpdate: '2026-12-23T09:00:00+00:00',
    cachedAt: '2026-12-23T09:05:00+00:00',
    extractorCount: 3,
    factoryCount: 4,
    activeExtractors: 1,
    nearestExpiry: '2026-12-24T09:00:00+00:00',
    factoryProgress: null,
    status: 'expiring',
    tier: null,
    storageFull: null,
    pins: [],
    routes: [],
  }
}

const COLONIES = [colonyOf('first', 40009081), colonyOf('second', 40009082)]

function neverAnswer(): void {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(() => new Promise(() => undefined))
}

function plugins() {
  return [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })]
}

function mountView() {
  return mount(PlanetaryInteraction, {
    global: {
      plugins: plugins(),
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        PiAlertsBanner: true,
        PiProductionTable: true,
        PiColonyCard: true,
        PiTierLegend: true,
        PiKpiCards: true,
        PiPlannerTab: true,
        RouterLink: RouterLinkStub,
      },
    },
  })
}

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  localStorage.clear()
  sessionStorage.clear()
  localStorage.setItem('jwt_token', 'session-token')
})

describe('planetary colonies while loading', () => {
  it('reserves three colony cards in a status region instead of a spinner when no count is known', async () => {
    neverAnswer()

    const wrapper = mountView()
    await flushPromises()

    expect(wrapper.findAll(CARD)).toHaveLength(DEFAULT_CARDS)
    expect(wrapper.get(STATUS).text()).toContain(en.pi.loadingColonies)
    expect(wrapper.find(SPINNER).exists()).toBe(false)
  })

  it('draws as many cards as the last answer held', async () => {
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
      if (endpoint === COLONIES_ENDPOINT) return Promise.resolve(COLONIES) as never
      return new Promise(() => undefined)
    })
    const first = mountView()
    await flushPromises()
    expect(first.findAll(CARD)).toHaveLength(0)
    first.unmount()
    setActivePinia(createPinia())
    forgetAnswer(COLONIES_ENDPOINT)

    neverAnswer()
    const second = mountView()
    await flushPromises()

    expect(second.findAll(CARD)).toHaveLength(KNOWN_COLONY_COUNT)
  })

  it('keeps the colonies on screen and draws no card once they are loaded', async () => {
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
      if (endpoint === COLONIES_ENDPOINT) return Promise.resolve(COLONIES) as never
      if (endpoint === '/planetary/stats') return Promise.resolve({}) as never
      return new Promise(() => undefined)
    })

    const wrapper = mountView()
    await flushPromises()

    expect(wrapper.findAll(CARD)).toHaveLength(0)
    expect(wrapper.findAll('pi-colony-card-stub')).toHaveLength(KNOWN_COLONY_COUNT)
  })
})

describe('planetary tabs while loading', () => {
  it.each([
    ['planner', PiPlannerTab, 'Loading...'],
    ['revenue', PiRevenueTab, 'Loading...'],
  ])('reserves rows for the %s tab instead of a spinner', async (_name, component, label) => {
    neverAnswer()

    const wrapper = mount(component, { global: { plugins: plugins(), stubs: { RouterLink: RouterLinkStub } } })
    await flushPromises()

    expect(wrapper.findAll(ROW)).toHaveLength(DEFAULT_ROWS)
    expect(wrapper.get(STATUS).text()).toBe(label)
    expect(wrapper.find(SPINNER).exists()).toBe(false)
  })

  it('reserves rows for the supply tab with its own label instead of a spinner', async () => {
    neverAnswer()

    const wrapper = mount(PiSupplyTab, { global: { plugins: plugins() } })
    await flushPromises()

    expect(wrapper.findAll(ROW).length).toBeGreaterThanOrEqual(DEFAULT_ROWS)
    expect(wrapper.text()).toContain(en.pi.supply.loading)
    expect(wrapper.find(SPINNER).exists()).toBe(false)
  })

  it('reserves rows for the pickup block with its own label instead of a spinner', async () => {
    neverAnswer()

    const wrapper = mount(PiSupplyPendingBlocks, { props: { totals: [], typeNames: new Map() }, global: { plugins: plugins() } })
    await flushPromises()

    expect(wrapper.findAll(ROW)).toHaveLength(DEFAULT_ROWS)
    expect(wrapper.get(STATUS).text()).toBe(en.pi.supply.pickup.loading)
    expect(wrapper.find(SPINNER).exists()).toBe(false)
  })

  it('reserves rows for the stock transfer block with its own label instead of a spinner', async () => {
    neverAnswer()

    const wrapper = mount(PiSupplyStockTransfer, { props: { launchpads: [], days: 7, rows: [] }, global: { plugins: plugins() } })
    await flushPromises()

    expect(wrapper.findAll(ROW)).toHaveLength(DEFAULT_ROWS)
    expect(wrapper.get(STATUS).text()).toBe(en.pi.supply.transfer.loading)
    expect(wrapper.find(SPINNER).exists()).toBe(false)
  })
})
