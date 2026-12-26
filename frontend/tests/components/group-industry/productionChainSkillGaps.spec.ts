import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProductionChain from '@/components/group-industry/ProductionChain.vue'
import { apiRequest } from '@/services/api'
import type { ChainNode } from '@/stores/group-industry/types'
import { HAMMERHEAD_I, HAMMERHEAD_I_ID, HAMMERHEAD_II, HAMMERHEAD_II_ID, PRODUCTION_CHAIN } from '../../productionChainNodes'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-hammerhead-batch'
const GAPS = '[data-testid="chain-skill-gaps"]'
const GAP = '[data-testid="chain-skill-gap"]'
const labels = en.groupIndustry.chain.skillGaps
const ADVANCED_INDUSTRY_ID = 3_380
const MECHANICAL_ENGINEERING_ID = 3_392

function chainWithGaps(gaps: Record<string, ChainNode['skillGaps']>): ChainNode[] {
  return PRODUCTION_CHAIN.map(node => ({ ...node, skillGaps: gaps[node.id] ?? [] }))
}

async function mountTree(nodes: ChainNode[]): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockImplementation(async endpoint => (
    endpoint === `/industry/projects/${PROJECT_ID}/reactions` ? { id: PROJECT_ID, steps: [] } : { id: PROJECT_ID, nodes }
  ))
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(ProductionChain, { props: { projectId: PROJECT_ID }, global: { plugins: [i18n] } })
  await flushPromises()
  await wrapper.get('[data-testid="chain-view-tree"]').trigger('click')
  return wrapper
}

function rowOf(wrapper: VueWrapper, nodeId: string) {
  return wrapper.get(`[data-testid="chain-row-${nodeId}"]`)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('ProductionChain job tree skill gaps', () => {
  it('shows no warning on a step every candidate character can run', async () => {
    const wrapper = await mountTree(chainWithGaps({}))

    expect(wrapper.find(GAPS).exists()).toBe(false)
  })

  it('flags the step with the skill and the level it requires next to the level held', async () => {
    const wrapper = await mountTree(chainWithGaps({
      [HAMMERHEAD_II_ID]: [{ skillId: ADVANCED_INDUSTRY_ID, skillName: 'Advanced Industry', requiredLevel: 4, heldLevel: 2 }],
    }))

    const row = rowOf(wrapper, HAMMERHEAD_II_ID)
    expect(row.get(GAPS).attributes('title')).toBe(labels.title)
    const gap = row.get(GAP)
    expect(gap.text()).toBe(labels.item.replace('{skill}', 'Advanced Industry').replace('{required}', '4').replace('{held}', '2'))
    expect(rowOf(wrapper, HAMMERHEAD_I_ID).find(GAPS).exists()).toBe(false)
  })

  it('shows a skill never synchronised as unknown, never as level zero', async () => {
    const wrapper = await mountTree(chainWithGaps({
      [HAMMERHEAD_I_ID]: [{ skillId: MECHANICAL_ENGINEERING_ID, skillName: 'Mechanical Engineering', requiredLevel: 5, heldLevel: null }],
    }))

    const gap = rowOf(wrapper, HAMMERHEAD_I_ID).get(GAP)
    expect(gap.text()).toBe(labels.itemUnknown.replace('{skill}', 'Mechanical Engineering').replace('{required}', '5'))
    expect(gap.text()).not.toContain('0')
    expect(gap.classes()).toContain('text-amber-400')
  })

  it('lists every missing skill of the step', async () => {
    const wrapper = await mountTree(chainWithGaps({
      [HAMMERHEAD_II_ID]: [
        { skillId: ADVANCED_INDUSTRY_ID, skillName: 'Advanced Industry', requiredLevel: 4, heldLevel: 2 },
        { skillId: MECHANICAL_ENGINEERING_ID, skillName: 'Mechanical Engineering', requiredLevel: 5, heldLevel: null },
      ],
    }))

    expect(rowOf(wrapper, HAMMERHEAD_II_ID).findAll(GAP)).toHaveLength(2)
  })

  it('falls back to the skill identifier when its name is unknown', async () => {
    const wrapper = await mountTree(chainWithGaps({
      [HAMMERHEAD_I_ID]: [{ skillId: ADVANCED_INDUSTRY_ID, skillName: null, requiredLevel: 3, heldLevel: 1 }],
    }))

    expect(rowOf(wrapper, HAMMERHEAD_I_ID).get(GAP).text()).toContain(`#${ADVANCED_INDUSTRY_ID}`)
  })

  it('translates the warning in French', () => {
    const frenchLabels: Record<string, string> = fr.groupIndustry.chain.skillGaps
    for (const key of ['title', 'item', 'itemUnknown']) {
      expect(frenchLabels[key]).toEqual(expect.any(String))
      expect(frenchLabels[key]).not.toBe((labels as Record<string, string>)[key])
    }
  })

  it('keeps the fixture steps untouched', () => {
    expect(HAMMERHEAD_II.skillGaps).toEqual([])
    expect(HAMMERHEAD_I.skillGaps).toEqual([])
  })
})
