import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import MiningTab from '@/components/ledger/MiningTab.vue'
import { useLedgerStore, type MiningEntry, type MiningGrid, type MiningStats } from '@/stores/ledger'
import { forgetKeptMemory, recallAnswer } from '@/services/keptAnswers'
import { forgetPendingReads } from '@/services/pendingReads'
import { gatedBackend, type GatedRoutes } from '../../gatedBackend'
import { JITA_SYSTEM_ID, PERIMETER_SYSTEM_ID, SCORDITE_TYPE_ID, TRITANIUM_TYPE_ID, VELDSPAR_TYPE_ID, miningEntry } from './miningLedgerHarness'

const ENTRIES_30_DAYS = '/api/ledger/mining/entries?days=30'
const STATS_30_DAYS = '/api/ledger/mining/stats?days=30'
const GRID_30_DAYS = '/api/ledger/mining/stats/grid?days=30'
const ENTRIES_7_DAYS = '/api/ledger/mining/entries?days=7'
const STATS_7_DAYS = '/api/ledger/mining/stats?days=7'
const GRID_7_DAYS = '/api/ledger/mining/stats/grid?days=7'
const MARKER = '[data-testid="mining-refreshing"]'

function stats(days: number, totalValue: number | null, totalQuantity: number): MiningStats {
  return {
    period: { from: '2026-10-18', to: '2026-11-17', days },
    totals: { totalValue, totalQuantity },
    byUsage: {},
    iskPerDay: null,
    missingPriceTypeIds: [],
  }
}

function grid(days: number, soldValue: number): MiningGrid {
  const column = (value: number) => ({ value, previous: null, change: null, quantity: 1_000, daily: null, contributors: null })
  return {
    period: { from: '2026-10-18', to: '2026-11-17', days },
    columns: { sold: column(soldValue), corp_project: column(0), unknown: column(0) },
    net: { value: soldValue, previous: null, change: null, daily: {}, contributors: [] },
    missingPriceTypeIds: [],
    corpProjectCountedInPve: false,
  }
}

const VELDSPAR_ROW = miningEntry({ id: 'veldspar', typeId: VELDSPAR_TYPE_ID, typeName: 'Veldspar', solarSystemId: JITA_SYSTEM_ID, solarSystemName: 'Jita', date: '2026-11-10T00:00:00+00:00', quantity: 12_000, unitPrice: 200, totalValue: 2_400_000, usage: 'sold' })
const SCORDITE_ROW = miningEntry({ id: 'scordite', typeId: SCORDITE_TYPE_ID, typeName: 'Scordite', solarSystemId: PERIMETER_SYSTEM_ID, solarSystemName: 'Perimeter', date: '2026-11-11T00:00:00+00:00', quantity: 4_500, unitPrice: 310, totalValue: 1_395_000, usage: 'unknown' })
const TRITANIUM_ROW = miningEntry({ id: 'tritanium', typeId: TRITANIUM_TYPE_ID, typeName: 'Tritanium', solarSystemId: JITA_SYSTEM_ID, solarSystemName: 'Jita', date: '2026-11-12T00:00:00+00:00', quantity: 900, unitPrice: 5, totalValue: 4_500, usage: 'sold' })
const PYROXERES_ROW = miningEntry({ id: 'pyroxeres', typeId: 1224, typeName: 'Pyroxeres', solarSystemId: JITA_SYSTEM_ID, solarSystemName: 'Jita', date: '2026-11-13T00:00:00+00:00', quantity: 2_200, unitPrice: 90, totalValue: 198_000, usage: 'sold' })
const KEPT_ROWS: MiningEntry[] = [VELDSPAR_ROW, SCORDITE_ROW, TRITANIUM_ROW]
const FRESH_ROWS: MiningEntry[] = [...KEPT_ROWS, PYROXERES_ROW]
const SEVEN_DAY_ROWS: MiningEntry[] = [miningEntry({ id: 'week', typeId: VELDSPAR_TYPE_ID, typeName: 'Veldspar', date: '2026-11-15T00:00:00+00:00', quantity: 300, unitPrice: 200, totalValue: 60_000, usage: 'sold' })]

