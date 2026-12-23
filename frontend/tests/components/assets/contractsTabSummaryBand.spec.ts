import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ContractsTab from '@/components/assets/ContractsTab.vue'
import { authFetch } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  authFetch: vi.fn(),
}))

function contract(contractId: number, overrides: { isCompetitive: boolean | null; isSeller: boolean }) {
  return {
    contractId,
    type: 'item_exchange',
    status: 'outstanding',
    availability: 'public',
    title: `Contract ${contractId}`,
    price: 1_000_000,
    reward: 0,
    volume: 10,
    dateIssued: '2026-12-01T10:00:00+00:00',
    dateExpired: '2027-01-01T10:00:00+00:00',
    dateCompleted: null,
    issuerId: 2112000001,
    assigneeId: null,
    acceptorId: 0,
    forCorporation: false,
    items: [],
    itemCount: 0,
    jitaValue: null,
    jitaDiff: null,
    jitaDiffPercent: null,
    delveValue: null,
    delveDiff: null,
    delveDiffPercent: null,
    similarCount: null,
    lowestSimilar: null,
    avgSimilar: null,
    similarDiff: null,
    similarDiffPercent: null,
    ...overrides,
  }
}

const COMPETITIVE_SELLER = contract(1, { isCompetitive: true, isSeller: true })
const NOT_COMPETITIVE_SELLER = contract(2, { isCompetitive: false, isSeller: true })
const NOT_ASSESSED_BUYER = contract(3, { isCompetitive: null, isSeller: false })
const NOT_COMPETITIVE_BUYER = contract(4, { isCompetitive: false, isSeller: false })

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(authFetch).mockReset()
  vi.mocked(authFetch).mockResolvedValue(new Response(JSON.stringify({
    contracts: [COMPETITIVE_SELLER, NOT_COMPETITIVE_SELLER, NOT_ASSESSED_BUYER, NOT_COMPETITIVE_BUYER],
    publicComparisonAvailable: true,
    incomplete: false,
    unknownContractIds: [],
  })))
})

async function mountTab(locale: 'en' | 'fr' = 'en') {
  const wrapper = mount(ContractsTab, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

function cell(wrapper: Awaited<ReturnType<typeof mountTab>>, key: string) {
  return wrapper.get(`[data-testid="summary-band-cell-${key}"]`)
}

function listedContractIds(wrapper: Awaited<ReturnType<typeof mountTab>>): number[] {
  return wrapper.findAll('[role="button"][aria-expanded]').map(row => Number(/#(\d+)/.exec(row.text())?.[1]))
}

describe('ContractsTab counter row', () => {
  it('counts the contracts in compact cells', async () => {
    const wrapper = await mountTab()

    expect({
      total: cell(wrapper, 'total').text(),
      sales: cell(wrapper, 'sales').text(),
      competitive: cell(wrapper, 'competitive').text(),
      notCompetitive: cell(wrapper, 'notCompetitive').text(),
    }).toEqual({
      total: expect.stringMatching(/Total contracts\s*4/),
      sales: expect.stringMatching(/Sales\s*2/),
      competitive: expect.stringMatching(/Competitive\s*1/),
      notCompetitive: expect.stringMatching(/Not competitive\s*2/),
    })
  })

  it('carries no animated card', async () => {
    const wrapper = await mountTab()
    const html = wrapper.get('[role="group"]').html()

    expect({ rounded: html.includes('rounded-2xl'), lift: html.includes('-translate-y-1'), sweep: html.includes('translate-x-full') })
      .toEqual({ rounded: false, lift: false, sweep: false })
  })

  it('lists the non competitive contracts first, then the ones not assessed, then the competitive ones', async () => {
    const wrapper = await mountTab()

    expect(listedContractIds(wrapper)).toEqual([2, 4, 3, 1])
  })

  it('leads from the Not competitive cell to the contracts concerned, and back when pressed again', async () => {
    const wrapper = await mountTab()

    await cell(wrapper, 'notCompetitive').trigger('click')
    const filtered = { shown: listedContractIds(wrapper), pressed: cell(wrapper, 'notCompetitive').attributes('aria-pressed') }
    await cell(wrapper, 'notCompetitive').trigger('click')

    expect({ filtered, restored: listedContractIds(wrapper) })
      .toEqual({ filtered: { shown: [2, 4], pressed: 'true' }, restored: [2, 4, 3, 1] })
  })

  it('keeps the other cells informative only', async () => {
    const wrapper = await mountTab()

    expect(['total', 'sales', 'competitive'].map(key => cell(wrapper, key).attributes('aria-pressed'))).toEqual([undefined, undefined, undefined])
  })

  it('still expands a contract row on click', async () => {
    const wrapper = await mountTab()

    await wrapper.findAll('[role="button"][aria-expanded]')[0]?.trigger('click')

    expect(wrapper.findAll('[role="button"][aria-expanded="true"]')).toHaveLength(1)
  })
})
