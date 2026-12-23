import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import AppraisalInputPanel from '@/components/appraisal/AppraisalInputPanel.vue'
import MiningValuationControls from '@/components/ledger/MiningValuationControls.vue'
import MarketSearch from '@/components/market/MarketSearch.vue'
import MarketStructuresSettings from '@/components/settings/MarketStructuresSettings.vue'
import { apiRequest, authFetch } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
  authFetch: vi.fn(),
}))

enableAutoUnmount(afterEach)

const SEARCH_DEBOUNCE_MS = 300
const MARKET_SEARCH_DEBOUNCE_MS = 500
const TRITANIUM = { typeId: 34, typeName: 'Tritanium', groupName: 'Mineral', categoryName: 'Material', jitaSell: 5 }
const TRITANIUM_ORE = { typeId: 1230, typeName: 'Veldspar', groupName: 'Ore', categoryName: 'Asteroid', jitaSell: 12 }
const KEEPSTAR = { id: 1001, name: 'C-J6MT - 1st Taj Mahgoon', typeId: 35834, solarSystemId: 30000001 }
const FORTIZAR = { id: 1002, name: 'Jita IV - Moon 4 - Fortizar', typeId: 35833, solarSystemId: 30000142 }

const sources = import.meta.glob('/src/**/*.vue', { query: '?raw', import: 'default', eager: true }) as Record<string, string>

function i18nPlugin() {
  return createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
}

async function type(wrapper: VueWrapper, text: string, delay = SEARCH_DEBOUNCE_MS): Promise<void> {
  await wrapper.get('input[role="combobox"]').setValue(text)
  await vi.advanceTimersByTimeAsync(delay)
  await flushPromises()
}

async function press(wrapper: VueWrapper, key: string): Promise<void> {
  await wrapper.get('input[role="combobox"]').trigger('keydown', { key })
}