const KEPT_READS: GatedRoutes = url => {
  if (url === ENTRIES_30_DAYS) return { body: KEPT_ROWS }
  if (url === STATS_30_DAYS) return { body: stats(30, 1_200_000_000, 16_700) }
  if (url === GRID_30_DAYS) return { body: grid(30, 500_000_000) }
  return undefined
}
const FRESH_READS: GatedRoutes = url => {
  if (url === ENTRIES_30_DAYS) return { body: FRESH_ROWS }
  if (url === STATS_30_DAYS) return { body: stats(30, 1_300_000_000, 18_900) }
  if (url === GRID_30_DAYS) return { body: grid(30, 700_000_000) }
  return undefined
}
const FRESH_STATS_ONLY: GatedRoutes = url => (url === STATS_30_DAYS ? { body: stats(30, 1_300_000_000, 18_900) } : undefined)
const ENTRIES_FAILING: GatedRoutes = url => (url === ENTRIES_30_DAYS ? { status: 500 } : undefined)
const KEPT_WITHOUT_STATS: GatedRoutes = url => (url === STATS_30_DAYS ? undefined : KEPT_READS(url))
const STATS_FAILING: GatedRoutes = url => (url === STATS_30_DAYS ? { status: 500 } : undefined)
const GRID_FAILING: GatedRoutes = url => (url === GRID_30_DAYS ? { status: 500 } : undefined)
const UNKNOWN_VALUE_READS: GatedRoutes = url => {
  if (url === ENTRIES_30_DAYS) return { body: KEPT_ROWS }
  if (url === STATS_30_DAYS) return { body: stats(30, null, 16_700) }
  if (url === GRID_30_DAYS) return { body: grid(30, 500_000_000) }
  return undefined
}
const SEVEN_DAY_READS: GatedRoutes = url => {
  if (url === ENTRIES_7_DAYS) return { body: SEVEN_DAY_ROWS }
  if (url === STATS_7_DAYS) return { body: stats(7, 12_000_000, 300) }
  if (url === GRID_7_DAYS) return { body: grid(7, 150_000_000) }
  return undefined
}

let backend: ReturnType<typeof gatedBackend>
let current: VueWrapper | null = null

async function openTab(days: number): Promise<VueWrapper> {
  current?.unmount()
  forgetKeptMemory()
  forgetPendingReads()
  backend.hold()
  const pinia = createPinia()
  setActivePinia(pinia)
  current = mount(MiningTab, {
    props: { selectedDays: days },
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { RouterLink: RouterLinkStub, LoadingSpinner: { template: '<span data-testid="mining-spinner" />' } },
    },
  })
  await flushPromises()
  return current
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function statsCard(wrapper: VueWrapper, label: string): HTMLElement {
  const found = wrapper.findAll('div.rounded-xl').find(div => div.find('span').exists() && div.get('span').text() === label)
  if (!found) throw new Error(`No card labelled ${label}`)
  return found.element.children[1] as HTMLElement
}

function shown(wrapper: VueWrapper) {
  const sold = wrapper.find('[data-cell="sold"]')
  return {
    rows: wrapper.findAll('tr.entry-row').length,
    volume: statsCard(wrapper, en.ledger.mining.minedVolume).textContent?.trim(),
    iskPerActiveDay: statsCard(wrapper, en.ledger.mining.iskPerActiveDay).textContent?.trim(),
    sold: sold.exists() ? sold.text() : null,
    marker: wrapper.find(MARKER).exists(),
    spinner: wrapper.find('[data-testid="mining-spinner"]').exists(),
  }
}

const KEPT = { rows: 3, volume: '16,700', iskPerActiveDay: '400.00 M', sold: '500.00 M', marker: true, spinner: false }
const WAITING_FIRST_ANSWER = { rows: 0, volume: '', iskPerActiveDay: '', sold: null, marker: false, spinner: true }

