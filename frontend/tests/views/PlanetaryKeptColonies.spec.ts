import { reactive } from 'vue'
import type { LocationQuery } from 'vue-router'
import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import PlanetaryInteraction from '@/views/PlanetaryInteraction.vue'
import type { Colony, PlanetarySlots, PlanetaryStats } from '@/stores/planetary'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { forgetPendingReads } from '@/services/pendingReads'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

const route = reactive<{ path: string; params: Record<string, string>; query: LocationQuery }>({ path: '/planetary', params: {}, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

const ILYRA_ID = 2113840001
const DORAN_ID = 2113840002
const MARKER = '[data-testid="planetary-refreshing"]'

function colony(overrides: Partial<Colony>): Colony {
  return {
    id: 'colony',
    characterId: ILYRA_ID,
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

const KEPT_COLONIES = [
  colony({ id: 'ilyra-barren', planetId: 40009077, planetName: 'Jita IV' }),
  colony({ id: 'doran-gas', characterId: DORAN_ID, characterName: 'Doran Vex', planetId: 40009081, planetName: 'Perimeter II', planetType: 'gas' }),
]

const FRESH_COLONIES = [
  ...KEPT_COLONIES,
  colony({ id: 'ilyra-ice', planetId: 40009078, planetName: 'Jita V', planetType: 'ice' }),
]

function stats(totalColonies: number, totalExtractors: number): PlanetaryStats {
  return {
    totalColonies,
    totalExtractors,
    activeExtractors: totalExtractors - 1,
    expiringExtractors: 0,
    expiredExtractors: 1,
    totalFactories: 12,
    estimatedDailyIsk: 4_100_000,
    nearestExpiry: '2026-10-24T09:00:00+00:00',
  }
}

function slots(ilyraUsed: number, ilyraMax: number): PlanetarySlots {
  return {
    characters: [
      { characterId: ILYRA_ID, characterName: 'Ilyra Castell', isMain: true, coloniesUsed: ilyraUsed, consolidationLevel: 4, maxColonies: ilyraMax },
      { characterId: DORAN_ID, characterName: 'Doran Vex', isMain: false, coloniesUsed: 1, consolidationLevel: 2, maxColonies: 3 },
    ],
    totalUsed: ilyraUsed + 1,
    totalMax: ilyraMax + 3,
  }
}

const KEPT_READS: GatedRoutes = url => {
  if (url === '/api/planetary') return { body: KEPT_COLONIES }
  if (url === '/api/planetary/stats') return { body: stats(2, 9) }
  if (url === '/api/planetary/slots') return { body: slots(1, 5) }
  return undefined
}

const FRESH_READS: GatedRoutes = url => {
  if (url === '/api/planetary') return { body: FRESH_COLONIES }
  if (url === '/api/planetary/stats') return { body: stats(3, 14) }
  if (url === '/api/planetary/slots') return { body: slots(2, 4) }
  return undefined
}

const COLONIES_FAILING: GatedRoutes = url => {
  if (url === '/api/planetary') return { status: 500 }
  return undefined
}

const SLOTS_FAILING: GatedRoutes = url => {
  if (url === '/api/planetary/slots') return { status: 500 }
  return undefined
}

const DATED_COLONIES = [
  colony({ id: 'ilyra-barren', planetId: 40009077, planetName: 'Jita IV', cachedAt: '2026-10-22T09:05:00+00:00' }),
  colony({ id: 'doran-gas', characterId: DORAN_ID, characterName: 'Doran Vex', planetId: 40009081, planetName: 'Perimeter II', planetType: 'gas', cachedAt: '2026-10-23T11:30:00+00:00' }),
]

const DATED_READS: GatedRoutes = url => {
  if (url === '/api/planetary') return { body: DATED_COLONIES }
  return undefined
}

let backend: ReturnType<typeof gatedBackend>
let current: VueWrapper | null = null

async function openPage(): Promise<VueWrapper> {
  current?.unmount()
  forgetKeptMemory()
  forgetPendingReads()
  backend.hold()
  route.query = {}
  const pinia = createPinia()
  setActivePinia(pinia)
  current = mount(PlanetaryInteraction, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        PiAlertsBanner: true,
        PiProductionTable: true,
        PiTierLegend: true,
        PiPlannerTab: true,
      },
    },
  })
  await flushPromises()
  return current
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function lastSyncTitle(wrapper: VueWrapper): string | undefined {
  return wrapper.find('[data-testid="data-freshness"]').attributes('title')
}

function shown(wrapper: VueWrapper) {
  return {
    colonies: wrapper.findAll('[data-testid="colony-card"]').length,
    totalExtractors: wrapper.text().includes('9 extractors total') ? 9 : wrapper.text().includes('14 extractors total') ? 14 : null,
    slotBadges: wrapper.findAll('[data-testid="slots-character"]').map(badge => badge.findAll('span').map(part => part.text()).join(' ')),
    marker: wrapper.find(MARKER).exists(),
    loading: wrapper.text().includes(en.pi.loadingColonies),
  }
}

const KEPT = { colonies: 2, totalExtractors: 9, slotBadges: ['Ilyra Castell 1 / 5', 'Doran Vex 1 / 3'], marker: true, loading: false }
const WAITING_FIRST_ANSWER = { colonies: 0, totalExtractors: null, slotBadges: [], marker: false, loading: true }

async function visitThenReturn(): Promise<VueWrapper> {
  await openPage()
  await serve(KEPT_READS)
  return openPage()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
  current = null
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('Planetary kept colonies', () => {
  it('shows the 2 kept colonies with their stats and slots and the marker before the answer, then the 3 fresh ones without the marker', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(KEPT)

    await serve(FRESH_READS)

    expect(shown(wrapper)).toEqual({ colonies: 3, totalExtractors: 14, slotBadges: ['Ilyra Castell 2 / 4', 'Doran Vex 1 / 3'], marker: false, loading: false })
  })

  it('shows the store error without the kept colonies when the reread fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(KEPT)

    await serve(COLONIES_FAILING)

    expect(wrapper.text()).toContain('API error: 500')
    expect(shown(wrapper).colonies).toBe(0)
    expect(shown(await openPage()).loading).toBe(true)
  })

  it('shows the spinner and no marker on a first visit', async () => {
    const wrapper = await openPage()

    expect(shown(wrapper)).toEqual(WAITING_FIRST_ANSWER)
  })

  it('shows the most recent cachedAt of the kept colonies as the last synchronisation, and no date once the colonies reread fails', async () => {
    await openPage()
    await serve(DATED_READS)
    const wrapper = await openPage()
    expect(lastSyncTitle(wrapper)).toBe('2026-10-23 11:30 EVE')

    await serve(COLONIES_FAILING)

    expect(shown(wrapper).colonies).toBe(0)
    expect(lastSyncTitle(wrapper)).toBeUndefined()
  })

  it('shows no kept slots when the slots reread fails, and keeps no slots for the next visit', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper).slotBadges).toEqual(['Ilyra Castell 1 / 5', 'Doran Vex 1 / 3'])

    await serve(SLOTS_FAILING)

    expect(shown(wrapper).slotBadges).toEqual([])
    expect(shown(await openPage()).slotBadges).toEqual([])
  })
})
