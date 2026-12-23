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
import { expectOnlyLocaleTexts, TEST_LOCALES, type TestLocale } from '../../localeTexts'
import { OPERATION_O, OPERATION_P2, spodumainOperation, startedSpodumainOperation } from './miningOperationLedgerFixtures'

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
  id: '00000000-0000-4000-8000-000000000264',
  authStatus: 'valid',
  mainCharacter: null,
  characters: [],
  corporationId: 98_262_101,
  corporationName: 'Corporation 98262101',
} as User

const MINE_PATH = '/mining-operations'
const AVAILABLE_PATH = '/mining-operations/available'
const ARCHIVE_PATH = '/mining-operations/archive'
const LONG_OPERATION_LABEL = 'Anomalie Spodumain du dimanche soir dans la ceinture la plus lointaine'
const LONG_SYSTEM_NAME = 'Aldranette-Valdemar de la Ceinture Extérieure des Anomalies Spodumain'
const P2_START = '2026-11-06T18:30:00+00:00'

function answerLists(lists: { mine?: MiningOperation[]; available?: MiningOperation[] }): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === MINE_PATH) return (lists.mine ?? []) as never
    if (endpoint === AVAILABLE_PATH) return (lists.available ?? []) as never
    if (endpoint === ARCHIVE_PATH) return [] as never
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

function rowsOf(wrapper: VueWrapper) {
  return wrapper.findAll('[data-testid="operation-row"]')
}

function cellText(row: ReturnType<typeof rowsOf>[number], column: string): string {
  return row.get(`[data-column="${column}"]`).text()
}

function linkTargetsOf(row: ReturnType<typeof rowsOf>[number]): unknown[] {
  return row.findAllComponents(RouterLinkStub).map((link: { props: () => { to: unknown } }) => link.props().to)
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue([] as never)
  route.query = {}
})

enableAutoUnmount(afterEach)

describe('MiningOperationList running operations as a comparable table', () => {
  it('lists my operations in a table with their EVE start, system, sign-ups, status and an Open action', async () => {
    answerLists({
      mine: [
        startedSpodumainOperation({ participantsCount: 4 }),
        spodumainOperation({ id: OPERATION_P2, label: 'Gaz du soir', plannedStartAt: P2_START, solarSystemId: null, solarSystemName: null, participantsCount: 1, status: 'planned' }),
      ],
    })

    const wrapper = await mountList()

    const rows = rowsOf(wrapper)
    expect({
      headers: wrapper.findAll('thead th').map(header => header.text()),
      cards: wrapper.findAll('li.eve-card').length,
      rowCount: rows.length,
      started: [cellText(rows[0], 'start'), cellText(rows[0], 'system'), cellText(rows[0], 'participants'), cellText(rows[0], 'status'), cellText(rows[0], 'action')],
      planned: [cellText(rows[1], 'start'), cellText(rows[1], 'system'), cellText(rows[1], 'participants'), cellText(rows[1], 'status')],
    }).toEqual({
      headers: ['Operation', 'Start (EVE)', 'Solar system', 'Participants', 'Visibility', 'Status', 'Action'],
      cards: 0,
      rowCount: 2,
      started: ['2026-11-05 20:00 EVE', 'Aldranette', '4', 'In progress', 'Open'],
      planned: ['2026-11-06 18:30 EVE', 'All systems', '1', 'Planned'],
    })
  })

  it('opens the operation from its Open action and from its label', async () => {
    answerLists({ mine: [startedSpodumainOperation()] })

    const wrapper = await mountList()

    const detail = { name: 'mining-operation-detail', params: { id: OPERATION_O } }
    expect(linkTargetsOf(rowsOf(wrapper)[0])).toEqual([detail, detail])
  })

  it('lists the available operations with a Join action on their join code and no Open action', async () => {
    route.query = { tab: 'available' }
    answerLists({
      available: [
        startedSpodumainOperation({ myRole: null, myStatus: null }),
        startedSpodumainOperation({ id: OPERATION_P2, label: 'Sans code', myRole: null, myStatus: null, joinCode: null }),
      ],
    })

    const wrapper = await mountList()

    const rows = rowsOf(wrapper)
    expect({
      rowCount: rows.length,
      joinCell: [cellText(rows[0], 'action'), cellText(rows[1], 'action')],
      joinTargets: linkTargetsOf(rows[0]).slice(-1),
      withoutCodeTargets: linkTargetsOf(rows[1]),
    }).toEqual({
      rowCount: 2,
      joinCell: ['Join', ''],
      joinTargets: [{ name: 'mining-operation-join', params: { code: '7f3a9c2e1b' } }],
      withoutCodeTargets: [],
    })
  })

  it('shows the visibility of each operation in its own column', async () => {
    answerLists({ mine: [startedSpodumainOperation({ visibility: 'private' }), startedSpodumainOperation({ id: OPERATION_P2, label: 'Corp', visibility: 'corporation' })] })

    const wrapper = await mountList()

    expect(rowsOf(wrapper).map(row => cellText(row, 'visibility'))).toEqual(['Private (link)', 'My corporation'])
  })

  it('keeps a long label and a long system name readable: truncated label with tooltip, wrapped system with tooltip', async () => {
    answerLists({ mine: [startedSpodumainOperation({ label: LONG_OPERATION_LABEL, solarSystemName: LONG_SYSTEM_NAME })] })

    const wrapper = await mountList()

    const row = rowsOf(wrapper)[0]
    const label = row.find(`[title="${LONG_OPERATION_LABEL}"]`)
    const system = row.get('[data-column="system"]')
    expect({
      label: [label.exists(), label.classes().includes('truncate')],
      system: [system.attributes('title') ?? system.find('[title]').attributes('title'), system.classes().includes('truncate')],
    }).toEqual({ label: [true, true], system: [LONG_SYSTEM_NAME, false] })
  })

  it('keeps the link to the linked moon chunk under the label of the row', async () => {
    const linkedChunk = { id: '0195f3a0-2740-7000-8000-000000000103', moonId: 40_302_003, moonName: 'Ihakana II - Moon 1', structureId: 1_035_000_000_102, structureName: 'Ihakana - Deep Core Tatara', chunkArrivalTime: '2026-11-05T17:00:00+00:00' }
    answerLists({ mine: [startedSpodumainOperation({ chunkId: linkedChunk.id, chunk: linkedChunk })] })

    const wrapper = await mountList()

    expect(rowsOf(wrapper)[0].get('[data-linked-chunk]').text()).toBe('Linked moon →')
  })

  it('keeps the empty message and shows no table when there is no operation of mine', async () => {
    answerLists({})

    const wrapper = await mountList()

    expect({ rows: rowsOf(wrapper).length, headers: wrapper.findAll('thead th').length, message: wrapper.text().includes(en.miningOperation.list.emptyMine) }).toEqual({ rows: 0, headers: 0, message: true })
  })

  it.each(TEST_LOCALES)('shows only %s texts in the table of my operations', async locale => {
    answerLists({ mine: [startedSpodumainOperation()] })

    const wrapper = await mountList(locale)

    expectOnlyLocaleTexts(wrapper.text(), locale, [
      'miningOperation.archive.columns.operation',
      'miningOperation.list.columns.start',
      'miningOperation.archive.columns.system',
      'miningOperation.archive.columns.participants',
      'miningOperation.list.columns.visibility',
      'miningOperation.archive.columns.status',
      'miningOperation.list.columns.action',
      'miningOperation.list.open',
      'miningOperation.visibility.corporation',
      'miningOperation.status.in_progress',
    ])
  })
})
