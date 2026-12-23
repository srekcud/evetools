import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProductionChainFlow from '@/components/group-industry/ProductionChainFlow.vue'
import type { ChainNode, ChainStatus } from '@/stores/group-industry/types'
import { messageOf, type TestLocale } from '../../localeTexts'
import { chainNode } from '../../productionChainNodes'

enableAutoUnmount(afterEach)

const LONG_TYPE_NAME = 'Prototype Hull Assembly Array Reinforced Capital Propulsion Engine Housing For Heavy Industrial Platforms'

function component(id: string, overrides: Partial<ChainNode> = {}): ChainNode {
  return chainNode({
    id,
    stage: 'component',
    typeId: 2_183,
    typeName: 'Hammerhead I',
    activity: 'manufacturing',
    runs: 1,
    status: 'todo',
    ...overrides,
  })
}

function copies(prefix: string, count: number, status: ChainStatus, overrides: Partial<ChainNode> = {}): ChainNode[] {
  return Array.from({ length: count }, (_, index) => component(`${prefix}-${index + 1}`, { status, ...overrides }))
}

function mountFlow(nodes: ChainNode[], options: { locale?: TestLocale; statusFilter?: ChainStatus[] } = {}): VueWrapper {
  const i18n = createI18n({ legacy: false, locale: options.locale ?? 'en', messages: { en, fr } })
  return mount(ProductionChainFlow, {
    props: { nodes, statusFilter: options.statusFilter },
    global: { plugins: [i18n] },
  })
}

function jobsAndRuns(locale: TestLocale, jobs: number, runs: number): string {
  const runsLabel = messageOf(locale, 'groupIndustry.chain.flow.groupRuns').split(' | ')[runs === 1 ? 0 : 1].replace('{n}', String(runs))
  return `${messageOf(locale, 'groupIndustry.chain.flow.groupJobs').replace('{count}', String(jobs))} × ${runsLabel}`
}

function statusChip(locale: TestLocale, status: ChainStatus, count: number): string {
  return `${messageOf(locale, `groupIndustry.chain.status.${status}`)} ${count}`
}

function cardText(wrapper: VueWrapper, testId: string): string {
  return wrapper.get(`[data-testid="${testId}"]`).text().replace(/\s+/g, ' ')
}

