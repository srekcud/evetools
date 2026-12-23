import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import { apiRequest } from '@/services/api'
import { useLedgerStore, type MiningGrid, type MiningGridColumn } from '@/stores/ledger'
import MiningMyMining from '@/views/Mining/MiningMyMining.vue'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: {}, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SYNC_PATH = '/ledger/mining/sync'
const ENTRIES_PATH_PREFIX = '/ledger/mining/entries'
const SYNC_FAILURE_MESSAGE = 'ESI refused the mining sync'
const CLOSE_LABEL = 'Close'

const EMPTY_GRID_COLUMN: MiningGridColumn = { value: 0, previous: 0, change: 0, quantity: 0, daily: {}, contributors: [] }
const LOADED_GRID: MiningGrid = {
  period: { from: '2026-12-16', to: '2026-12-23', days: 7 },
  columns: { sold: EMPTY_GRID_COLUMN, corp_project: EMPTY_GRID_COLUMN, unknown: EMPTY_GRID_COLUMN },
  net: { value: 0, previous: 0, change: 0, daily: {}, contributors: [] },
  missingPriceTypeIds: [],
  corpProjectCountedInPve: false,
}

async function mountMyMining(): Promise<VueWrapper> {
  useLedgerStore().miningGrid = LOADED_GRID
  const wrapper = mount(MiningMyMining, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, teleport: true, RouterLink: RouterLinkStub },
    },
  })
  await flushPromises()
  return wrapper
}

async function clickRefresh(wrapper: VueWrapper): Promise<void> {
  const refresh = wrapper.findAll('button').find(button => button.text() === 'Refresh')
  expect(refresh, 'refresh button').toBeDefined()
  await refresh?.trigger('click')
  await flushPromises()
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

enableAutoUnmount(afterEach)

describe('MiningMyMining ledger errors', () => {
  it('shows the message of a failed sync in a banner that can be dismissed', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === SYNC_PATH) throw new Error(SYNC_FAILURE_MESSAGE)
      if (endpoint.startsWith(ENTRIES_PATH_PREFIX)) return [] as never
      return new Promise(() => {})
    })
    const wrapper = await mountMyMining()
    const textBeforeSync = wrapper.text()

    await clickRefresh(wrapper)
    const textAfterSync = wrapper.text()
    await wrapper.get(`button[aria-label="${CLOSE_LABEL}"]`).trigger('click')

    expect({
      shownBeforeSync: textBeforeSync.includes(SYNC_FAILURE_MESSAGE),
      shownAfterSync: textAfterSync.includes(SYNC_FAILURE_MESSAGE),
      shownAfterDismiss: wrapper.text().includes(SYNC_FAILURE_MESSAGE),
    }).toEqual({ shownBeforeSync: false, shownAfterSync: true, shownAfterDismiss: false })
  })

  it('shows no banner after a sync that succeeds', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === SYNC_PATH) return { synced: 0 } as never
      if (endpoint.startsWith(ENTRIES_PATH_PREFIX)) return [] as never
      return new Promise(() => {})
    })
    const wrapper = await mountMyMining()

    await clickRefresh(wrapper)

    expect(wrapper.find(`button[aria-label="${CLOSE_LABEL}"]`).exists()).toBe(false)
  })
})
