import { mount } from '@vue/test-utils'
import SkeletonCard from '@/components/common/SkeletonCard.vue'
import SkeletonKpi from '@/components/common/SkeletonKpi.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import type { SkeletonColumn } from '@/utils/skeleton'

const REVEAL_DELAY_MS = 150
const BLOCK = '[data-testid="skeleton-block"]'

const HEADERS: SkeletonColumn[] = [
  { label: 'Item', kind: 'lead' },
  { label: 'Jita Sell', align: 'end' },
  { label: 'Spread', align: 'end', cellClass: 'hidden lg:table-cell' },
]

beforeEach(() => vi.useFakeTimers())
afterEach(() => vi.useRealTimers())

function visibleBlocks(wrapper: ReturnType<typeof mount>): number {
  return wrapper.findAll(BLOCK).filter(block => !block.classes().includes('invisible')).length
}

const components = {
  rows: () => mount(SkeletonRows, { props: { label: 'Loading rows' } }),
  table: () => mount(SkeletonRows, { props: { label: 'Loading table', headers: HEADERS } }),
  kpi: () => mount(SkeletonKpi, { props: { label: 'Jobs' } }),
  card: () => mount(SkeletonCard, { props: { label: 'Loading cards' } }),
}

describe('skeleton components', () => {
  describe.each(Object.entries(components))('%s', (_name, build) => {
    it('reserves its blocks from the first frame but shows them only after 150 ms', async () => {
      const wrapper = build()
      const reserved = wrapper.findAll(BLOCK).length

      expect(reserved).toBeGreaterThan(0)
      expect(visibleBlocks(wrapper)).toBe(0)

      await vi.advanceTimersByTimeAsync(REVEAL_DELAY_MS - 1)
      expect(visibleBlocks(wrapper)).toBe(0)

      await vi.advanceTimersByTimeAsync(1)
      expect(visibleBlocks(wrapper)).toBe(reserved)
    })

    it('pulses, and stays still when the visitor prefers reduced motion', () => {
      const classes = build().get(BLOCK).classes()

      expect(classes).toContain('animate-skeleton-pulse')
      expect(classes).toContain('motion-reduce:animate-none')
    })

    it('uses the slate-700 block colour at 70 %', () => {
      expect(build().get(BLOCK).classes()).toContain('bg-slate-700/70')
    })
  })

  describe('SkeletonRows', () => {
    it('says what is loading from the first frame, in a status region', () => {
      const status = components.rows().get('[role="status"]')

      expect(status.text()).toBe('Loading rows')
    })

    it.each([
      [undefined, 6],
      [0, 6],
      [-3, 6],
      [2, 2],
      [8, 8],
      [25, 8],
    ])('draws %s last known rows as %i', (lastKnown, expected) => {
      const wrapper = mount(SkeletonRows, { props: { label: 'Loading', count: lastKnown } })

      expect(wrapper.findAll('[data-testid="skeleton-row"]')).toHaveLength(expected)
    })

    it('keeps the real column headers, visible from the first frame, and hides only the bars', () => {
      const wrapper = components.table()

      expect(wrapper.findAll('th').map(header => header.text())).toEqual(['Item', 'Jita Sell', 'Spread'])
      expect(wrapper.findAll('th').at(2)?.classes()).toContain('hidden')
      expect(wrapper.findAll('td').at(2)?.classes()).toContain('hidden')
      expect(visibleBlocks(wrapper)).toBe(0)
    })

    it('gives a list row the 56 px minimum and the lead cell of a table row a thumbnail plus two bars', () => {
      const listRow = components.rows().get('[data-testid="skeleton-row"]')
      const leadCell = components.table().get('td')

      expect(listRow.classes()).toContain('min-h-14')
      expect(leadCell.findAll(BLOCK)).toHaveLength(3)
    })

    it('draws the requested number of value columns on a list row', () => {
      const wrapper = mount(SkeletonRows, { props: { label: 'Loading', count: 1, columns: 2, lead: false } })

      expect(wrapper.get('[data-testid="skeleton-row"]').findAll(BLOCK)).toHaveLength(4)
    })
  })

  describe('SkeletonKpi', () => {
    it('keeps the real label as visible text and draws the value and two detail lines as bars', () => {
      const wrapper = components.kpi()

      expect(wrapper.text()).toBe('Jobs')
      expect(wrapper.findAll(BLOCK)).toHaveLength(3)
    })

    it('draws as many detail lines as asked', () => {
      const wrapper = mount(SkeletonKpi, { props: { label: 'Jobs', metaLines: 3 } })

      expect(wrapper.findAll(BLOCK)).toHaveLength(4)
    })
  })

  describe('SkeletonCard', () => {
    it.each([
      [undefined, 3],
      [5, 5],
      [30, 8],
    ])('draws %s last known cards as %i', (lastKnown, expected) => {
      const wrapper = mount(SkeletonCard, { props: { label: 'Loading', count: lastKnown } })

      expect(wrapper.findAll('[data-testid="skeleton-card"]')).toHaveLength(expected)
    })

    it('reserves a 72 px header and two body rows by default', () => {
      const wrapper = components.card()

      expect(wrapper.get('[data-testid="skeleton-card-header"]').classes()).toContain('h-[72px]')
      expect(wrapper.get('[data-testid="skeleton-card"]').findAll('[data-testid="skeleton-card-row"]')).toHaveLength(2)
    })

    it.each([
      [0, 0],
      [3, 3],
      [9, 3],
      [-1, 0],
    ])('clamps %i body rows to %i', (asked, expected) => {
      const wrapper = mount(SkeletonCard, { props: { label: 'Loading', count: 1, bodyRows: asked } })

      expect(wrapper.findAll('[data-testid="skeleton-card-row"]')).toHaveLength(expected)
    })

    it('says what is loading from the first frame, in a status region', () => {
      expect(components.card().get('[role="status"]').text()).toBe('Loading cards')
    })
  })
})
