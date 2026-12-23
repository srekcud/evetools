import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MiningOperationDetail from '@/views/MiningOperation/MiningOperationDetail.vue'
import { apiRequest } from '@/services/api'
import type { MiningOperation, MiningOperationMember } from '@/stores/miningOperation'
import type { TestLocale } from '../../localeTexts'
import {
  DETAIL_PATH,
  LEDGER_PATH,
  MEMBERS,
  MEMBERS_PATH,
  OPERATION_O,
  ledger,
  spodumainOperation,
} from './miningOperationLedgerFixtures'
import { COVERAGE_PATH, stockpileCoverage } from '../../components/mining-operation/stockpileCoverageHarness'
import { VALUATION_PATH, unmeasuredValuation } from './miningOperationValuationFixtures'
import { answerWithoutFleetStorage } from './miningOperationFleetStorageFixtures'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: OPERATION_O }, query: {} })
const routerPush = vi.fn()

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: routerPush, replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const BRANN_PATH = `${MEMBERS_PATH}/member-brann`
const LEAVE_PATH = `/mining-operations/${OPERATION_O}/leave`

function answer(operation: MiningOperation, members: MiningOperationMember[] = MEMBERS): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    const fleetStorageAnswer = answerWithoutFleetStorage(endpoint)
    if (fleetStorageAnswer !== undefined) return fleetStorageAnswer as never
    if (endpoint === DETAIL_PATH) return operation as never
    if (endpoint === MEMBERS_PATH) return members as never
    if (endpoint === LEDGER_PATH) return ledger() as never
    if (endpoint === COVERAGE_PATH) return stockpileCoverage() as never
    if (endpoint === VALUATION_PATH) return unmeasuredValuation(operation.status) as never
    if (endpoint.startsWith('/sde/solar-systems')) return [] as never
    return null as never
  })
}

function brannRequestingToJoin(): MiningOperationMember[] {
  return MEMBERS.map(member => (member.id === 'member-brann' ? { ...member, status: 'pending' as const } : member))
}

async function mountDetail(locale: TestLocale = 'en'): Promise<VueWrapper> {
  const wrapper = mount(MiningOperationDetail, {
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, teleport: true },
    },
  })
  await flushPromises()
  return wrapper
}

function buttonNamed(wrapper: VueWrapper, name: string) {
  return wrapper.findAll('button').find(button => button.text().trim() === name)
}

function dialogOf(wrapper: VueWrapper) {
  return wrapper.get('[role="alertdialog"]')
}

function callsTo(path: string) {
  return vi.mocked(apiRequest).mock.calls.filter(call => call[0] === path)
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  routerPush.mockReset()
})

enableAutoUnmount(afterEach)

describe('MiningOperationDetail member confirmations', () => {
  it('asks to confirm the removal of a member, naming them, and removes them only once confirmed', async () => {
    answer(spodumainOperation())
    const wrapper = await mountDetail()

    await buttonNamed(wrapper, 'Remove')?.trigger('click')
    await flushPromises()

    expect(callsTo(BRANN_PATH)).toEqual([])
    const dialog = dialogOf(wrapper)
    expect(dialog.text()).toContain('Remove Brann Holt?')
    expect(dialog.find('.btn-danger').exists()).toBe(true)

    await dialog.findAll('button').find(button => button.text() === 'Remove')?.trigger('click')
    await flushPromises()

    expect(callsTo(BRANN_PATH)).toEqual([[BRANN_PATH, { method: 'DELETE' }]])
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it('asks to confirm the refusal of a join request, naming the requester', async () => {
    answer(spodumainOperation(), brannRequestingToJoin())
    const wrapper = await mountDetail()

    await buttonNamed(wrapper, 'Refuse')?.trigger('click')
    await flushPromises()

    expect(callsTo(BRANN_PATH)).toEqual([])
    const dialog = dialogOf(wrapper)
    expect(dialog.text()).toContain('Refuse Brann Holt?')

    await dialog.findAll('button').find(button => button.text() === 'Refuse')?.trigger('click')
    await flushPromises()

    expect(callsTo(BRANN_PATH)).toHaveLength(1)
  })

  it('removes nobody when the confirmation is cancelled', async () => {
    answer(spodumainOperation())
    const wrapper = await mountDetail()

    await buttonNamed(wrapper, 'Remove')?.trigger('click')
    await flushPromises()
    await dialogOf(wrapper).findAll('button').find(button => button.text() === 'Cancel')?.trigger('click')
    await flushPromises()

    expect(callsTo(BRANN_PATH)).toEqual([])
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it('asks to confirm before a member leaves the operation and goes back to the list only once confirmed', async () => {
    answer(spodumainOperation({ myRole: 'member' }))
    const wrapper = await mountDetail()

    await buttonNamed(wrapper, 'Leave operation')?.trigger('click')
    await flushPromises()

    expect(callsTo(LEAVE_PATH)).toEqual([])
    expect(routerPush).not.toHaveBeenCalled()
    expect(dialogOf(wrapper).text()).toContain('Leave this operation?')

    await dialogOf(wrapper).findAll('button').find(button => button.text() === 'Leave operation')?.trigger('click')
    await flushPromises()

    expect(callsTo(LEAVE_PATH)).toHaveLength(1)
    expect(routerPush).toHaveBeenCalledWith({ name: 'mining-operations' })
  })

  it('keeps the existing confirmation of the deletion of the operation', async () => {
    answer(spodumainOperation())
    const wrapper = await mountDetail()

    await buttonNamed(wrapper, 'Delete operation')?.trigger('click')
    await flushPromises()

    expect(dialogOf(wrapper).text()).toContain('Participants and their characters will be removed.')
  })

  it('translates the removal confirmation in French', async () => {
    answer(spodumainOperation())
    const wrapper = await mountDetail('fr')

    await buttonNamed(wrapper, 'Retirer')?.trigger('click')
    await flushPromises()

    const text = dialogOf(wrapper).text()
    expect(text).toContain('Retirer Brann Holt ?')
    expect(text).not.toContain('Remove Brann Holt?')
  })
})