describe('production chain overview grouping', () => {
  it('shows twelve identical nodes as one card with the job count, the runs and one chip per status', () => {
    const wrapper = mountFlow([...copies('hull-todo', 9, 'todo'), ...copies('hull-active', 3, 'active')])

    expect(wrapper.find('[data-testid="chain-group-hull-todo-1"]').exists()).toBe(true)
    expect(wrapper.findAll('[data-testid^="chain-node-"]')).toHaveLength(0)
    expect(wrapper.findAll('[data-testid^="chain-group-"]')).toHaveLength(1)
    const text = cardText(wrapper, 'chain-group-hull-todo-1')
    expect(text).toContain('Hammerhead I')
    expect(text).toContain(jobsAndRuns('en', 12, 1))
    expect(text.indexOf(statusChip('en', 'todo', 9))).toBeGreaterThanOrEqual(0)
    expect(text.indexOf(statusChip('en', 'active', 3))).toBeGreaterThan(text.indexOf(statusChip('en', 'todo', 9)))
    expect(wrapper.get('[data-testid="chain-group-hull-todo-1"]').classes()).toContain('border-l-slate-600')
  })

  it('writes the job count, the runs and the status chips in French', () => {
    const wrapper = mountFlow([
      component('merlin-1', { typeId: 603, typeName: 'Merlin', runs: 5, status: 'blocked' }),
      component('merlin-2', { typeId: 603, typeName: 'Merlin', runs: 5, status: 'blocked' }),
      component('merlin-3', { typeId: 603, typeName: 'Merlin', runs: 5, status: 'missing_materials' }),
    ], { locale: 'fr' })

    expect(wrapper.find('[data-testid="chain-group-merlin-1"]').exists()).toBe(true)
    const text = cardText(wrapper, 'chain-group-merlin-1')
    expect(text).toContain(jobsAndRuns('fr', 3, 5))
    expect(text).toContain(statusChip('fr', 'blocked', 2))
    expect(text).toContain(statusChip('fr', 'missing_materials', 1))
    expect(wrapper.get('[data-testid="chain-group-merlin-1"]').classes()).toContain('border-l-amber-500')
  })

  it('keeps a node with its own runs as a plain node card next to the group of the others', () => {
    const wrapper = mountFlow([
      component('rifter-1', { typeId: 587, typeName: 'Rifter' }),
      component('rifter-2', { typeId: 587, typeName: 'Rifter' }),
      component('rifter-3', { typeId: 587, typeName: 'Rifter', runs: 5 }),
    ])

    expect(wrapper.find('[data-testid="chain-group-rifter-1"]').exists()).toBe(true)
    expect(cardText(wrapper, 'chain-group-rifter-1')).toContain(jobsAndRuns('en', 2, 1))
    expect(wrapper.find('[data-testid="chain-node-rifter-3"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="chain-node-rifter-1"]').exists()).toBe(false)
    expect(wrapper.findAll('[data-testid^="chain-group-"]')).toHaveLength(1)
  })

  it('applies the status filter before grouping so the card counts only the kept nodes', () => {
    const wrapper = mountFlow([...copies('hull-todo', 9, 'todo'), ...copies('hull-active', 3, 'active')], { statusFilter: ['todo'] })

    expect(wrapper.find('[data-testid="chain-group-hull-todo-1"]').exists()).toBe(true)
    const text = cardText(wrapper, 'chain-group-hull-todo-1')
    expect(text).toContain(jobsAndRuns('en', 9, 1))
    expect(text).toContain(statusChip('en', 'todo', 9))
    expect(text).not.toContain(messageOf('en', 'groupIndustry.chain.status.active'))
  })

  it('counts the done fold in nodes and groups the identical done nodes inside the fold', () => {
    const wrapper = mountFlow([
      ...copies('hull', 3, 'todo'),
      component('hull-done', { status: 'done' }),
      ...copies('punisher', 3, 'done', { typeId: 597, typeName: 'Punisher', runs: 2 }),
    ])

    const fold = wrapper.get('[data-testid="chain-done-components"]')
    expect(fold.text()).toContain(messageOf('en', 'groupIndustry.chain.flow.doneCount').replace('{count}', '4'))
    expect(fold.find('[data-testid="chain-node-hull-done"]').exists()).toBe(true)
    expect(fold.find('[data-testid="chain-group-punisher-1"]').exists()).toBe(true)
    expect(fold.get('[data-testid="chain-group-punisher-1"]').text()).toContain(jobsAndRuns('en', 3, 2))
    expect(wrapper.get('[data-testid="chain-column-components"] > [data-testid="chain-group-hull-1"]').text()).toContain(jobsAndRuns('en', 3, 1))
  })

  it('never groups the sale nodes', () => {
    const sale = { stage: 'sale', typeId: null, typeName: null, activity: null, runs: null, status: 'active', soldQuantity: 5, grossRevenue: 3_600_000 } as const
    const wrapper = mountFlow([chainNode({ ...sale, id: 'sale-1' }), chainNode({ ...sale, id: 'sale-2' })])

    expect(wrapper.find('[data-testid="chain-node-sale-1"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="chain-node-sale-2"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid^="chain-group-"]').exists()).toBe(false)
  })

  it('emits select with the first node of the group when the group card is clicked', async () => {
    const wrapper = mountFlow(copies('hull', 4, 'todo'))

    const card = wrapper.find('[data-testid="chain-group-hull-1"]')
    expect(card.exists()).toBe(true)
    await card.trigger('click')

    expect(wrapper.emitted('select')).toEqual([['hull-1']])
    expect(card.attributes('title')).toContain(messageOf('en', 'groupIndustry.chain.flow.openInTree'))
  })

  it('truncates a type name of one hundred characters on the group card and keeps it whole in the title', () => {
    expect(LONG_TYPE_NAME.length).toBeGreaterThanOrEqual(100)
    const wrapper = mountFlow(copies('hull', 6, 'todo', { typeName: LONG_TYPE_NAME }))

    const card = wrapper.find('[data-testid="chain-group-hull-1"]')
    expect(card.exists()).toBe(true)
    const name = card.get(`[title="${LONG_TYPE_NAME}"]`)
    expect(name.classes()).toContain('truncate')
    expect(name.text()).toBe(LONG_TYPE_NAME)
    expect(card.text()).toContain(jobsAndRuns('en', 6, 1))
  })

  it('colours the edge after the dominant status and not after the first node', () => {
    const wrapper = mountFlow([component('hull-1', { status: 'todo' }), ...copies('hull-blocked', 3, 'blocked')])

    expect(wrapper.get('[data-testid="chain-group-hull-1"]').classes()).toContain('border-l-amber-500')
  })

  it('omits the runs part of the count when the runs are unknown', () => {
    const wrapper = mountFlow(copies('hull', 3, 'todo', { runs: null }))

    const text = cardText(wrapper, 'chain-group-hull-1')
    expect(text).toContain(messageOf('en', 'groupIndustry.chain.flow.groupJobs').replace('{count}', '3'))
    expect(text).not.toContain('×')
  })

  it('shows the activity label of the grouped nodes and a placeholder when the type is unknown', () => {
    const wrapper = mountFlow(copies('copy', 2, 'todo', { activity: 'copy', typeId: null, typeName: null }))

    expect(cardText(wrapper, 'chain-group-copy-1')).toContain(messageOf('en', 'groupIndustry.chain.activity.copy'))
    expect(wrapper.find('[data-testid="chain-group-copy-1"] img').exists()).toBe(false)
    expect(wrapper.find('[data-testid="chain-group-copy-1"] [data-testid="chain-icon-placeholder"]').exists()).toBe(true)
  })

  it('colours each status chip with its own status classes and lets the chips wrap', () => {
    const wrapper = mountFlow([...copies('hull-todo', 2, 'todo'), ...copies('hull-active', 2, 'active')])

    const chips = wrapper.get('[data-testid="chain-group-hull-todo-1"]').findAll('span.rounded-sm')
    expect(chips.map(chip => chip.classes())).toEqual([
      expect.arrayContaining(['text-cyan-400']),
      expect.arrayContaining(['text-slate-400']),
    ])
    expect(chips[0].element.parentElement?.classList.contains('flex-wrap')).toBe(true)
  })

  it('groups two identical done nodes inside the fold', () => {
    const wrapper = mountFlow(copies('hull', 2, 'done'))

    const fold = wrapper.get('[data-testid="chain-done-components"]')
    expect(fold.find('[data-testid="chain-group-hull-1"]').exists()).toBe(true)
    expect(fold.text()).toContain(messageOf('en', 'groupIndustry.chain.flow.doneCount').replace('{count}', '2'))
  })

  it('keeps a done sale node in the sale column instead of folding it', () => {
    const wrapper = mountFlow([chainNode({ id: 'sale-done', stage: 'sale', typeId: null, typeName: null, activity: null, runs: null, status: 'done', soldQuantity: 5, grossRevenue: 3_600_000 })])

    expect(wrapper.find('[data-testid="chain-done-sale"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="chain-column-sale"] > [data-testid="chain-node-sale-done"]').exists()).toBe(true)
  })

  it('adds the count of nodes to the title of the group card', () => {
    const wrapper = mountFlow(copies('hull', 4, 'todo'))

    expect(wrapper.get('[data-testid="chain-group-hull-1"]').attributes('title')).toBe(
      `${messageOf('en', 'groupIndustry.chain.flow.openInTree')} (${jobsAndRuns('en', 4, 1)})`,
    )
  })
})
