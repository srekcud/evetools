import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import type { LedgerDashboard } from '@/stores/ledger'
import type { User } from '@/types'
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

const NOW = '2026-10-30T22:00:00Z'
const DAYS_SINCE_THE_OLDEST_ENTRY_PLUS_ONE = 274
const OLDEST_ENTRY_DATE = '2026-01-31'

const ARIA_OF_C1 = {
  id: '00000000-0000-4000-8000-000000000531',
  authStatus: 'valid',
  mainCharacter: null,
  characters: [],
  corporationId: 98_262_101,
  corporationName: 'Corporation 98262101',
} as User

function dashboard(oldestEntryDate: string | null): LedgerDashboard {
  return { oldestEntryDate } as LedgerDashboard
}

function respondWithDashboard(oldestEntryDate: string | null) {
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint.startsWith('/ledger/dashboard')) return Promise.resolve(dashboard(oldestEntryDate)) as never
    return new Promise(() => {})
  })
}

async function mountMyMining(): Promise<VueWrapper> {
  useAuthStore().user = ARIA_OF_C1
  const wrapper = mount(MiningMyMining, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, teleport: true, RouterLink: RouterLinkStub },
    },
  })
  await flushPromises()
  return wrapper
}

function periodButtons(wrapper: VueWrapper) {
  return wrapper.get('[role="group"][aria-label="Period"]').findAll('button')
}

function miningEntriesRequests(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(call => String(call[0])).filter(endpoint => endpoint.startsWith('/ledger/mining/entries'))
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  route.query = {}
  vi.mocked(apiRequest).mockReset()
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date(NOW))
})

afterEach(() => {
  vi.useRealTimers()
})

describe('MiningMyMining period selector', () => {
  it('offers the All period right after YTD when the oldest entry date is known, and announces the active period as pressed', async () => {
    respondWithDashboard(OLDEST_ENTRY_DATE)

    const wrapper = await mountMyMining()

    expect(periodButtons(wrapper).map(button => [button.text(), button.attributes('aria-pressed')])).toEqual([
      ['7 days', 'false'],
      ['14 days', 'false'],
      ['30 days', 'true'],
      ['60 days', 'false'],
      ['90 days', 'false'],
      ['YTD', 'false'],
      ['All', 'false'],
    ])
  })

  it('loads the mining lines on the days since the oldest entry plus one and remembers them when All is chosen', async () => {
    respondWithDashboard(OLDEST_ENTRY_DATE)
    const wrapper = await mountMyMining()

    await periodButtons(wrapper).find(button => button.text() === 'All')?.trigger('click')
    await flushPromises()

    expect(miningEntriesRequests()).toEqual(['/ledger/mining/entries?days=30', `/ledger/mining/entries?days=${DAYS_SINCE_THE_OLDEST_ENTRY_PLUS_ONE}`])
    expect(localStorage.getItem('ledgerSelectedDays')).toBe(String(DAYS_SINCE_THE_OLDEST_ENTRY_PLUS_ONE))
    expect(periodButtons(wrapper).find(button => button.text() === 'All')?.attributes('aria-pressed')).toBe('true')
  })

  it('offers no All period without any entry', async () => {
    respondWithDashboard(null)

    const wrapper = await mountMyMining()

    expect(periodButtons(wrapper).map(button => button.text())).toEqual(['7 days', '14 days', '30 days', '60 days', '90 days', 'YTD'])
  })
})
