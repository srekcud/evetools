import { reactive } from 'vue'
import type { LocationQuery } from 'vue-router'
import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import PlanetaryInteraction from '@/views/PlanetaryInteraction.vue'
import PiPlannerTab from '@/components/planetary/PiPlannerTab.vue'
import type { Colony } from '@/stores/planetary'
import { apiRequest } from '@/services/api'
import type { PlanTemplate } from '@/utils/planetaryTemplates'
import { PLANNER_CATALOG } from '../planetaryPlannerFixtures'
import { COOLANT_LINE_TEMPLATE, RING_TEMPLATE, accountWithFactories } from '../planetaryFollowHarness'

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

const CONTEXT_ENDPOINTS = ['/planetary/planner', '/planetary/planner/account', '/planetary/templates']

const BARREN_COLONY: Colony = {
  id: 'barren',
  characterId: 2112000001,
  characterName: 'Ilyra Castell',
  planetId: 40009077,
  planetName: 'Jita IV',
  planetType: 'barren',
  solarSystemId: 30000142,
  solarSystemName: 'Jita',
  solarSystemSecurity: 0.9,
  upgradeLevel: 4,
  numPins: 12,
  lastUpdate: '2026-10-22T09:00:00+00:00',
  cachedAt: '2026-10-22T09:05:00+00:00',
  extractorCount: 2,
  factoryCount: 6,
  activeExtractors: 2,
  nearestExpiry: '2026-10-24T09:00:00+00:00',
  factoryProgress: null,
  status: 'active',
  tier: null,
  storageFull: null,
  pins: [],
  routes: [],
}

type ContextAnswer = 'served' | 'pending' | 'failing'

async function mountView(templates: PlanTemplate[], context: ContextAnswer = 'served', query: LocationQuery = {}) {
  route.query = query
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary') return Promise.resolve([BARREN_COLONY])
    if (endpoint === '/planetary/stats') return Promise.resolve({})
    if (endpoint === '/planetary/production') return Promise.resolve({ tiers: [] })
    if (endpoint === '/planetary/slots') return Promise.resolve({ characters: [], totalUsed: 0, totalMax: 0 })
    if (endpoint === '/planetary/input-needs') return Promise.resolve({ launchpads: [], colonies: [], extractions: [], weekly: [], complete: true })
    if (!CONTEXT_ENDPOINTS.includes(endpoint)) return new Promise(() => {})
    if (context === 'pending') return new Promise(() => {})
    if (context === 'failing') return Promise.reject(new Error('context unavailable'))
    if (endpoint === '/planetary/templates') return Promise.resolve(templates)
    if (endpoint === '/planetary/planner/account') return Promise.resolve({ id: 'account', ...accountWithFactories({ P1: 20, P2: 9, P3: 3, P4: 2 }) })
    return Promise.resolve({ id: 'planner', ...PLANNER_CATALOG })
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
        PiKpiCards: true,
        PiPlannerTab: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountView>>

function selectedTab(wrapper: Wrapper): string | undefined {
  return wrapper.findAll('[role="tab"]').find(tab => tab.attributes('aria-selected') === 'true')?.text()
}

const PLANNER_TAB_LABEL = en.pi.tabs.planner

enableAutoUnmount(afterEach)

describe('PlanetaryInteraction default tab', () => {
  it('opens the planner when the player has colonies and follows no plan', async () => {
    const wrapper = await mountView([{ ...RING_TEMPLATE, followed: false }, COOLANT_LINE_TEMPLATE])

    expect(selectedTab(wrapper)).toBe(PLANNER_TAB_LABEL)
    expect(wrapper.findComponent(PiPlannerTab).exists()).toBe(true)
  })

  it('opens the planner when the player has colonies and no saved plan at all', async () => {
    const wrapper = await mountView([])

    expect(selectedTab(wrapper)).toBe(PLANNER_TAB_LABEL)
  })

  it('keeps the colonies tab when the player follows a plan', async () => {
    const wrapper = await mountView([{ ...RING_TEMPLATE, followed: true }, COOLANT_LINE_TEMPLATE])

    expect(selectedTab(wrapper)).toBe(en.pi.tabs.colonies)
    expect(wrapper.findComponent(PiPlannerTab).exists()).toBe(false)
  })

  it('keeps the colonies tab while the plans are still loading', async () => {
    const wrapper = await mountView([], 'pending')

    expect(selectedTab(wrapper)).toBe(en.pi.tabs.colonies)
  })

  it('keeps the colonies tab when the plans fail to load instead of guessing that none is followed', async () => {
    const wrapper = await mountView([], 'failing')

    expect(selectedTab(wrapper)).toBe(en.pi.tabs.colonies)
    expect(wrapper.findComponent(PiPlannerTab).exists()).toBe(false)
  })

  it('keeps the colonies tab when the address names it, even when no plan is followed', async () => {
    const wrapper = await mountView([], 'served', { tab: 'colonies' })

    expect(selectedTab(wrapper)).toBe(en.pi.tabs.colonies)
  })

  it('keeps the tab named by the address when it is not the planner', async () => {
    const wrapper = await mountView([], 'served', { tab: 'stock' })

    expect(selectedTab(wrapper)).toBe(en.pi.tabs.stock)
  })
})
