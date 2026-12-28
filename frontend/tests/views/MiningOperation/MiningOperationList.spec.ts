import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick, reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MiningOperationList from '@/views/MiningOperation/MiningOperationList.vue'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import type { MiningOperation } from '@/stores/miningOperation'
import { useSyncStore, type MiningOperationEvent } from '@/stores/sync'
import type { User } from '@/types'
import { expectOnlyLocaleTexts, TEST_LOCALES, type TestLocale } from '../../localeTexts'
import { OPERATION_O, OPERATION_P2, startedSpodumainOperation } from './miningOperationLedgerFixtures'
import { ARCHIVE_PATH, P2_LABEL, completedP2Operation, g1Operation, settledArchiveSummary, settledG1Operation } from './miningOperationPaymentFixtures'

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

const DORN_WITHOUT_CORPORATION = {
  id: '00000000-0000-4000-8000-000000000263',
  authStatus: 'valid',
  mainCharacter: null,
  characters: [],
  corporationName: '',
} as unknown as User

const ARIA_OF_C1 = {
  id: '00000000-0000-4000-8000-000000000264',
  authStatus: 'valid',
  mainCharacter: null,
  characters: [],
  corporationId: 98_262_101,
  corporationName: 'Corporation 98262101',
} as User

async function mountList(user: User, locale: TestLocale = 'en'): Promise<VueWrapper> {
  useAuthStore().user = user
  const wrapper = mount(MiningOperationList, {
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, teleport: true, 'router-link': { template: '<a><slot /></a>' } },
    },
  })
  await flushPromises()
  return wrapper
}

const NEW_OPERATION: Record<TestLocale, string> = { en: 'New operation', fr: 'Nouvelle opération' }

async function openCreation(wrapper: VueWrapper, locale: TestLocale = 'en'): Promise<void> {
  const newOperation = wrapper.findAll('button').find(button => button.text().includes(NEW_OPERATION[locale]))
  expect(newOperation, 'new operation button').toBeDefined()
  await newOperation?.trigger('click')
}

function radio(wrapper: VueWrapper, value: string) {
  const input = wrapper.find(`input[type="radio"][value="${value}"]`)
  expect(input.exists(), `radio ${value}`).toBe(true)
  return input
}

const MINE_PATH = '/mining-operations'
const LONG_OPERATION_LABEL = 'Anomalie Spodumain du dimanche soir dans la ceinture la plus lointaine'
const events = reactive<Record<string, MiningOperationEvent | null>>({})

function answerLists(mine: MiningOperation[], archive: MiningOperation[]): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === MINE_PATH) return mine as never
    if (endpoint === ARCHIVE_PATH) return archive as never
    return [] as never
  })
}

function archiveRowOf(wrapper: VueWrapper, label: string) {
  return wrapper.findAll('tr').find(row => row.text().includes(label))
}

function linkedChunkText(container: { find: (selector: string) => { exists: () => boolean; text: () => string } } | undefined): string | null {
  const link = container?.find('[data-linked-chunk]')
  return link !== undefined && link.exists() ? link.text() : null
}

function callsTo(path: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(call => call[0] === path).length
}

beforeEach(() => {
  setActivePinia(createPinia())
  Object.keys(events).forEach(operationId => delete events[operationId])
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue([] as never)
  route.query = {}
})

enableAutoUnmount(afterEach)

describe('MiningOperationList', () => {
  it('disables the corporation visibility for a pilot without known corporation and says why', async () => {
    const wrapper = await mountList(DORN_WITHOUT_CORPORATION)

    await openCreation(wrapper)

    expect(radio(wrapper, 'corporation').attributes('disabled')).toBeDefined()
    expect(radio(wrapper, 'private').attributes('disabled')).toBeUndefined()
    expect(wrapper.text()).toContain('Unknown corporation: private visibility only.')
  })

  it('offers the corporation visibility to a pilot of a known corporation', async () => {
    const wrapper = await mountList(ARIA_OF_C1)

    await openCreation(wrapper)

    expect(radio(wrapper, 'corporation').attributes('disabled')).toBeUndefined()
  })

  it('shows the weighted time split mode as disabled and coming soon', async () => {
    const wrapper = await mountList(ARIA_OF_C1)

    await openCreation(wrapper)

    expect(radio(wrapper, 'weighted_time').attributes('disabled')).toBeDefined()
    expect(radio(wrapper, 'value_prorata').attributes('disabled')).toBeUndefined()
    expect(radio(wrapper, 'each_for_themselves').attributes('disabled')).toBeUndefined()
    expect(wrapper.text()).toContain('soon')
  })

  it('tells a pilot without known corporation that only operations shared by link are reachable', async () => {
    route.query = { tab: 'available' }

    const wrapper = await mountList(DORN_WITHOUT_CORPORATION)

    expect(wrapper.text()).toContain('Unknown corporation: only operations shared by link are reachable.')
  })

  it.each(TEST_LOCALES)('shows only %s texts on an empty list of my operations', async (locale) => {
    const wrapper = await mountList(ARIA_OF_C1, locale)

    expectOnlyLocaleTexts(wrapper.text(), locale, [
      'miningOperation.title',
      'miningOperation.tabs.mine',
      'miningOperation.tabs.available',
      'miningOperation.list.new',
      'miningOperation.list.emptyMine',
    ])
  })

  it.each(TEST_LOCALES)('shows only %s texts in the creation form', async (locale) => {
    const wrapper = await mountList(ARIA_OF_C1, locale)

    await openCreation(wrapper, locale)

    expectOnlyLocaleTexts(wrapper.text(), locale, [
      'miningOperation.create.title',
      'miningOperation.create.label',
      'miningOperation.create.start',
      'miningOperation.create.visibility',
      'miningOperation.create.splitMode',
      'miningOperation.create.characters',
      'miningOperation.create.submit',
      'miningOperation.visibility.private',
      'miningOperation.visibility.corporation',
      'miningOperation.splitMode.value_prorata',
      'miningOperation.splitMode.weighted_time',
      'miningOperation.splitMode.each_for_themselves',
    ])
  })
})

