import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import type { LocationQuery } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MarketBrowser from '@/views/MarketBrowser.vue'
import { apiRequest } from '@/services/api'
import { useMarketStore } from '@/stores/market'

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
const DRONE_GROUP_ID = 18
const HINT_EN = 'Right click or press Delete to hide this category'

async function mountBrowser(locale: 'en' | 'fr' = 'en'): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint === '/market/groups') {
      return [
        { id: SHIP_GROUP_ID, name: 'Ship', parentId: null, hasChildren: true, hasTypes: false },
        { id: DRONE_GROUP_ID, name: 'Drone', parentId: null, hasChildren: true, hasTypes: false },
      ]
    }
    if (endpoint === '/me/settings') return { effectiveMarketStructureName: null }
    return []
  }) as never)
  const wrapper = mount(MarketBrowser, {
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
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
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

function pill(wrapper: VueWrapper, name: string) {
  const button = wrapper.findAll('button').find(candidate => candidate.text() === name)
  if (!button) throw new Error(`No pill ${name}`)
  return button
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  route.query = {}
  setActivePinia(createPinia())
})

describe('MarketBrowser category pills keyboard access', () => {
  it('excludes the focused category on Delete, like the right click', async () => {
    const wrapper = await mountBrowser()

    await pill(wrapper, 'Ship').trigger('keydown', { key: 'Delete' })

    expect(useMarketStore().excludedGroupIds.has(SHIP_GROUP_ID)).toBe(true)
    expect(useMarketStore().excludedGroupIds.has(DRONE_GROUP_ID)).toBe(false)
  })

  it('brings the category back on a second Delete', async () => {
    const wrapper = await mountBrowser()

    await pill(wrapper, 'Ship').trigger('keydown', { key: 'Delete' })
    await pill(wrapper, 'Ship').trigger('keydown', { key: 'Delete' })

    expect(useMarketStore().excludedGroupIds.has(SHIP_GROUP_ID)).toBe(false)
  })

  it('keeps the right click gesture', async () => {
    const wrapper = await mountBrowser()

    await pill(wrapper, 'Drone').trigger('contextmenu')

    expect(useMarketStore().excludedGroupIds.has(DRONE_GROUP_ID)).toBe(true)
  })

  it('names the shortcut for assistive technology without showing it', async () => {
    const wrapper = await mountBrowser()
    const ship = pill(wrapper, 'Ship')

    expect(ship.attributes('aria-keyshortcuts')).toBe('Delete')
    const hint = wrapper.find(`#${ship.attributes('aria-describedby')}`)
    expect(hint.text()).toBe(HINT_EN)
    expect(hint.classes()).toContain('sr-only')
  })

  it('translates the hint', async () => {
    const wrapper = await mountBrowser('fr')
    const ship = pill(wrapper, 'Ship')

    expect(wrapper.find(`#${ship.attributes('aria-describedby')}`).text()).toBe(fr.market.categoryHideHint)
    expect(fr.market.categoryHideHint).not.toBe(HINT_EN)
  })
})
