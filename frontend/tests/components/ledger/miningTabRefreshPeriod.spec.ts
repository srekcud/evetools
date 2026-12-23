import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import MiningTab from '@/components/ledger/MiningTab.vue'
import { useLedgerStore } from '@/stores/ledger'
import { i18nPlugin } from './miningLedgerHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SHOWN_PERIOD_DAYS = 7
const STORE_PERIOD_DAYS = 30
const SYNC_PATH = '/ledger/mining/sync'
const SYNC_FAILURE_MESSAGE = 'ESI refused the mining sync'

function requestsAfterRefresh(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(call => String(call[0])).filter(endpoint => endpoint !== SYNC_PATH && endpoint.includes('days=')).sort()
}

async function mountTabAndClickRefresh(selectedDays: number) {
  const wrapper = mount(MiningTab, { props: { selectedDays }, global: { plugins: [i18nPlugin()] } })
  await flushPromises()
  vi.mocked(apiRequest).mockClear()
  const refresh = wrapper.findAll('button').find(button => button.text() === 'Refresh')
  expect(refresh, 'refresh button').toBeDefined()
  await refresh?.trigger('click')
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('MiningTab refresh', () => {
  it('reloads the dashboard, the stats, the grid and the entries for the period it shows, not the one kept in the store', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === SYNC_PATH) return { synced: 0 } as never
      if (endpoint.startsWith('/ledger/mining/entries')) return [] as never
      return null as never
    })
    setActivePinia(createPinia())
    useLedgerStore().setSelectedDays(STORE_PERIOD_DAYS)

    await mountTabAndClickRefresh(SHOWN_PERIOD_DAYS)

    expect(requestsAfterRefresh()).toEqual([
      `/ledger/dashboard?days=${SHOWN_PERIOD_DAYS}`,
      `/ledger/mining/entries?days=${SHOWN_PERIOD_DAYS}`,
      `/ledger/mining/stats/grid?days=${SHOWN_PERIOD_DAYS}`,
      `/ledger/mining/stats?days=${SHOWN_PERIOD_DAYS}`,
    ])
  })

  it('keeps the shown period when it is the same as the one in the store', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === SYNC_PATH) return { synced: 0 } as never
      if (endpoint.startsWith('/ledger/mining/entries')) return [] as never
      return null as never
    })

    await mountTabAndClickRefresh(STORE_PERIOD_DAYS)

    expect(requestsAfterRefresh()).toEqual([
      `/ledger/dashboard?days=${STORE_PERIOD_DAYS}`,
      `/ledger/mining/entries?days=${STORE_PERIOD_DAYS}`,
      `/ledger/mining/stats/grid?days=${STORE_PERIOD_DAYS}`,
      `/ledger/mining/stats?days=${STORE_PERIOD_DAYS}`,
    ])
  })

  it('does not log a failed sync to the console and leaves its message in the ledger store', async () => {
    const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {})
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === SYNC_PATH) throw new Error(SYNC_FAILURE_MESSAGE)
      if (endpoint.startsWith('/ledger/mining/entries')) return [] as never
      return null as never
    })

    await mountTabAndClickRefresh(SHOWN_PERIOD_DAYS)

    const loggedSyncFailures = consoleError.mock.calls.filter(args => args.some(argument => String(argument).includes(SYNC_FAILURE_MESSAGE)))

    expect([loggedSyncFailures.length, useLedgerStore().error]).toEqual([0, SYNC_FAILURE_MESSAGE])
    consoleError.mockRestore()
  })
})