const ARIA_WITH_ALTS = {
  ...ARIA_OF_C1,
  characters: [
    { id: 'c-aria', name: 'Aria', isMain: true, hasValidToken: true },
    { id: 'c-cyra', name: 'Cyra', isMain: false, hasValidToken: true },
    { id: 'c-dorn', name: 'Dorn', isMain: false, hasValidToken: false },
  ],
} as unknown as User

function characterBox(wrapper: VueWrapper, characterId: string) {
  return wrapper.find<HTMLInputElement>(`input[type="checkbox"][value="${characterId}"]`)
}

function tickedCharacters(wrapper: VueWrapper): string[] {
  return ['c-aria', 'c-cyra', 'c-dorn'].filter(characterId => characterBox(wrapper, characterId).element.checked)
}

async function clickButton(wrapper: VueWrapper, text: string): Promise<void> {
  const button = wrapper.findAll('button').find(candidate => candidate.text() === text)
  expect(button, `button ${text}`).toBeDefined()
  await button?.trigger('click')
}

describe('MiningOperationList, creation characters', () => {
  it('ticks every ready character at once and shows how many are ticked', async () => {
    const wrapper = await mountList(ARIA_WITH_ALTS)
    await openCreation(wrapper)

    await clickButton(wrapper, 'Select all ready')

    expect(tickedCharacters(wrapper)).toEqual(['c-aria', 'c-cyra'])
    expect(wrapper.text()).toContain('2/3 selected')
  })

  it('unticks every character at once', async () => {
    const wrapper = await mountList(ARIA_WITH_ALTS)
    await openCreation(wrapper)

    await clickButton(wrapper, 'Clear')

    expect(tickedCharacters(wrapper)).toEqual([])
    expect(wrapper.text()).toContain('0/3 selected')
  })

  it('flags only the characters that cannot mine', async () => {
    const wrapper = await mountList(ARIA_WITH_ALTS)
    await openCreation(wrapper)

    const rowOf = (characterId: string) => characterBox(wrapper, characterId).element.closest('label')?.textContent ?? ''
    expect(rowOf('c-dorn')).toContain('reconnect needed')
    expect(rowOf('c-cyra')).not.toContain('ready')
  })
})

