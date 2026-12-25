import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProductionChainJobTree from '@/components/group-industry/ProductionChainJobTree.vue'
import type { ChainNode, ChainStatus } from '@/stores/group-industry/types'
import { chainNode } from '../../productionChainNodes'

const COPY_COUNT = '[data-testid="chain-copy-count"]'
const PLANNED_DURATION = '[data-testid="chain-planned-copy-duration"]'
const UNKNOWN_DURATION = '[data-testid="chain-planned-copy-duration-unknown"]'
const SIXTEEN_ATTEMPTS = 16

function fenrirCopy(id: string, overrides: Partial<ChainNode> = {}): ChainNode {
  return chainNode({
    id,
    stage: 'blueprint',
    activity: 'copy',
    typeId: 20_125,
    typeName: 'Fenrir Blueprint',
    parentId: 'invention-fenrir',
    level: 2,
    runs: 1,
    status: 'todo',
    plannedCopyDuration: { seconds: 3_600, missingData: [], characterName: null },
    ...overrides,
  })
}

function copies(count: number, overrides: Partial<ChainNode> = {}, prefix = 'copy'): ChainNode[] {
  return Array.from({ length: count }, (_unused, index) => fenrirCopy(`${prefix}-${index + 1}`, overrides))
}

function mountTree(nodes: ChainNode[], statusFilter?: ChainStatus[]) {
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(ProductionChainJobTree, { props: { nodes, selectedId: null, statusFilter }, global: { plugins: [i18n] } })
}

describe('job tree copy steps of an invention plan', () => {
  it('shows sixteen identical copies as one row marked with their count', () => {
    const wrapper = mountTree(copies(SIXTEEN_ATTEMPTS))

    expect(wrapper.findAll('[data-testid^="chain-row-"]')).toHaveLength(1)
    expect(wrapper.get('[data-testid="chain-row-copy-1"]').get(COPY_COUNT).text()).toBe('× 16')
  })

  it('counts the grouped copies as one job in the level header', () => {
    const wrapper = mountTree([...copies(SIXTEEN_ATTEMPTS), chainNode({ id: 'invention', stage: 'component', activity: 'invention', level: 2, typeName: 'Fenrir' })])

    expect(wrapper.get('[data-testid="chain-level-2"]').text()).toContain('2 jobs')
  })

  it('shows no marker on a copy that is alone', () => {
    const wrapper = mountTree(copies(1))

    expect(wrapper.find(COPY_COUNT).exists()).toBe(false)
    expect(wrapper.get(PLANNED_DURATION).text()).toBe('Planned: 1h')
  })

  it('shows the total planned duration of the grouped copies instead of the single one', () => {
    const wrapper = mountTree(copies(SIXTEEN_ATTEMPTS))

    expect(wrapper.get(PLANNED_DURATION).text()).toBe('Planned: 16h for 16 copies')
  })

  it('keeps the unknown planned duration rendering when the duration is unknown', () => {
    const wrapper = mountTree(copies(3, { plannedCopyDuration: { seconds: null, missingData: [{ reason: 'copy_base_time', typeId: 20_125 }], characterName: null } }))

    expect(wrapper.find(PLANNED_DURATION).exists()).toBe(false)
    expect(wrapper.find(UNKNOWN_DURATION).exists()).toBe(true)
    expect(wrapper.get(COPY_COUNT).text()).toBe('× 3')
  })

  it('keeps a delivered copy apart from the copies that stay grouped', () => {
    const wrapper = mountTree([...copies(3), fenrirCopy('copy-delivered', { status: 'done' })])

    expect(wrapper.findAll('[data-testid^="chain-row-"]')).toHaveLength(2)
    expect(wrapper.get('[data-testid="chain-row-copy-1"]').get(COPY_COUNT).text()).toBe('× 3')
    expect(wrapper.get('[data-testid="chain-row-copy-delivered"]').find(COPY_COUNT).exists()).toBe(false)
    expect(wrapper.get('[data-testid="chain-level-2"]').text()).toContain('2 jobs')
  })

  it('groups only the copies visible through the status filter', () => {
    const wrapper = mountTree([...copies(3), ...copies(2, { status: 'done' }, 'delivered')], ['done'])

    expect(wrapper.findAll('[data-testid^="chain-row-"]')).toHaveLength(1)
    expect(wrapper.get('[data-testid="chain-row-delivered-1"]').get(COPY_COUNT).text()).toBe('× 2')
    expect(wrapper.get('[data-testid="chain-level-2"]').text()).toContain('1 job')
  })
})
