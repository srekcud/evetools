import { flushPromises, mount, type DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProfitMarginTab from '@/components/industry/ProfitMarginTab.vue'
import { apiRequest } from '@/services/api'
import type { ProfitMarginInventionOption, ProfitMarginResult } from '@/stores/industry/types'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SABRE_TYPE_ID = 22456
const ATTAINMENT_DECRYPTOR_TYPE_ID = 34202
const STRUCTURE_NAME = 'Tatara Alpha'

const NO_DECRYPTOR_OPTION: ProfitMarginInventionOption = {
  manufacturingJobs: 1,
  decryptorTypeId: null,
  decryptorName: 'No Decryptor',
  me: 2,
  te: 4,
  runs: 10,
  probability: 0.34,
  inventionCost: 26_000,
  totalProductionCost: 131_000,
  bestMargin: 19.69,
  expectedAttempts: null,
  decryptorCost: null,
  costPerUnit: null,
  costPerUnitDelta: null,
}

const ATTAINMENT_OPTION: ProfitMarginInventionOption = {
  manufacturingJobs: 1,
  decryptorTypeId: ATTAINMENT_DECRYPTOR_TYPE_ID,
  decryptorName: 'Attainment Decryptor',
  me: 1,
  te: 8,
  runs: 14,
  probability: 0.612,
  inventionCost: 45_000,
  totalProductionCost: 150_000,
  bestMargin: 4.53,
  expectedAttempts: null,
  decryptorCost: null,
  costPerUnit: null,
  costPerUnitDelta: null,
}

const SABRE_MARGIN_RESULT: ProfitMarginResult = {
  typeId: SABRE_TYPE_ID,
  typeName: 'Sabre',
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
    relics: [],
    selectedRelicTypeId: null,
    baseProbability: 0.34,
    unknownReason: null,
    datacores: ['Datacore - Mechanical Engineering'],
    datacoresCostPerAttempt: null,
    inventor: null,
    selectedDecryptorTypeId: null,
    selectedDecryptorName: 'No Decryptor',
    options: [NO_DECRYPTOR_OPTION, ATTAINMENT_OPTION],
  },
  sellPrices: {
    jitaSell: null,
    structureSell: 4_150,
    structureBuy: 4_000,
    contractSell: null,
    contractCount: null,
    jitaSellCoveragePercent: null,
    structureId: 1_035_466_617_946,
    structureName: STRUCTURE_NAME,
  },
  brokerFeeRate: 0.05,
  salesTaxRate: 0.02,
  margins: {
    structureSell: { revenue: 166_000, fees: 11_620, profit: 23_380, margin: 17.85 },
    structureBuy: { revenue: 160_000, fees: 3_200, profit: 25_800, margin: 19.69 },
  },
  dailyVolume: null,
  missingData: [],
  warnings: [],
}

const ATTAINMENT_MARGIN_RESULT: ProfitMarginResult = {
  ...SABRE_MARGIN_RESULT,
  materialCost: 96_000,
  jobInstallCost: 9_000,
  inventionCost: 45_000,
  totalCost: 150_000,
  costPerUnit: 3_750,
  invention: {
    ...present(SABRE_MARGIN_RESULT.invention),
    selectedDecryptorTypeId: ATTAINMENT_DECRYPTOR_TYPE_ID,
    selectedDecryptorName: 'Attainment Decryptor',
  },
  margins: {
    structureSell: { revenue: 166_000, fees: 11_620, profit: 4_380, margin: 2.92 },
    structureBuy: { revenue: 160_000, fees: 3_200, profit: 6_800, margin: 4.53 },
  },
}

const marginLabels = en.industry.margins

function respondLikeTheServer(path: string): Promise<unknown> {
  if (path === `/industry/types/${SABRE_TYPE_ID}`) return Promise.resolve({ typeId: SABRE_TYPE_ID, typeName: 'Sabre', isT2: true })
  const decryptorChosen = path.includes(`decryptorTypeId=${ATTAINMENT_DECRYPTOR_TYPE_ID}`)
  return Promise.resolve(decryptorChosen ? ATTAINMENT_MARGIN_RESULT : SABRE_MARGIN_RESULT)
}

async function mountProfitMargin(): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockImplementation(respondLikeTheServer)
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const wrapper = mount(ProfitMarginTab, {
    global: { plugins: [i18n], stubs: { ProductSearch: true, SellMarketsCard: true } },
    props: { initialTypeId: SABRE_TYPE_ID },
  })
  await flushPromises()
  return wrapper
}

async function mountProfitMarginWithAttainmentSelected(): Promise<VueWrapper> {
  const wrapper = await mountProfitMargin()
  const attainmentRow = wrapper.findAll('tbody tr').find(row => row.text().includes('Attainment Decryptor'))
  expect(attainmentRow, 'Attainment Decryptor row').toBeDefined()
  await present(attainmentRow).trigger('click')
  await flushPromises()
  return wrapper
}

function venueRowTagged(wrapper: VueWrapper, tag: string): DOMWrapper<Element> {
  const row = wrapper.findAll('tbody tr').find(candidate => candidate.findAll('span').some(span => span.text() === tag))
  expect(row, `venue row ${tag}`).toBeDefined()
  return present(row)
}

function figuresOf(row: DOMWrapper<Element>): string[] {
  return row.findAll('td').slice(2, 6).map(cell => cell.text())
}

function costSummaryAmount(wrapper: VueWrapper, label: string): string {
  const cell = wrapper.findAll('div.grid-cols-4 > div').find(candidate => candidate.find('div').text() === label)
  expect(cell, `cost summary ${label}`).toBeDefined()
  return present(present(cell).findAll('div')[1]).text()
}

beforeEach(() => {
  setActivePinia(createPinia())
})

describe('ProfitMarginTab without a selected decryptor', () => {
  it('shows the invention cost of the analysis as is, the T1 copies being part of each invention attempt', async () => {
    const wrapper = await mountProfitMargin()

    expect(costSummaryAmount(wrapper, marginLabels.inventionCostLabel)).toBe('26.00 K')
  })
})

describe('ProfitMarginTab with a selected decryptor', () => {
  it('shows the sale to the structure buy order with the sales tax only and the sell order with the broker fee too', async () => {
    const wrapper = await mountProfitMarginWithAttainmentSelected()

    expect(figuresOf(venueRowTagged(wrapper, marginLabels.instantSellTag))).toEqual(['160.00 K', '-3.20 K', '+6.80 K', '+4.5%'])
    expect(figuresOf(venueRowTagged(wrapper, marginLabels.undercutTag))).toEqual(['166.00 K', '-11.62 K', '+4.38 K', '+2.9%'])
  })

  it('ranks the sale to the structure buy order as the best venue once its broker fee is left out', async () => {
    const wrapper = await mountProfitMarginWithAttainmentSelected()

    expect(venueRowTagged(wrapper, marginLabels.instantSellTag).text()).toContain(marginLabels.best)
    expect(venueRowTagged(wrapper, marginLabels.undercutTag).text()).not.toContain(marginLabels.best)
    expect(wrapper.text()).toContain(`${STRUCTURE_NAME} (${marginLabels.instantSellTag})`)
  })
})