describe('MiningOperationList, archive', () => {
  it('lists the settled and completed operations with their value, my share and their payments', async () => {
    route.query = { tab: 'archive' }
    answerLists([], [settledG1Operation(), completedP2Operation()])

    const wrapper = await mountList(ARIA_OF_C1)

    const settledRow = archiveRowOf(wrapper, 'Anomalie Spodumain — 20:00')?.text() ?? ''
    const completedRow = archiveRowOf(wrapper, P2_LABEL)?.text() ?? ''
    expect({
      archiveTab: wrapper.findAll('[role="tab"]').map(tab => tab.text().replace(/\s+\d+$/, '').trim()),
      settled: ['5,567,729', '2,294,229', '3 / 3 paid', 'Settled', 'Aldranette'].every(text => settledRow.includes(text)),
      completed: ['812,300', 'my value · everyone keeps their own', 'nothing to settle', 'Completed'].every(text => completedRow.includes(text)),
    }).toEqual({
      archiveTab: ['My operations', 'Available', 'Archive'],
      settled: true,
      completed: true,
    })
  })

  it('writes the archive date in EVE time with the EVE suffix like the cards', async () => {
    route.query = { tab: 'archive' }
    answerLists([], [settledG1Operation()])

    const wrapper = await mountList(ARIA_OF_C1)

    expect(archiveRowOf(wrapper, 'Anomalie Spodumain — 20:00')?.text()).toContain('2026-11-05 23:35 EVE')
  })

  it('links the linked moon from the operation card and from the archive row, and offers no moon link without chunk', async () => {
    const linkedChunk = { id: '0195f3a0-2740-7000-8000-000000000103', moonId: 40_302_003, moonName: 'Ihakana II - Moon 1', structureId: 1_035_000_000_102, structureName: 'Ihakana - Deep Core Tatara', chunkArrivalTime: '2026-11-05T17:00:00+00:00' }
    answerLists([g1Operation({ chunkId: linkedChunk.id, chunk: linkedChunk }), startedSpodumainOperation({ id: OPERATION_P2, label: P2_LABEL })], [])
    const mine = await mountList(ARIA_OF_C1, 'fr')
    const mineState = mine.findAll('li').map(card => linkedChunkText(card))
    mine.unmount()
    route.query = { tab: 'archive' }
    answerLists([], [settledG1Operation({ chunkId: linkedChunk.id, chunk: linkedChunk }), completedP2Operation()])

    const archive = await mountList(ARIA_OF_C1, 'fr')

    expect({
      mineState,
      archiveLinked: linkedChunkText(archiveRowOf(archive, 'Anomalie Spodumain — 20:00')),
      archiveWithoutChunk: linkedChunkText(archiveRowOf(archive, P2_LABEL)),
    }).toEqual({ mineState: ['Lune liée →', null], archiveLinked: 'Lune liée →', archiveWithoutChunk: null })
  })

  it('says that a corporation member who did not take part has no share', async () => {
    route.query = { tab: 'archive' }
    answerLists([], [settledG1Operation({ myRole: null, myStatus: null, archiveSummary: settledArchiveSummary({ myMinedValue: null, myShare: null }) })])

    const wrapper = await mountList(ARIA_OF_C1)

    expect(archiveRowOf(wrapper, 'Anomalie Spodumain — 20:00')?.text().includes('not a participant')).toBe(true)
  })

  it('says that nothing is settled or completed yet', async () => {
    route.query = { tab: 'archive' }
    answerLists([], [])

    const wrapper = await mountList(ARIA_OF_C1)

    expect(wrapper.text()).toContain('No settled or completed operation yet.')
  })

  it('keeps a long operation label truncated with a tooltip in the archive', async () => {
    route.query = { tab: 'archive' }
    answerLists([], [settledG1Operation({ label: LONG_OPERATION_LABEL })])

    const wrapper = await mountList(ARIA_OF_C1)

    const labelCell = archiveRowOf(wrapper, '5,567,729')?.find(`[title="${LONG_OPERATION_LABEL}"]`)
    expect([labelCell?.exists() ?? false, labelCell?.classes().includes('truncate') ?? false]).toEqual([true, true])
  })

  it.each(['operation_settled', 'operation_completed'])('reloads my operations and the archive on %s of a listed operation', async action => {
    answerLists([g1Operation()], [])
    vi.spyOn(useSyncStore(), 'getMiningOperationEvent').mockImplementation((operationId: string) => events[operationId] ?? null)
    await mountList(ARIA_OF_C1)
    vi.mocked(apiRequest).mockClear()

    events[OPERATION_O] = { action, data: {}, timestamp: '2026-11-05T23:35:01+00:00' }
    await nextTick()
    await flushPromises()

    expect([callsTo(MINE_PATH), callsTo(ARCHIVE_PATH)]).toEqual([1, 1])
  })

  it.each(TEST_LOCALES)('shows only %s texts in the archive', async (locale) => {
    route.query = { tab: 'archive' }
    answerLists([], [settledG1Operation(), completedP2Operation()])

    const wrapper = await mountList(ARIA_OF_C1, locale)

    expectOnlyLocaleTexts(wrapper.text(), locale, [
      'miningOperation.tabs.archive',
      'miningOperation.archive.hint',
      'miningOperation.archive.columns.operation',
      'miningOperation.archive.columns.archivedAt',
      'miningOperation.archive.columns.system',
      'miningOperation.archive.columns.participants',
      'miningOperation.archive.columns.totalValue',
      'miningOperation.archive.columns.myShare',
      'miningOperation.archive.columns.payments',
      'miningOperation.archive.columns.status',
      'miningOperation.archive.myValue',
      'miningOperation.archive.nothingToSettle',
      'miningOperation.status.settled',
      'miningOperation.status.completed',
    ])
  })
})

describe('MiningOperationList, each tab on its own read', () => {
  it('shows my operations without waiting for the archive', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === ARCHIVE_PATH) return new Promise<never>(() => {})
      return [] as never
    })

    const wrapper = await mountList(ARIA_OF_C1)

    expect(wrapper.find('loading-spinner-stub').exists()).toBe(false)
    expect(wrapper.text()).toContain(en.miningOperation.list.emptyMine)
  })
})
