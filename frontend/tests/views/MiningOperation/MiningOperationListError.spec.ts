import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import MiningOperationList from '@/views/MiningOperation/MiningOperationList.vue'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import type { User } from '@/types'
import { startedSpodumainOperation } from './miningOperationLedgerFixtures'
import { ARCHIVE_PATH } from './miningOperationPaymentFixtures'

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

const MINE_PATH = '/mining-operations'
const OPERATION_LABEL = 'Spodumain du dimanche soir'
const ARCHIVE_FAILURE_MESSAGE = 'The archive could not be loaded'
const MINE_FAILURE_MESSAGE = 'The operations could not be loaded'
const CLOSE_LABEL = 'Close'

const ARIA_OF_C1 = {
  id: '00000000-0000-4000-8000-000000000264',
  authStatus: 'valid',
  mainCharacter: null,
  characters: [],
  corporationId: 98_262_101,
  corporationName: 'Corporation 98262101',
} as User

async function mountList(): Promise<VueWrapper> {
  useAuthStore().user = ARIA_OF_C1
  const wrapper = mount(MiningOperationList, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, teleport: true, 'router-link': { template: '<a><slot /></a>' } },
    },
  })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

enableAutoUnmount(afterEach)

describe('MiningOperationList errors', () => {
  it('shows the error above a list that is not empty instead of hiding it', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === MINE_PATH) return [startedSpodumainOperation({ label: OPERATION_LABEL })] as never
      if (endpoint === ARCHIVE_PATH) throw new Error(ARCHIVE_FAILURE_MESSAGE)
      return [] as never
    })

    const wrapper = await mountList()

    expect([wrapper.text().includes(ARCHIVE_FAILURE_MESSAGE), wrapper.text().includes(OPERATION_LABEL)]).toEqual([true, true])
  })

  it('still shows the error when the list is empty, in a banner that can be dismissed', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === MINE_PATH) throw new Error(MINE_FAILURE_MESSAGE)
      return [] as never
    })
    const wrapper = await mountList()
    const shownWhileFailing = wrapper.text().includes(MINE_FAILURE_MESSAGE)

    await wrapper.get(`button[aria-label="${CLOSE_LABEL}"]`).trigger('click')

    expect([shownWhileFailing, wrapper.text().includes(MINE_FAILURE_MESSAGE)]).toEqual([true, false])
  })

  it('shows no banner when every list loads', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === MINE_PATH) return [startedSpodumainOperation({ label: OPERATION_LABEL })] as never
      return [] as never
    })

    const wrapper = await mountList()

    expect(wrapper.find(`button[aria-label="${CLOSE_LABEL}"]`).exists()).toBe(false)
  })
})
