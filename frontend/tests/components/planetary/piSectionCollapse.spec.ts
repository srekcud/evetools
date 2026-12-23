import { enableAutoUnmount, mount } from '@vue/test-utils'
import { piSectionStorageKey, readPiSectionOpen, writePiSectionOpen } from '@/components/planetary/piSectionCollapse'
import PiSection from '@/components/planetary/PiSection.vue'

const TAB = 'supply'
const SECTION = 'transfer'

function storageHolding(value: string | null): Pick<Storage, 'getItem'> {
  return { getItem: () => value }
}

function mountSection(tab: string, sectionKey: string) {
  return mount(PiSection, {
    props: { tab, sectionKey },
    slots: { title: 'Refill', default: '<p data-testid="body">Content</p>' },
  })
}

function mountAutoCollapsing(autoCollapse: boolean | undefined) {
  return mount(PiSection, {
    props: { tab: TAB, sectionKey: SECTION, autoCollapse },
    slots: { title: 'Refill', default: '<p data-testid="body">Content</p>' },
  })
}

function toggleOf(wrapper: ReturnType<typeof mountSection>, tab: string, sectionKey: string) {
  return wrapper.get(`[data-testid="project-section-toggle-${tab}-${sectionKey}"]`)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
})

describe('PI section collapse memory', () => {
  it('keys the state by tab and section', () => {
    expect(piSectionStorageKey(TAB, SECTION)).toBe('pi-section-supply-transfer')
    expect(piSectionStorageKey('layouts', SECTION)).not.toBe(piSectionStorageKey(TAB, SECTION))
  })

  it('opens by default and closes only on the closed value', () => {
    expect({
      missing: readPiSectionOpen(storageHolding(null), TAB, SECTION),
      garbage: readPiSectionOpen(storageHolding('maybe'), TAB, SECTION),
      open: readPiSectionOpen(storageHolding('open'), TAB, SECTION),
      closed: readPiSectionOpen(storageHolding('closed'), TAB, SECTION),
    }).toEqual({ missing: true, garbage: true, open: true, closed: false })
  })

  it('reads a storage that throws as open and writes without failing on one', () => {
    const blockedRead = { getItem: () => { throw new DOMException('blocked', 'SecurityError') } }
    const blockedWrite = { setItem: () => { throw new DOMException('quota', 'QuotaExceededError') } }

    expect(readPiSectionOpen(blockedRead, TAB, SECTION)).toBe(true)
    expect(() => writePiSectionOpen(blockedWrite, TAB, SECTION, false)).not.toThrow()
  })
})

describe('PiSection', () => {
  it('is open by default and closes then reopens from the toggle button', async () => {
    const wrapper = mountSection(TAB, SECTION)

    const initial = [toggleOf(wrapper, TAB, SECTION).attributes('aria-expanded'), wrapper.find('[data-testid="body"]').exists()]
    await toggleOf(wrapper, TAB, SECTION).trigger('click')
    const closed = [toggleOf(wrapper, TAB, SECTION).attributes('aria-expanded'), wrapper.find('[data-testid="body"]').exists()]
    await toggleOf(wrapper, TAB, SECTION).trigger('click')

    expect({ initial, closed, reopened: wrapper.find('[data-testid="body"]').exists() })
      .toEqual({ initial: ['true', true], closed: ['false', false], reopened: true })
  })

  it('persists the closed state and reads it back when mounted again', async () => {
    const first = mountSection(TAB, SECTION)
    await toggleOf(first, TAB, SECTION).trigger('click')
    first.unmount()

    const second = mountSection(TAB, SECTION)

    expect(localStorage.getItem(piSectionStorageKey(TAB, SECTION))).toBe('closed')
    expect(toggleOf(second, TAB, SECTION).attributes('aria-expanded')).toBe('false')
    expect(second.find('[data-testid="body"]').exists()).toBe(false)
  })

  it('keeps two sections of the same tab independent', async () => {
    const transfer = mountSection(TAB, 'transfer')
    const pickup = mountSection(TAB, 'pickup')

    await toggleOf(transfer, TAB, 'transfer').trigger('click')

    expect(transfer.find('[data-testid="body"]').exists()).toBe(false)
    expect(pickup.find('[data-testid="body"]').exists()).toBe(true)
    expect(localStorage.getItem(piSectionStorageKey(TAB, 'pickup'))).toBeNull()
  })

  it('stays open without the auto-collapse prop', () => {
    const wrapper = mountAutoCollapsing(undefined)

    expect(toggleOf(wrapper, TAB, SECTION).attributes('aria-expanded')).toBe('true')
  })

  it('opens closed when auto-collapse is on at mount, without writing the choice to the storage', () => {
    const wrapper = mountAutoCollapsing(true)

    expect(toggleOf(wrapper, TAB, SECTION).attributes('aria-expanded')).toBe('false')
    expect(wrapper.find('[data-testid="body"]').exists()).toBe(false)
    expect(localStorage.getItem(piSectionStorageKey(TAB, SECTION))).toBeNull()
  })

  it('closes when auto-collapse turns on and reopens when it turns off, never writing the storage', async () => {
    const wrapper = mountAutoCollapsing(false)

    await wrapper.setProps({ autoCollapse: true })
    const folded = wrapper.find('[data-testid="body"]').exists()
    await wrapper.setProps({ autoCollapse: false })

    expect(folded).toBe(false)
    expect(wrapper.find('[data-testid="body"]').exists()).toBe(true)
    expect(localStorage.getItem(piSectionStorageKey(TAB, SECTION))).toBeNull()
  })

  it('reopens on the stored closed preference when auto-collapse turns off', async () => {
    localStorage.setItem(piSectionStorageKey(TAB, SECTION), 'closed')
    const wrapper = mountAutoCollapsing(true)

    await wrapper.setProps({ autoCollapse: false })

    expect(wrapper.find('[data-testid="body"]').exists()).toBe(false)
  })

  it('lets the player open a section that auto-collapse folded', async () => {
    const wrapper = mountAutoCollapsing(true)

    await toggleOf(wrapper, TAB, SECTION).trigger('click')

    expect(wrapper.find('[data-testid="body"]').exists()).toBe(true)
  })
})
