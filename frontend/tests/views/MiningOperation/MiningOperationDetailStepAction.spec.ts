import { enableAutoUnmount, flushPromises, mount, type DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MiningOperationDetail from '@/views/MiningOperation/MiningOperationDetail.vue'
import { apiRequest } from '@/services/api'
import type { MiningOperation, MiningOperationValuation, MiningPayment } from '@/stores/miningOperation'
import {
  DETAIL_PATH,
  ENDED_AT,
  LEDGER_PATH,
  MEMBERS_PATH,
  OPERATION_O,
  ledger,
  spodumainOperation,
  startedSpodumainOperation,
} from './miningOperationLedgerFixtures'
import { CYRA_BOOSTING_ON_JITA_SELL, MEMBERS_WITH_CYRA, REPROCESSING_PROFILE_PATH, VALUATION_PATH, e1Valuation, eachForThemselvesE1Valuation, unmeasuredValuation } from './miningOperationValuationFixtures'
import { PAYMENTS_PATH, g1Operation, g1Payments, g1Valuation } from './miningOperationPaymentFixtures'
import { answerWithoutFleetStorage } from './miningOperationFleetStorageFixtures'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: OPERATION_O }, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const STEP_ACTION = '[data-testid="operation-step-action"]'

function closingOperation(overrides: Partial<MiningOperation> = {}): MiningOperation {
  return startedSpodumainOperation({ status: 'closing', endedAt: ENDED_AT, participantsCount: 3, charactersCount: 5, valuationSettings: CYRA_BOOSTING_ON_JITA_SELL, ...overrides })
}

function answer(operation: MiningOperation, valuation: MiningOperationValuation = unmeasuredValuation(operation.status), payments: MiningPayment[] = []): void {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    const fleetStorageAnswer = answerWithoutFleetStorage(endpoint)
    if (fleetStorageAnswer !== undefined) return fleetStorageAnswer as never
    if (endpoint === DETAIL_PATH) return operation as never
    if (endpoint === MEMBERS_PATH) return MEMBERS_WITH_CYRA as never
    if (endpoint === LEDGER_PATH) return ledger({ status: operation.status, endedAt: operation.endedAt }) as never
    if (endpoint === VALUATION_PATH) return valuation as never
    if (endpoint === PAYMENTS_PATH) return payments as never
    if (endpoint === REPROCESSING_PROFILE_PATH) return { configured: false, reprocessYield: null, oreProcessingSkills: [] } as never
    return operation as never
  })
}

async function mountDetail(): Promise<VueWrapper> {
  const wrapper = mount(MiningOperationDetail, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, teleport: true },
    },
  })
  await flushPromises()
  return wrapper
}

function stepAction(wrapper: VueWrapper): DOMWrapper<Element> | undefined {
  const region = wrapper.find(STEP_ACTION)
  return region.exists() ? region : undefined
}

function primaryLabels(wrapper: VueWrapper): string[] {
  return (stepAction(wrapper)?.findAll('button.btn-primary') ?? []).map(button => button.text().trim())
}

function isBetweenStepperAndParticipants(wrapper: VueWrapper): boolean {
  const region = stepAction(wrapper)?.element
  const stepper = wrapper.findAll('ol').find(list => list.text().includes('Planned'))?.element
  const participants = wrapper.findAll('h2').find(title => title.text().trim() === 'Participants')?.element
  if (region === undefined || stepper === undefined || participants === undefined) return false
  const afterStepper = (stepper.compareDocumentPosition(region) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
  const beforeParticipants = (region.compareDocumentPosition(participants) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0
  return afterStepper && beforeParticipants
}

function bottomBarLabels(wrapper: VueWrapper): string[] {
  const bar = wrapper.find('[data-testid="operation-secondary-actions"]')
  return bar.exists() ? bar.findAll('button').map(button => button.text().trim()) : []
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

enableAutoUnmount(afterEach)

describe('MiningOperationDetail, main action of the step', () => {
  it('puts Start right under the stepper of a planned operation, as the primary button', async () => {
    answer(spodumainOperation())

    const wrapper = await mountDetail()

    expect({ labels: primaryLabels(wrapper), placed: isBetweenStepperAndParticipants(wrapper) }).toEqual({ labels: ['Start operation'], placed: true })
  })

  it('puts End right under the stepper of a running operation and keeps I am leaving at the bottom', async () => {
    answer(startedSpodumainOperation())

    const wrapper = await mountDetail()

    expect({ labels: primaryLabels(wrapper), placed: isBetweenStepperAndParticipants(wrapper), bottom: bottomBarLabels(wrapper) }).toEqual({ labels: ['End operation'], placed: true, bottom: ["I'm leaving"] })
  })

  it('puts Freeze, with its blockers, right under the stepper of a closing operation', async () => {
    answer(closingOperation(), e1Valuation({ canFreeze: true, freezeBlockers: [] }))

    const wrapper = await mountDetail()

    expect({ labels: primaryLabels(wrapper), placed: isBetweenStepperAndParticipants(wrapper), card: stepAction(wrapper)?.text().includes('Freeze shares') ?? false }).toEqual({ labels: ['Freeze shares'], placed: true, card: true })
  })

  it('shows the blocker next to the disabled Freeze button', async () => {
    answer(closingOperation(), e1Valuation({ canFreeze: false, freezeBlockers: ['quantities_not_known'] }))

    const wrapper = await mountDetail()

    const freeze = stepAction(wrapper)?.findAll('button').find(button => button.text().trim() === 'Freeze shares')
    expect({ disabled: freeze?.attributes('disabled') !== undefined, blocker: stepAction(wrapper)?.find('li').exists() ?? false }).toEqual({ disabled: true, blocker: true })
  })

  it('puts Mark completed right under the stepper of an each for themselves operation', async () => {
    answer(closingOperation({ splitMode: 'each_for_themselves' }), { ...eachForThemselvesE1Valuation(), canComplete: true, completionBlockers: [] })

    const wrapper = await mountDetail()

    expect({ labels: primaryLabels(wrapper), placed: isBetweenStepperAndParticipants(wrapper) }).toEqual({ labels: ['Mark completed'], placed: true })
  })

  it('puts Mark settled right under the stepper once the shares are frozen', async () => {
    answer(g1Operation(), g1Valuation(), g1Payments([1, 2, 3]))

    const wrapper = await mountDetail()

    expect({ labels: primaryLabels(wrapper), placed: isBetweenStepperAndParticipants(wrapper) }).toEqual({ labels: ['Mark settled'], placed: true })
  })

  it('shows no step action to a member who cannot administer the operation', async () => {
    answer(closingOperation({ myRole: 'member' }), e1Valuation({ canFreeze: true, freezeBlockers: [] }))

    const wrapper = await mountDetail()

    expect(stepAction(wrapper)).toBeUndefined()
  })

  it('keeps Delete at the bottom of a planned operation, never in the step action', async () => {
    answer(spodumainOperation())

    const wrapper = await mountDetail()

    expect({ bottom: bottomBarLabels(wrapper), delete: stepAction(wrapper)?.text().includes('Delete') ?? false }).toEqual({ bottom: ['Delete operation'], delete: false })
  })

  it('keeps the existing Start behaviour: the primary button still opens the start modal', async () => {
    answer(spodumainOperation())

    const wrapper = await mountDetail()
    await stepAction(wrapper)?.find('button.btn-primary').trigger('click')
    await flushPromises()

    expect(wrapper.text()).toContain('Start')
    expect(wrapper.findAll('button').filter(button => button.text().trim() === 'Start').length).toBeGreaterThan(0)
  })
})
