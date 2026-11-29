import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProfitMarginTab from '@/components/industry/ProfitMarginTab.vue'
import { apiRequest } from '@/services/api'
import type { ProfitMarginResult, SearchResult } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const TENGU_TYPE_ID = 29984
const PROFIT_MARGIN_ENDPOINT = `/industry/profit-margin/${TENGU_TYPE_ID}`
const TENGU: SearchResult = { typeId: TENGU_TYPE_ID, typeName: 'Tengu', isT2: true }
const INTACT_RELIC_ID = 30001
const WRECKED_RELIC_ID = 30003

const TENGU_MARGIN_RESULT: ProfitMarginResult = {
  typeId: TENGU_TYPE_ID,
  typeName: 'Tengu',
  isT2: true,
  runs: 4,
  outputQuantity: 40,
  outputPerRun: 10,
  materialCost: 100_000,
  materials: [],
  jobInstallCost: 5_000,
  jobInstallSteps: [],
  inventionCost: 26_000,
  totalCost: 131_000,
  costPerUnit: 3_275,
  invention: {
    baseProbability: 0.34,
    unknownReason: null,
    datacores: ['Datacore A'],
    datacoresCostPerAttempt: 460,
    inventor: null,
    selectedRelicTypeId: INTACT_RELIC_ID,
    relics: [
      { typeId: INTACT_RELIC_ID, name: 'Intact Hull Section', baseProbability: 0.26, runs: 20 },
      { typeId: 30002, name: 'Malfunctioning Hull Section', baseProbability: 0.21, runs: 10 },
      { typeId: WRECKED_RELIC_ID, name: 'Wrecked Hull Section', baseProbability: 0.14, runs: 3 },
    ],
    selectedDecryptorTypeId: null,
    selectedDecryptorName: 'No Decryptor',
    options: [{
      manufacturingJobs: 1,
      decryptorTypeId: null,
      decryptorName: 'No Decryptor',
      me: 2,
      te: 4,
      runs: 10,
      probability: 0.4958,
      inventionCost: 26_000,
      totalProductionCost: 131_000,
      bestMargin: 19.69,
      expectedAttempts: 0.2,
      decryptorCost: 0,
      costPerUnit: 3_275,
      costPerUnitDelta: 0,
    }],
  },
  sellPrices: {
    jitaSell: null,
    structureSell: 4_150,
    structureBuy: 4_000,
    contractSell: null,
    contractCount: null,
    jitaSellCoveragePercent: null,
    structureId: 1_035_466_617_946,
    structureName: 'Tatara Alpha',
  },
  brokerFeeRate: 0.05,
  salesTaxRate: 0.02,
  margins: {},
  dailyVolume: null,
  missingData: [],
  warnings: [],
}

function withoutRelics(): ProfitMarginResult {
  return {
    ...TENGU_MARGIN_RESULT,
    invention: { ...TENGU_MARGIN_RESULT.invention!, selectedRelicTypeId: null, relics: [] },
  }
}

async function mountTenguAnalysis(result: ProfitMarginResult = TENGU_MARGIN_RESULT): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockImplementation((path: string) => {
    if (path === `/industry/types/${TENGU_TYPE_ID}`) return Promise.resolve(TENGU)
    if (path.startsWith(PROFIT_MARGIN_ENDPOINT)) return Promise.resolve(result)
    return Promise.resolve(null)
  })
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(ProfitMarginTab, {
    global: { plugins: [i18n], stubs: { ProductSearch: true } },
    props: { initialTypeId: TENGU_TYPE_ID },
  })
  await flushPromises()
  return wrapper
}

function marginRequests(): URLSearchParams[] {
  return vi.mocked(apiRequest).mock.calls
    .map(([path]) => path)
    .filter(path => path.startsWith(PROFIT_MARGIN_ENDPOINT))
    .map(path => new URLSearchParams(path.split('?')[1] ?? ''))
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('ProfitMarginTab relic of the invention', () => {
  it('offers the three relics with the selected one for a product invented from a relic', async () => {
    const wrapper = await mountTenguAnalysis()

    const select = wrapper.find('select[data-test="relic-select"]')
    expect(select.exists()).toBe(true)
    expect(select.findAll('option')).toHaveLength(3)
    expect((select.element as HTMLSelectElement).value).toBe(String(INTACT_RELIC_ID))
  })

  it('shows no relic selector for a product invented from a blueprint', async () => {
    const wrapper = await mountTenguAnalysis(withoutRelics())

    expect(wrapper.find('select[data-test="relic-select"]').exists()).toBe(false)
  })

  it('analyzes without relic parameter first, then again with the chosen relic', async () => {
    const wrapper = await mountTenguAnalysis()

    await wrapper.find('select[data-test="relic-select"]').setValue(String(WRECKED_RELIC_ID))
    await flushPromises()

    expect(marginRequests().map(query => query.get('relicTypeId'))).toEqual([null, String(WRECKED_RELIC_ID)])
  })
})
