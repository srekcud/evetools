import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProfitMarginTab from '@/components/industry/ProfitMarginTab.vue'
import { apiRequest } from '@/services/api'
import { OPPORTUNITY_SUGGESTION_COUNT } from '@/utils/marginSuggestions'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const PROJECTS_ENDPOINT = '/industry/projects'
const OPPORTUNITIES_ENDPOINT = '/industry/opportunities'
const LOOKUP_ENDPOINT = '/industry/types/'
const MARGIN_ENDPOINT = '/industry/profit-margin/'

const item = (typeId: number, typeName: string) => ({ typeId, typeName, meLevel: 10, teLevel: 20, runs: 1 })

const PROJECTS = [
  { id: 'p1', name: 'Run one', status: 'in_progress', items: [item(1001, 'Alpha'), item(1002, 'Bravo')] },
  { id: 'p2', name: 'Run two', status: 'completed', items: [item(1003, 'Charlie')] },
]

const RANKING_ROWS = [
  { typeId: 1001, typeName: 'Alpha' },
  ...Array.from({ length: OPPORTUNITY_SUGGESTION_COUNT + 2 }, (_, index) => ({ typeId: 2000 + index, typeName: `Ranked ${index}` })),
]

function answerWith(projects: unknown, opportunities: unknown): void {
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === PROJECTS_ENDPOINT) return projects instanceof Error ? Promise.reject(projects) : Promise.resolve(projects)
    if (endpoint.startsWith(OPPORTUNITIES_ENDPOINT)) return opportunities instanceof Error ? Promise.reject(opportunities) : Promise.resolve(opportunities)
    if (endpoint.startsWith(LOOKUP_ENDPOINT)) return Promise.resolve({ typeId: Number(endpoint.slice(LOOKUP_ENDPOINT.length)), typeName: 'Looked up', isT2: false })
    return Promise.resolve(undefined)
  })
}

async function mountMarginsTab(locale: 'en' | 'fr' = 'en'): Promise<VueWrapper> {
  const wrapper = mount(ProfitMarginTab, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr }, missingWarn: false, fallbackWarn: false })], stubs: { ProductSearch: true } },
  })
  await flushPromises()
  return wrapper
}

function suggestionNames(wrapper: VueWrapper, group: string): string[] {
  return wrapper.findAll(`[data-testid="margin-suggestions-${group}"] [data-testid="margin-suggestion"]`).map(button => button.text())
}

describe('ProfitMarginTab suggestions', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
  })

  it('offers the final products of the projects that are not completed', async () => {
    answerWith(PROJECTS, { rows: [] })

    const wrapper = await mountMarginsTab()

    expect(suggestionNames(wrapper, 'projects')).toEqual(['Alpha', 'Bravo'])
  })

  it('offers the top of the ranking after the projects, without the products already offered', async () => {
    answerWith(PROJECTS, { rows: RANKING_ROWS })

    const wrapper = await mountMarginsTab()

    const ranked = suggestionNames(wrapper, 'ranking')
    expect(ranked).toHaveLength(OPPORTUNITY_SUGGESTION_COUNT)
    expect(ranked[0]).toBe('Ranked 0')
    expect(ranked).not.toContain('Alpha')
  })

  it('analyses the product of a suggestion in one click', async () => {
    answerWith(PROJECTS, { rows: [] })
    const wrapper = await mountMarginsTab()

    await wrapper.findAll('[data-testid="margin-suggestion"]')[1].trigger('click')
    await flushPromises()

    const endpoints = vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint)
    expect(endpoints).toContain(`${LOOKUP_ENDPOINT}1002`)
    expect(endpoints.some(endpoint => endpoint.startsWith(`${MARGIN_ENDPOINT}1002`))).toBe(true)
  })

  it('titles the two lists in French', async () => {
    answerWith(PROJECTS, { rows: RANKING_ROWS })

    const wrapper = await mountMarginsTab('fr')

    expect(wrapper.get('[data-testid="margin-suggestions-projects"]').text()).toContain(fr.industry.margins.suggestionsProjects)
    expect(wrapper.get('[data-testid="margin-suggestions-ranking"]').text()).toContain(fr.industry.margins.suggestionsRanking)
  })

  it('keeps the empty message and offers nothing when both reads fail', async () => {
    answerWith(new Error('down'), new Error('down'))

    const wrapper = await mountMarginsTab()

    expect(wrapper.find('[data-testid="margin-suggestions-projects"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="margin-suggestions-ranking"]').exists()).toBe(false)
    expect(wrapper.text()).toContain(en.industry.margins.selectItem)
  })

  it('still offers the ranking when the projects cannot be read', async () => {
    answerWith(new Error('down'), { rows: RANKING_ROWS })

    const wrapper = await mountMarginsTab()

    expect(wrapper.find('[data-testid="margin-suggestions-projects"]').exists()).toBe(false)
    expect(suggestionNames(wrapper, 'ranking')[0]).toBe('Alpha')
  })
})