beforeEach(() => {
  vi.useFakeTimers()
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(authFetch).mockReset()
  vi.unstubAllGlobals()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('autocomplete lists stay out of the mouse-only pattern', () => {
  it('has no component that selects on mousedown', () => {
    const selectingOnMousedown = Object.entries(sources)
      .filter(([, source]) => /@mousedown\.prevent="/.test(source))
      .map(([path]) => path)

    expect(selectingOnMousedown).toEqual([])
  })

  it('has no mousedown guard on a list that does not expose option rows', () => {
    const withoutOptions = Object.entries(sources)
      .filter(([, source]) => /@mousedown\.prevent(?!=)/.test(source))
      .filter(([, source]) => !source.includes('role="option"') && !source.includes('useCombobox'))
      .map(([path]) => path)

    expect(withoutOptions).toEqual([])
  })
})

describe('MarketSearch', () => {
  async function mountSearch(): Promise<VueWrapper> {
    vi.mocked(apiRequest).mockResolvedValue({ results: [TRITANIUM, TRITANIUM_ORE] })
    const wrapper = mount(MarketSearch, { global: { plugins: [i18nPlugin()] } })
    await type(wrapper, 'tri')
    return wrapper
  }

  it('chooses a product with the arrow keys and Enter', async () => {
    const wrapper = await mountSearch()

    expect(wrapper.get('input').attributes('role')).toBe('combobox')
    await press(wrapper, 'ArrowDown')
    await press(wrapper, 'ArrowDown')
    await press(wrapper, 'Enter')

    expect(wrapper.emitted('select')).toEqual([[TRITANIUM_ORE]])
    expect(wrapper.findAll('[role="option"]')).toHaveLength(0)
  })

  it('chooses a product on click and announces the result count', async () => {
    const wrapper = await mountSearch()

    expect(wrapper.get('[role="status"]').text()).toBe('2 results')
    await wrapper.findAll('[role="option"]')[0]?.trigger('click')

    expect(wrapper.emitted('select')).toEqual([[TRITANIUM]])
  })

  it('closes the list on Escape and when the field loses focus', async () => {
    const wrapper = await mountSearch()

    await press(wrapper, 'Escape')
    expect(wrapper.findAll('[role="option"]')).toHaveLength(0)

    await press(wrapper, 'ArrowDown')
    expect(wrapper.findAll('[role="option"]')).toHaveLength(2)
    await wrapper.get('input').trigger('blur')
    expect(wrapper.findAll('[role="option"]')).toHaveLength(0)
  })
})

describe('AppraisalInputPanel structure search', () => {
  function mountPanel(): VueWrapper {
    return mount(AppraisalInputPanel, {
      props: {
        inputText: '',
        selectedFormat: 'auto',
        detectedFormat: null,
        selectedStructure: { id: null, name: '' },
        isLoading: false,
        hasInput: false,
        hasResults: false,
      },
      global: { plugins: [i18nPlugin()] },
    })
  }

  function structureField(wrapper: VueWrapper) {
    return wrapper.get('input[role="combobox"]')
  }

  it('chooses a structure with the arrow keys and Enter', async () => {
    vi.mocked(authFetch).mockResolvedValue(new Response(JSON.stringify({ results: [KEEPSTAR, FORTIZAR] })))
    const wrapper = mountPanel()

    await structureField(wrapper).setValue('jita')
    await vi.advanceTimersByTimeAsync(SEARCH_DEBOUNCE_MS)
    await flushPromises()
    await structureField(wrapper).trigger('keydown', { key: 'ArrowDown' })
    await structureField(wrapper).trigger('keydown', { key: 'ArrowDown' })
    await structureField(wrapper).trigger('keydown', { key: 'Enter' })

    expect(wrapper.emitted('update:selectedStructure')).toEqual([[{ id: FORTIZAR.id, name: FORTIZAR.name }]])
  })

  it('shows an error under the field when the search fails', async () => {
    vi.mocked(authFetch).mockResolvedValue(new Response('boom', { status: 500 }))
    const wrapper = mountPanel()

    await structureField(wrapper).setValue('jita')
    await vi.advanceTimersByTimeAsync(SEARCH_DEBOUNCE_MS)
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('The structure search failed. Try again.')
  })
})

describe('MiningValuationControls structure search', () => {
  it('shows an error under the field when the search fails', async () => {
    vi.stubGlobal('fetch', vi.fn().mockRejectedValue(new TypeError('network down')))
    const wrapper = mount(MiningValuationControls, {
      props: { structure: { id: null, name: '' }, exportTax: 0 },
      global: { plugins: [i18nPlugin()] },
    })

    await type(wrapper, 'jita')

    expect(wrapper.get('[role="alert"]').text()).toBe('The structure search failed. Try again.')
  })
})

describe('MiningValuationControls structure sync', () => {
  it('shows an error when the structure market sync fails', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValue(new Response('boom', { status: 500 })))
    const wrapper = mount(MiningValuationControls, {
      props: { structure: { id: KEEPSTAR.id, name: KEEPSTAR.name }, exportTax: 0 },
      global: { plugins: [i18nPlugin()] },
    })

    await wrapper.get('button[aria-label="Sync structure prices"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe('The structure market sync failed. Try again.')
  })
})

describe('MarketStructuresSettings structure search', () => {
  it('shows an error under the field when the search fails', async () => {
    vi.mocked(apiRequest).mockImplementation(async (path: string) => {
      if (path === '/me/settings') return { preferredMarketStructureId: null, preferredMarketStructureName: null, marketStructures: [] }
      throw new Error('Search unavailable')
    })
    const wrapper = mount(MarketStructuresSettings, { global: { plugins: [i18nPlugin()] } })
    await flushPromises()

    await type(wrapper, 'jita', MARKET_SEARCH_DEBOUNCE_MS)

    expect(wrapper.get('[role="alert"]').text()).toBe('The structure search failed. Try again.')
  })
})