async function visitThenReturn(days: number, routes: GatedRoutes = KEPT_READS): Promise<VueWrapper> {
  await openTab(30)
  await serve(routes)
  return openTab(days)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
  current = null
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('MiningTab kept registry', () => {
  it('shows the kept entries, stats and revenue grid of 30 days with the marker before any answer, then the fresh ones without the marker', async () => {
    const wrapper = await visitThenReturn(30)
    expect(shown(wrapper)).toEqual(KEPT)
    expect(wrapper.get(MARKER).text()).toBe('Updating…')
    expect(wrapper.get(MARKER).attributes('role')).toBe('status')

    await serve(FRESH_READS)

    expect(shown(wrapper)).toEqual({ rows: 4, volume: '18,900', iskPerActiveDay: '325.00 M', sold: '700.00 M', marker: false, spinner: false })
  })

  it('keeps the marker while only the stats have been read again', async () => {
    const wrapper = await visitThenReturn(30)

    await serve(FRESH_STATS_ONLY)

    expect(shown(wrapper)).toEqual({ ...KEPT, volume: '18,900', iskPerActiveDay: '433.33 M' })
  })

  it('shows the error of the entries read without the kept entries when it fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReturn(30)
    expect(shown(wrapper).rows).toBe(3)

    await serve(ENTRIES_FAILING)

    expect(useLedgerStore().error).toBe('API error: 500')
    expect(shown(wrapper).rows).toBe(0)
    expect(recallAnswer(ENTRIES_30_DAYS.replace('/api', ''))).toBeUndefined()
  })

  it('never shows the kept 30 days when the tab is opened for 7 days', async () => {
    const returning = await visitThenReturn(30)
    expect(shown(returning)).toEqual(KEPT)

    const wrapper = await openTab(7)

    expect(shown(wrapper)).toEqual(WAITING_FIRST_ANSWER)
    await serve(SEVEN_DAY_READS)
    expect(shown(wrapper)).toEqual({ rows: 1, volume: '300', iskPerActiveDay: '12.00 M', sold: '150.00 M', marker: false, spinner: false })
  })

  it('shows the spinner without the marker on a first visit', async () => {
    const wrapper = await openTab(30)

    expect(shown(wrapper)).toEqual(WAITING_FIRST_ANSWER)
  })

  it('shows nothing of the previous session when the token changed', async () => {
    await visitThenReturn(30)
    localStorage.setItem('jwt_token', 'token-b')

    const wrapper = await openTab(30)

    expect(shown(wrapper)).toEqual(WAITING_FIRST_ANSWER)
  })

  it('keeps an unknown total value unknown in the kept stats instead of showing 0', async () => {
    const wrapper = await visitThenReturn(30, UNKNOWN_VALUE_READS)

    expect(shown(wrapper)).toEqual({ ...KEPT, iskPerActiveDay: '?Unknown value' })
  })

  it('keeps the statistics cards loading while only the entries and the grid are kept', async () => {
    const wrapper = await visitThenReturn(30, KEPT_WITHOUT_STATS)

    const cards = shown(wrapper)

    expect(cards.rows).toBe(3)
    expect(cards.sold).toBe('500.00 M')
    expect(cards.marker).toBe(true)
    expect(cards.volume).toBe('')
    expect(wrapper.find('.animate-pulse').exists()).toBe(true)
  })

  it('shows the error of the statistics read without the kept statistics when it fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReturn(30)

    await serve(STATS_FAILING)

    expect(useLedgerStore().error).toBe('API error: 500')
    expect(useLedgerStore().miningStats).toBeNull()
    expect(recallAnswer(STATS_30_DAYS.replace('/api', ''))).toBeUndefined()
    expect(wrapper.find(MARKER).exists()).toBe(true)
  })

  it('shows the error of the revenue grid read without the kept grid when it fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReturn(30)

    await serve(GRID_FAILING)

    expect(useLedgerStore().error).toBe('API error: 500')
    expect(useLedgerStore().miningGrid).toBeNull()
    expect(recallAnswer(GRID_30_DAYS.replace('/api', ''))).toBeUndefined()
    expect(wrapper.find('[data-cell="sold"]').exists()).toBe(false)
  })

  it('takes the kept answers out of the store when the tab closes before the fresh ones arrive, and keeps them for the next visit', async () => {
    const wrapper = await visitThenReturn(30)
    const store = useLedgerStore()
    expect(store.miningGrid).not.toBeNull()

    wrapper.unmount()

    expect(store.miningEntries).toEqual([])
    expect(store.miningStats).toBeNull()
    expect(store.miningGrid).toBeNull()
    expect(store.isShowingKeptMining).toBe(false)
    expect(recallAnswer(GRID_30_DAYS.replace('/api', ''))).toEqual(grid(30, 500_000_000))
  })
})
