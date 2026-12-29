import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ContractsTab from '@/components/assets/ContractsTab.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

const OUTSTANDING_KEY = '/contracts?status=outstanding'
const FINISHED_KEY = '/contracts?status=finished'
const OUTSTANDING_PUBLIC_KEY = '/contracts?status=outstanding&availability=public'
const MARKER = '[data-testid="contracts-refreshing"]'

interface ContractsAnswer {
  contracts: ReturnType<typeof contract>[]
  publicComparisonAvailable: boolean
  incomplete: boolean
  unknownContractIds: number[]
}

function contract(contractId: number, price: number, title: string) {
  return {
    contractId,
    type: 'item_exchange',
    status: 'outstanding',
    availability: 'personal',
    title,
    price,
    reward: 0,
    volume: 1_200,
    dateIssued: '2026-12-20T10:00:00+00:00',
    dateExpired: '2027-01-03T10:00:00+00:00',
    dateCompleted: null,
    issuerId: 90_000_001,
    assigneeId: null,
    acceptorId: 0,
    forCorporation: false,
    isSeller: true,
    items: [],
    itemCount: 1,
    jitaValue: price * 1.1,
    jitaDiff: price * -0.1,
    jitaDiffPercent: -9,
    delveValue: null,
    delveDiff: null,
    delveDiffPercent: null,
    similarCount: null,
    lowestSimilar: null,
    avgSimilar: null,
    similarDiff: null,
    similarDiffPercent: null,
    isCompetitive: true,
  }
}

function answerOf(contracts: ContractsAnswer['contracts'], overrides: Partial<ContractsAnswer> = {}): ContractsAnswer {
  return { contracts, publicComparisonAvailable: true, incomplete: false, unknownContractIds: [], ...overrides }
}

const KEPT_CONTRACTS = [
  contract(710_001, 120_000_000, 'Ishtar hull'),
  contract(710_002, 45_000_000, 'Caracal hull'),
  contract(710_003, 9_500_000, 'Rifter hull'),
  contract(710_004, 310_000_000, 'Raven hull'),
]
const FRESH_CONTRACTS = [...KEPT_CONTRACTS, contract(710_005, 77_000_000, 'Thorax hull')]

const FRESH_READS: GatedRoutes = url => (url === `/api${OUTSTANDING_KEY}` ? { body: answerOf(FRESH_CONTRACTS) } : undefined)
const READ_FAILING: GatedRoutes = url => (url === `/api${OUTSTANDING_KEY}` ? { status: 500 } : undefined)

let backend: ReturnType<typeof gatedBackend>

function openContracts(): VueWrapper {
  setActivePinia(createPinia())
  return mount(ContractsTab, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    contractIds: [...wrapper.text().matchAll(/#(\d{6})/g)].map(match => Number(match[1])),
    total: wrapper.find('p.text-3xl').exists() ? wrapper.get('p.text-3xl').text() : null,
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.findComponent(SkeletonRows).exists(),
  }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  sessionStorage.clear()
  localStorage.clear()
  localStorage.setItem('jwt_token', 'token-a')
  backend = gatedBackend()
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('ContractsTab kept contracts', () => {
  it('shows the kept contracts with the marker and no skeleton while the server is silent, then the fresh ones without the marker', async () => {
    rememberAnswer(OUTSTANDING_KEY, answerOf(KEPT_CONTRACTS))

    const wrapper = openContracts()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ contractIds: [710_001, 710_002, 710_003, 710_004], total: '4', marker: true, skeleton: false })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(FRESH_READS)

    expect(shown(wrapper)).toEqual({ contractIds: [710_001, 710_002, 710_003, 710_004, 710_005], total: '5', marker: false, skeleton: false })
  })

  it('shows the existing error without the kept contracts when the read fails, and keeps nothing for the next visit', async () => {
    rememberAnswer(OUTSTANDING_KEY, answerOf(KEPT_CONTRACTS))
    const wrapper = openContracts()
    await flushPromises()

    await serve(READ_FAILING)

    expect(wrapper.text()).toContain('Failed to load')
    expect(shown(wrapper)).toEqual({ contractIds: [], total: '0', marker: false, skeleton: false })
    expect(recallAnswer(OUTSTANDING_KEY)).toBeUndefined()
  })

  it('shows the skeleton without the marker on a first visit, for another filter, and for another session, and the kept contracts again for their own session', async () => {
    const firstVisit = openContracts()
    await flushPromises()
    expect(shown(firstVisit)).toEqual({ contractIds: [], total: null, marker: false, skeleton: true })
    firstVisit.unmount()

    rememberAnswer(FINISHED_KEY, answerOf(KEPT_CONTRACTS))
    rememberAnswer(OUTSTANDING_PUBLIC_KEY, answerOf(KEPT_CONTRACTS))
    const otherFilter = openContracts()
    await flushPromises()
    expect(shown(otherFilter)).toEqual({ contractIds: [], total: null, marker: false, skeleton: true })
    otherFilter.unmount()

    rememberAnswer(OUTSTANDING_KEY, answerOf(KEPT_CONTRACTS))
    localStorage.setItem('jwt_token', 'token-b')
    const otherSession = openContracts()
    await flushPromises()

    expect(shown(otherSession)).toEqual({ contractIds: [], total: null, marker: false, skeleton: true })
    otherSession.unmount()

    localStorage.setItem('jwt_token', 'token-a')
    const sameSession = openContracts()
    await flushPromises()

    expect(shown(sameSession)).toEqual({ contractIds: [710_001, 710_002, 710_003, 710_004], total: '4', marker: true, skeleton: false })
  })

  it('warns about the unknown contracts and the missing public comparison of an incomplete kept answer', async () => {
    rememberAnswer(OUTSTANDING_KEY, answerOf(KEPT_CONTRACTS, { incomplete: true, unknownContractIds: [810_001, 810_002], publicComparisonAvailable: false }))

    const wrapper = openContracts()
    await flushPromises()

    expect(wrapper.text()).toContain('Partial list: 2 contracts could not be read')
    expect(wrapper.text()).toContain('Public contracts comparison unavailable')
    expect(shown(wrapper).total).toBe('4')
  })

  it('translates the refreshing marker of the market, the contracts and the group industry list in both languages', () => {
    expect([en.market.refreshing, en.contracts.refreshing, en.groupIndustry.refreshing]).toEqual(['Updating…', 'Updating…', 'Updating…'])
    expect([fr.market.refreshing, fr.contracts.refreshing, fr.groupIndustry.refreshing]).toEqual(['Mise à jour…', 'Mise à jour…', 'Mise à jour…'])
  })
})
