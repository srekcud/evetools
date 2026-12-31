import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProductionChainJobTree from '@/components/group-industry/ProductionChainJobTree.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, ChainNode, ChainStatus } from '@/stores/group-industry/types'
import { chainNode } from '../../productionChainNodes'
import { bomLine, jobMatch } from './companionFixtures'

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

function mountTree(nodes: ChainNode[], statusFilter?: ChainStatus[], bomItems: BomItem[] = []) {
  setActivePinia(createPinia())
  useGroupProjectStore().bomItems = bomItems
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(ProductionChainJobTree, { props: { nodes, selectedId: null, statusFilter, canUnlinkJobs: true }, global: { plugins: [i18n] } })
}

function copyLine(id: string, matchedRuns: number, esiJobIds: number[] = []): BomItem {
  return bomLine({
    id,
    typeId: 20_125,
    typeName: 'Fenrir Blueprint',
    isJob: true,
    jobGroup: 'blueprint',
    activityType: 'copy',
    runs: 1,
    matchedRuns,
    jobMatches: esiJobIds.map(esiJobId => jobMatch({ id: `match-${id}-${esiJobId}`, bomLineId: id, esiJobId, status: 'active', runs: 1 })),
  })
}

function copyLines(count: number, esiJobId: number, prefix = 'copy'): BomItem[] {
  return Array.from({ length: count }, (_unused, index) => copyLine(`${prefix}-${index + 1}`, 1, [esiJobId]))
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

  it('shows the group quantity instead of the quantity of the first line', () => {
    const wrapper = mountTree(copies(10))

    expect(wrapper.get('[data-testid="chain-runs"]').text()).toBe('10')
  })

  it('keeps the quantity of a copy that is alone', () => {
    const wrapper = mountTree(copies(1))

    expect(wrapper.get('[data-testid="chain-runs"]').text()).toBe('1')
  })

  it('totals the matched runs of the grouped lines', () => {
    const wrapper = mountTree(copies(10), undefined, copyLines(10, 9_001))

    expect(wrapper.get('[data-testid="matched-runs"]').text()).toBe('10 runs matched')
  })

  it('keeps the matched runs of a copy that is alone', () => {
    const wrapper = mountTree(copies(1), undefined, copyLines(1, 9_001))

    expect(wrapper.get('[data-testid="matched-runs"]').text()).toBe('1 runs matched')
  })

  it('shows one job with the real runs when a single job is spread over the grouped lines', () => {
    const wrapper = mountTree(copies(10), undefined, copyLines(10, 9_001))

    const jobs = wrapper.findAll('[data-testid="job-match"]')
    expect(jobs).toHaveLength(1)
    expect(jobs[0].text()).toContain('10 Runs')
  })

  it('keeps separate jobs apart in the group', () => {
    const lines = [...copyLines(3, 9_001, 'first'), ...copyLines(2, 9_002, 'second')]
    const wrapper = mountTree([...copies(3, {}, 'first'), ...copies(2, {}, 'second')], undefined, lines)

    const jobs = wrapper.findAll('[data-testid="job-match"]')
    expect(jobs).toHaveLength(2)
    expect(jobs.map(job => job.text().match(/(\d+) Runs/)?.[1])).toEqual(['3', '2'])
  })

  it('offers to unlink the match of a copy that is alone but not the shared match of a group', () => {
    const alone = mountTree(copies(1), undefined, copyLines(1, 9_001))
    const grouped = mountTree(copies(10), undefined, copyLines(10, 9_001))

    expect(alone.find('[data-testid="job-match-unlink"]').exists()).toBe(true)
    expect(grouped.find('[data-testid="job-match-unlink"]').exists()).toBe(false)
  })
})
