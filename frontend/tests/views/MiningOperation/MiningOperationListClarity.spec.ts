import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MiningOperationList from '@/views/MiningOperation/MiningOperationList.vue'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import type { MiningOperation } from '@/stores/miningOperation'
import type { User } from '@/types'
import type { TestLocale } from '../../localeTexts'
import { OPERATION_P2, startedSpodumainOperation } from './miningOperationLedgerFixtures'
import { ARCHIVE_PATH, P2_LABEL, completedP2Operation, g1Operation, settledG1Operation } from './miningOperationPaymentFixtures'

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

const ARIA_OF_C1 = {
  id: '00000000-0000-4000-8000-000000000364',
  authStatus: 'valid',
  mainCharacter: null,
  characters: [],
  corporationId: 98_262_101,
  corporationName: 'Corporation 98262101',
} as User

const MINE_PATH = '/mining-operations'
const LINKED_CHUNK = { id: '0195f3a0-2740-7000-8000-000000000103', moonId: 40_302_003, moonName: 'Ihakana II - Moon 1', structureId: 1_035_000_000_102, structureName: 'Ihakana - Deep Core Tatara', chunkArrivalTime: '2026-11-05T17:00:00+00:00' }
const MOON_ANCHOR_TARGET = { name: 'mining-moons', hash: `#extraction-${LINKED_CHUNK.id}` }
const COMPANION_LABEL: Record<TestLocale, string> = { en: 'Companion only', fr: 'Compagnon seul' }

function answerLists(mine: MiningOperation[], archive: MiningOperation[]): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === MINE_PATH) return mine as never
    if (endpoint === ARCHIVE_PATH) return archive as never
    return [] as never
  })
}

async function mountList(locale: TestLocale = 'en'): Promise<VueWrapper> {
  useAuthStore().user = ARIA_OF_C1
  const wrapper = mount(MiningOperationList, {
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, teleport: true, RouterLink: RouterLinkStub },
    },
  })
  await flushPromises()
  return wrapper
}

function linkedChunkTargets(wrapper: VueWrapper): unknown[] {
  return wrapper.findAll('[data-linked-chunk]').map(link => link.findComponent(RouterLinkStub).props('to'))
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue([] as never)
  route.query = {}
})

enableAutoUnmount(afterEach)

describe('MiningOperationList linked moon anchor', () => {
  it('points the operation card to the moon calendar row of its chunk, and only for an operation with a chunk', async () => {
    answerLists([g1Operation({ chunkId: LINKED_CHUNK.id, chunk: LINKED_CHUNK }), startedSpodumainOperation({ id: OPERATION_P2, label: P2_LABEL })], [])

    const wrapper = await mountList()

    expect(linkedChunkTargets(wrapper)).toEqual([MOON_ANCHOR_TARGET])
  })

  it('points the archive row to the moon calendar row of its chunk', async () => {
    route.query = { tab: 'archive' }
    answerLists([], [settledG1Operation({ chunkId: LINKED_CHUNK.id, chunk: LINKED_CHUNK }), completedP2Operation()])

    const wrapper = await mountList()

    expect(linkedChunkTargets(wrapper)).toEqual([MOON_ANCHOR_TARGET])
  })
})

describe('MiningOperationList companion button', () => {
  it.each(['en', 'fr'] as const)('names the detached companion mode in %s and keeps its explanation in the title', async locale => {
    const wrapper = await mountList(locale)

    const button = wrapper.get('[data-testid="operation-list-companion"]')

    expect({ text: button.text(), hasTitle: (button.attributes('title') ?? '') !== '' }).toEqual({ text: COMPANION_LABEL[locale], hasTitle: true })
  })
})
