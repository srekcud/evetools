import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import type { LocationQuery } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MarketBrowser from '@/views/MarketBrowser.vue'
import { apiRequest } from '@/services/api'
import { useMarketStore, type MarketSearchItem } from '@/stores/market'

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

const SHIP_GROUP_ID = 4
const PROMPT = 'Search items...'
const HIDDEN_BY_CATEGORIES = 'All results are hidden by the category filters'
const RESULTS_TABLE = 'market-results-table-stub'

const SCORPION: MarketSearchItem = {
  typeId: 640,
  typeName: 'Scorpion',
  groupName: 'Battleship',
  categoryName: 'Ship',
  jitaSell: 18_400_000,
  jitaBuy: 17_100_000,
  spread: 1_300_000,
  avgDailyVolume: 410,
  change30d: 1.5,
}

async function mountBrowser(searchAnswer: MarketSearchItem[]): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint === '/market/groups') return [{ id: SHIP_GROUP_ID, name: 'Ship', parentId: null, hasChildren: true, hasTypes: false }]
    if (endpoint.startsWith('/market/search')) return { results: searchAnswer }
    if (endpoint === '/me/settings') return { effectiveMarketStructureName: null }
    return []
  }) as never)
  const wrapper = mount(MarketBrowser, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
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
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  route.query = {}
  setActivePinia(createPinia())
})

describe('MarketBrowser empty states', () => {
  it('shows the search prompt before any search', async () => {
    const wrapper = await mountBrowser([])

    expect(wrapper.text()).toContain(PROMPT)
    expect(wrapper.text()).not.toContain('No result for')
  })

  it('names the query that matched nothing instead of repeating the search prompt', async () => {
    const wrapper = await mountBrowser([])

    await useMarketStore().searchItems('zzzz')
    await flushPromises()

    expect(wrapper.text()).toContain('No result for “zzzz”')
    expect(wrapper.text()).not.toContain(PROMPT)
  })

  it('says the results are hidden by the category filters and brings them back with Reset', async () => {
    const wrapper = await mountBrowser([SCORPION])
    const store = useMarketStore()

    await store.searchItems('scorpion')
    store.toggleGroupExclusion(SHIP_GROUP_ID)
    await flushPromises()

    expect(wrapper.text()).toContain(HIDDEN_BY_CATEGORIES)
    expect(wrapper.text()).not.toContain(PROMPT)
    expect(wrapper.html()).not.toContain(RESULTS_TABLE)

    const reset = wrapper.findAll('button').find(button => button.text() === 'Reset filters')
    await reset?.trigger('click')
    await flushPromises()

    expect(wrapper.text()).not.toContain(HIDDEN_BY_CATEGORIES)
    expect(wrapper.html()).toContain(RESULTS_TABLE)
  })

  it('shows neither empty message while results are visible', async () => {
    const wrapper = await mountBrowser([SCORPION])

    await useMarketStore().searchItems('scorpion')
    await flushPromises()

    expect(wrapper.html()).toContain(RESULTS_TABLE)
    expect(wrapper.text()).not.toContain(HIDDEN_BY_CATEGORIES)
    expect(wrapper.text()).not.toContain('No result for')
    expect(wrapper.text()).not.toContain(PROMPT)
  })
})
