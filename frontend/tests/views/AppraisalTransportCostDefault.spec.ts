import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Appraisal from '@/views/Appraisal.vue'
import { apiRequest } from '@/services/api'
import { useAppraisalHandoffStore } from '@/stores/appraisalHandoff'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SETTINGS_ENDPOINT = '/industry/settings'
const PARSE_ENDPOINT = '/shopping-list/parse'
const APPRAISE_ENDPOINT = '/shopping-list/appraise'
const SAVED_RATE_PER_M3 = 1250
const DEFAULT_RATE_PER_M3 = 800
const HANDED_OVER_TEXT = 'Tritanium\t1250000'

const APPRAISAL_RESPONSE = {
  items: [
    {
      typeId: 34, typeName: 'Tritanium', quantity: 1_250_000, volume: 0.01, totalVolume: 12_500,
      sellPrice: 4.12, sellTotal: 5_150_000, buyPrice: 3.95, buyTotal: 4_937_500,
      sellPriceWeighted: null, sellTotalWeighted: null, buyPriceWeighted: null, buyTotalWeighted: null,
      sellCoverage: null, buyCoverage: null, avgDailyVolume: 9_800_000,
    },
  ],
  notFound: [],
  totals: { sellTotal: 5_150_000, buyTotal: 4_937_500, volume: 12_500, sellTotalWeighted: null, buyTotalWeighted: null },
  priceError: null,
  missingVolumeTypeIds: [],
}

const SHOPPING_RESPONSE = {
  items: [
    {
      typeId: 34, typeName: 'Tritanium', quantity: 1_250_000, totalVolume: 12_500,
      jitaTotal: 5_150_000, jitaWithImport: 5_250_000, structureTotal: 5_300_000, structureUnitPrice: 4.24, bestLocation: 'jita',
    },
  ],
  notFound: [],
  totals: { jitaWithImport: 5_250_000, structure: 5_300_000, best: 5_250_000, volume: 12_500 },
  transportCostPerM3: 800,
  structureId: null,
  structureName: null,
  priceError: null,
  structureAccessible: true,
  structureFromCache: false,
  structureLastSync: null,
}

async function mountAppraisal(): Promise<VueWrapper> {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(Appraisal, {
    global: {
      plugins: [i18n],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        ErrorBanner: true,
        AppraisalInputPanel: true,
        AppraisalResultsTable: true,
        AppraisalActions: true,
        MissingVolumeWarning: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

function transportCostInput(wrapper: VueWrapper): HTMLInputElement {
  return wrapper.get('input[inputmode="decimal"]').element as HTMLInputElement
}

function parseRequestTransportCost(): number {
  const call = vi.mocked(apiRequest).mock.calls.find(([endpoint]) => endpoint === PARSE_ENDPOINT)
  return JSON.parse(String(call?.[1]?.body)).transportCost
}

function stubSettings(exportCostPerM3: number | Error): void {
  vi.mocked(apiRequest).mockImplementation(async (path: string) => {
    if (path === SETTINGS_ENDPOINT) {
      if (exportCostPerM3 instanceof Error) throw exportCostPerM3
      return { exportCostPerM3 }
    }
    if (path === APPRAISE_ENDPOINT) return APPRAISAL_RESPONSE
    if (path === PARSE_ENDPOINT) return SHOPPING_RESPONSE
    return []
  })
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  useAppraisalHandoffStore().send(HANDED_OVER_TEXT)
  vi.mocked(apiRequest).mockReset()
})

describe('Appraisal transport cost default', () => {
  it('starts from the saved Jita to capital rate of the user', async () => {
    stubSettings(SAVED_RATE_PER_M3)

    const wrapper = await mountAppraisal()

    expect(transportCostInput(wrapper).value).toBe(String(SAVED_RATE_PER_M3))
  })

  it('starts from 800 ISK/m³ when the settings cannot be read', async () => {
    stubSettings(new Error('settings unavailable'))
    vi.spyOn(console, 'error').mockImplementation(() => undefined)

    const wrapper = await mountAppraisal()

    expect(transportCostInput(wrapper).value).toBe(String(DEFAULT_RATE_PER_M3))
  })

  it('lets the user change the rate for a request', async () => {
    stubSettings(SAVED_RATE_PER_M3)
    const wrapper = await mountAppraisal()

    await wrapper.get('input[inputmode="decimal"]').setValue('1500')

    expect(transportCostInput(wrapper).value).toBe('1500')
  })

  it('appraises a handed over text with the saved rate', async () => {
    stubSettings(SAVED_RATE_PER_M3)

    await mountAppraisal()

    expect(parseRequestTransportCost()).toBe(SAVED_RATE_PER_M3)
  })
})
