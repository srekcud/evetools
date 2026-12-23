import { reactive } from 'vue'
import type { LocationQuery } from 'vue-router'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import PlanetaryInteraction from '@/views/PlanetaryInteraction.vue'
import type { Colony, PlanetaryStats, ProductionTier } from '@/stores/planetary'
import { apiRequest } from '@/services/api'

const EMPTY_INPUT_NEEDS = { launchpads: [], colonies: [], extractions: [], weekly: [], complete: true }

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

function colony(overrides: Partial<Colony>): Colony {
  return {
    id: 'colony',
    characterId: 2112000001,
    characterName: 'Ilyra Castell',
    planetId: 40009077,
    planetName: 'Jita IV',
    planetType: 'barren',
    solarSystemId: 30000142,
    solarSystemName: 'Jita',
    solarSystemSecurity: 0.9,
    upgradeLevel: 4,
    tier: null,
    storageFull: null,
    numPins: 12,
    lastUpdate: '2026-10-22T09:00:00+00:00',
    cachedAt: '2026-10-22T09:05:00+00:00',
    extractorCount: 2,
    factoryCount: 6,
    activeExtractors: 2,
    nearestExpiry: '2026-10-24T09:00:00+00:00',
    factoryProgress: null,
    status: 'active',
    pins: [],
    routes: [],
    ...overrides,
  }
}

const BARREN_COLONY = colony({ id: 'barren', characterId: 2112000001, characterName: 'Ilyra Castell', planetId: 40009077, planetType: 'barren', extractorCount: 2, activeExtractors: 2 })
const GAS_COLONY = colony({ id: 'gas', characterId: 2112000002, characterName: 'Doran Vex', planetId: 40009081, planetName: 'Perimeter II', planetType: 'gas', solarSystemId: 30000144, solarSystemName: 'Perimeter', extractorCount: 3, activeExtractors: 1, status: 'expiring' })

const PRODUCTION_TIERS: ProductionTier[] = [
  { tier: 'P1', items: [], dailyIskValue: 3_250_000 },
]

const KNOWN_STATS: PlanetaryStats = {
  totalColonies: 2,
  totalExtractors: 9,
  activeExtractors: 7,
  expiringExtractors: 0,
  expiredExtractors: 2,
  totalFactories: 12,
  estimatedDailyIsk: 4_100_000,
  nearestExpiry: '2026-10-24T09:00:00+00:00',
}

function respondWith(stats: () => Promise<unknown>, inputNeeds: () => Promise<unknown> = () => Promise.resolve(EMPTY_INPUT_NEEDS)) {
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary') return Promise.resolve([BARREN_COLONY, GAS_COLONY])
    if (endpoint === '/planetary/stats') return stats()
    if (endpoint === '/planetary/production') return Promise.resolve({ tiers: PRODUCTION_TIERS })
    if (endpoint === '/planetary/slots') return Promise.resolve({ characters: [], totalUsed: 0, totalMax: 0 })
    if (endpoint === '/planetary/input-needs') return inputNeeds()
    return new Promise(() => {})
  })
}

async function mountView() {
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(PlanetaryInteraction, {
    global: {
      plugins: [i18n],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        ErrorBanner: true,
        PiAlertsBanner: true,
        PiProductionTable: true,
        PiColonyCard: true,
        PiTierLegend: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

function stat(wrapper: Awaited<ReturnType<typeof mountView>>, key: string) {
  return wrapper.get(`[data-testid="pi-stat-${key}"]`)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('PlanetaryInteraction stats line while the planetary stats are unknown', () => {
  beforeEach(() => {
    respondWith(() => Promise.reject(new Error('stats unavailable')))
  })

  it('shows the extractor counts as unknown instead of 0', async () => {
    const wrapper = await mountView()

    for (const key of ['active-extractors', 'expired-extractors', 'expiring']) {
      expect(stat(wrapper, key).find('[title="Unknown value"]').exists()).toBe(true)
      expect(stat(wrapper, key).text()).not.toMatch(/\d/)
    }
  })

  it('keeps the daily ISK from the production list', async () => {
    const wrapper = await mountView()

    expect(stat(wrapper, 'daily-isk').text()).toContain('3.25 M')
  })

  it('stays after the colony groups, as a single line', async () => {
    const wrapper = await mountView()

    const line = wrapper.get('[data-testid="pi-stats-line"]').element
    const lastGroup = wrapper.findAll('[data-testid="colony-group-section"]').at(-1)!.element
    expect(lastGroup.compareDocumentPosition(line) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })
})

describe('PlanetaryInteraction stats line once the planetary stats are known', () => {
  beforeEach(() => {
    respondWith(() => Promise.resolve(KNOWN_STATS))
  })

  it('shows the known extractor counts, a known zero included', async () => {
    const wrapper = await mountView()

    expect({
      active: stat(wrapper, 'active-extractors').text(),
      expired: stat(wrapper, 'expired-extractors').text(),
      expiring: stat(wrapper, 'expiring').text(),
      dailyIsk: stat(wrapper, 'daily-isk').text(),
    }).toEqual({
      active: expect.stringMatching(/7.*9 extractors total/),
      expired: expect.stringMatching(/Expired\s*2/),
      expiring: expect.stringMatching(/Expiring soon\s*0/),
      dailyIsk: expect.stringContaining('4.10 M'),
    })
  })
})

describe('PlanetaryInteraction filter chips while the input needs are unknown', () => {
  it('shows the count of the refill chip as unknown, never a bare question mark', async () => {
    respondWith(() => Promise.resolve(KNOWN_STATS), () => Promise.reject(new Error('input needs unavailable')))
    const wrapper = await mountView()

    const refillChip = wrapper.get('[data-testid="filter-chip-refill"]')
    expect(refillChip.text()).toContain('?Unknown value')
    expect(refillChip.find('span.font-mono-tech [title="Unknown value"]').exists()).toBe(true)
  })

  it('keeps a known zero count as 0', async () => {
    respondWith(() => Promise.resolve(KNOWN_STATS))
    const wrapper = await mountView()

    expect(wrapper.get('[data-testid="filter-chip-refill"] span.font-mono-tech').text()).toBe('0')
  })
})
