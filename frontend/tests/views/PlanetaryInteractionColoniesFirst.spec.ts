import { reactive } from 'vue'
import type { LocationQuery } from 'vue-router'
import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import PlanetaryInteraction from '@/views/PlanetaryInteraction.vue'
import type { Colony } from '@/stores/planetary'
import { apiRequest } from '@/services/api'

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

const ALERTS = 'pi-alerts-banner-stub'
const SETTINGS_LINK = 'data-testid="pi-alert-settings-link"'
const FILTER_CHIPS = 'data-testid="filter-chip-all"'
const COLONY_CARD = 'pi-colony-card-stub'
const STATS_LINE = 'pi-stats-line-stub'
const PRODUCTION_SECTION = 'data-testid="project-section-colonies-production"'
const PRODUCTION_TOGGLE = '[data-testid="project-section-toggle-colonies-production"]'
const PRODUCTION_TABLE = 'pi-production-table-stub'
const ZERO_COUNT_CHIPS = '[data-testid^="filter-chip-"][data-count="0"]'

const GAS_COLONY: Colony = {
  id: 'gas',
  characterId: 2112000002,
  characterName: 'Doran Vex',
  planetId: 40009081,
  planetName: 'Perimeter II',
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

const PRODUCTION_TIERS = [{ tier: 'P1', items: [], dailyIskValue: 1_000_000 }]

async function mountView(tiers: typeof PRODUCTION_TIERS) {
  route.query = {}
  localStorage.clear()
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary') return Promise.resolve([GAS_COLONY])
    if (endpoint === '/planetary/stats') return Promise.resolve({})
    if (endpoint === '/planetary/production') return Promise.resolve({ tiers })
    return new Promise(() => {})
  })
  setActivePinia(createPinia())
  const wrapper = mount(PlanetaryInteraction, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        ErrorBanner: true,
        PiAlertsBanner: true,
        PiProductionTable: true,
        PiColonyCard: true,
        PiTierLegend: true,
        PiStatsLine: true,
        PiPlannerTab: true,
        RouterLink: RouterLinkStub,
      },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

describe('PlanetaryInteraction Colonies tab order', () => {
  it('leads with the alerts, then the filters and the colonies, then the stats line and the production', async () => {
    const html = (await mountView(PRODUCTION_TIERS)).html()
    const positions = [ALERTS, SETTINGS_LINK, FILTER_CHIPS, COLONY_CARD, STATS_LINE, PRODUCTION_SECTION].map(marker => html.indexOf(marker))

    expect(positions.every(position => position >= 0)).toBe(true)
    expect(positions).toEqual([...positions].sort((left, right) => left - right))
  })
})

describe('PlanetaryInteraction production table fold', () => {
  it('keeps the production table folded until the section is opened', async () => {
    const wrapper = await mountView(PRODUCTION_TIERS)
    const foldedHtml = wrapper.html()

    await wrapper.get(PRODUCTION_TOGGLE).trigger('click')

    expect({
      foldedTableRendered: foldedHtml.includes(PRODUCTION_TABLE),
      openedTableRendered: wrapper.html().includes(PRODUCTION_TABLE),
    }).toEqual({ foldedTableRendered: false, openedTableRendered: true })
  })

  it('titles the folded section with the production title', async () => {
    const wrapper = await mountView(PRODUCTION_TIERS)

    expect(wrapper.get(PRODUCTION_TOGGLE).text()).toContain(en.pi.production.title)
  })

  it('renders no production section when there is no production', async () => {
    const wrapper = await mountView([])

    expect(wrapper.html()).not.toContain(PRODUCTION_SECTION)
  })
})

describe('PlanetaryInteraction filter chips with a zero count', () => {
  it('stay readable: no global opacity, slate-400 text, dimmed border', async () => {
    const wrapper = await mountView(PRODUCTION_TIERS)
    const zeroChips = wrapper.findAll(ZERO_COUNT_CHIPS)

    expect(zeroChips.length).toBeGreaterThan(0)
    expect(zeroChips.map(chip => [
      chip.classes().includes('opacity-40'),
      chip.classes().includes('text-slate-400'),
      chip.classes().includes('border-slate-800/50'),
    ])).toEqual(zeroChips.map(() => [false, true, true]))
  })
})
