import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { useLedgerStore, type MiningEntry, type MiningStats } from '@/stores/ledger'
import { forgetKeptMemory, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'
import { JITA_SYSTEM_ID, PERIMETER_SYSTEM_ID, SCORDITE_TYPE_ID, TRITANIUM_TYPE_ID, VELDSPAR_TYPE_ID, miningEntry } from '../components/ledger/miningLedgerHarness'

const ENTRIES_KEY = '/ledger/mining/entries?days=30'
const STATS_KEY = '/ledger/mining/stats?days=30'
const FILTERED_ENTRIES_KEY = '/ledger/mining/entries?days=30&typeId=1228&usage=sold'
const STORAGE_ENTRIES_KEY = `evetools.kept:${ENTRIES_KEY}`

function keptRows(): MiningEntry[] {
  return [
    miningEntry({ id: 'veldspar', typeId: VELDSPAR_TYPE_ID, typeName: 'Veldspar', solarSystemId: JITA_SYSTEM_ID, solarSystemName: 'Jita', quantity: 12_000, unitPrice: 200, totalValue: 2_400_000, usage: 'sold' }),
    miningEntry({ id: 'scordite', typeId: SCORDITE_TYPE_ID, typeName: 'Scordite', solarSystemId: PERIMETER_SYSTEM_ID, solarSystemName: 'Perimeter', quantity: 4_500, unitPrice: 310, totalValue: 1_395_000, usage: 'unknown' }),
    miningEntry({ id: 'tritanium', typeId: TRITANIUM_TYPE_ID, typeName: 'Tritanium', solarSystemId: JITA_SYSTEM_ID, solarSystemName: 'Jita', quantity: 900, unitPrice: 5, totalValue: 4_500, usage: 'sold' }),
  ]
}

function stats(totalValue: number | null, totalQuantity: number): MiningStats {
  return {
    period: { from: '2026-10-18', to: '2026-11-17', days: 30 },
    totals: { totalValue, totalQuantity },
    byUsage: {},
    iskPerDay: null,
    missingPriceTypeIds: [],
  }
}

let backend: ReturnType<typeof gatedBackend>

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
  setActivePinia(createPinia())
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('ledger store kept mining answers', () => {
  it('keeps a filtered entries read under its own key and never replaces the unfiltered kept answer', async () => {
    rememberAnswer(ENTRIES_KEY, keptRows())
    const filteredRow = miningEntry({ id: 'scordite-sold', typeId: SCORDITE_TYPE_ID, typeName: 'Scordite', quantity: 700, usage: 'sold' })
    backend.serve(url => (url === `/api${FILTERED_ENTRIES_KEY}` ? { body: [filteredRow] } : undefined))

    await useLedgerStore().fetchMiningEntries(30, SCORDITE_TYPE_ID, 'sold')

    expect(recallAnswer(ENTRIES_KEY)).toEqual(keptRows())
    expect(recallAnswer(FILTERED_ENTRIES_KEY)).toEqual([filteredRow])
  })

  it('shows the kept answer only for the reads the store has nothing for, and flags the display as kept', async () => {
    const store = useLedgerStore()
    backend.hold()
    rememberAnswer(ENTRIES_KEY, keptRows())
    rememberAnswer(STATS_KEY, stats(1_200_000_000, 16_700))
    const fetching = store.fetchMiningStats(30)
    await serve(url => (url === `/api${STATS_KEY}` ? { body: stats(1_300_000_000, 18_900) } : undefined))
    await fetching
    rememberAnswer(STATS_KEY, stats(1_200_000_000, 16_700))

    store.showKeptMining(30)

    expect(store.miningEntries.map(entry => entry.id)).toEqual(['veldspar', 'scordite', 'tritanium'])
    expect(store.miningStats).toEqual(stats(1_300_000_000, 18_900))
    expect(store.miningGrid).toBeNull()
    expect(store.isShowingKeptMining).toBe(true)
  })

  it('leaves a displayed row change out of the kept answer in memory and in sessionStorage', async () => {
    const store = useLedgerStore()
    rememberAnswer(ENTRIES_KEY, keptRows())
    const keptInStorage = sessionStorage.getItem(STORAGE_ENTRIES_KEY)
    store.showKeptMining(30)
    backend.serve(url => (url === '/api/ledger/mining/entries/scordite' ? { body: { ...keptRows()[1], usage: 'sold' } } : undefined))

    await store.updateMiningEntryUsage('scordite', 'sold')

    expect(store.miningEntries.find(entry => entry.id === 'scordite')?.usage).toBe('sold')
    expect(recallAnswer(ENTRIES_KEY)).toEqual(keptRows())
    forgetKeptMemory()
    expect(recallAnswer(ENTRIES_KEY)).toEqual(keptRows())
    expect(sessionStorage.getItem(STORAGE_ENTRIES_KEY)).toBe(keptInStorage)
  })

  it('leaves the entries and the grid already loaded in the store untouched and shows nothing as kept', () => {
    const store = useLedgerStore()
    const loadedRows = keptRows().slice(0, 1)
    store.miningEntries = loadedRows
    store.miningStats = stats(2_000_000_000, 25_000)
    rememberAnswer(ENTRIES_KEY, keptRows())
    rememberAnswer(STATS_KEY, stats(1_200_000_000, 16_700))

    store.showKeptMining(30)

    expect(store.miningEntries).toEqual(loadedRows)
    expect(store.miningStats).toEqual(stats(2_000_000_000, 25_000))
    expect(store.isShowingKeptMining).toBe(false)
  })
})
