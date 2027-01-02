import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import StockpileItemsImportPanel from '@/components/industry/StockpileItemsImportPanel.vue'
import { apiRequest } from '@/services/api'
import type { StockpileImportPreview } from '@/stores/industry/types'
import { MERLIN_WING_SUMMARY, RIFTER_WING_ID, RIFTER_WING_SUMMARY } from '../../doctrineFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PREVIEW_URL = '/industry/stockpile-targets/items/preview'
const IMPORT_URL = '/industry/stockpile-targets/items/import'
const DOCTRINES_URL = '/industry/doctrines'
const RIFTER_TYPE_ID = 587
const MULTIPLIER = 5
const UNRESOLVED_NAME = 'Imaginary Module I'
const EFT_TEXT = '[Rifter, Fit A]\nDamage Control II\nImaginary Module I'

const PREVIEW: StockpileImportPreview = {
  stages: {
    raw_material: [],
    intermediate: [],
    component: [],
    final_product: [{ priceSource: null, typeId: RIFTER_TYPE_ID, typeName: 'Rifter', quantity: 5, unitPrice: 400000 }],
  },
  totalItems: 1,
  estimatedCost: 2000000,
  missingPriceTypeIds: [],
  unresolvedNames: [UNRESOLVED_NAME],
}

function respondByUrl(url: string): Promise<unknown> {
  if (url === PREVIEW_URL) return Promise.resolve(PREVIEW)
  if (url === IMPORT_URL) return Promise.resolve({ status: 'success', importedCount: 1, unresolvedNames: [UNRESOLVED_NAME] })
  if (url === DOCTRINES_URL) return Promise.resolve([RIFTER_WING_SUMMARY, MERLIN_WING_SUMMARY])
  return Promise.resolve([])
}

function mountPanel(locale: 'en' | 'fr' = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(StockpileItemsImportPanel, { global: { plugins: [i18n] } })
  return { wrapper, t: i18n.global.t }
}

function sentBody(url: string): unknown {
  const call = vi.mocked(apiRequest).mock.calls.find(([calledUrl]) => calledUrl === url)
  expect(call, `request to ${url}`).toBeDefined()
  return JSON.parse(String(call?.[1]?.body))
}

function buttonLabelled(wrapper: ReturnType<typeof mountPanel>['wrapper'], label: string) {
  const button = wrapper.findAll('button').find(candidate => candidate.text() === label)
  if (button === undefined) throw new Error(`button ${label} not found`)
  return button
}

async function previewEft(wrapper: ReturnType<typeof mountPanel>['wrapper'], t: ReturnType<typeof mountPanel>['t']) {
  await wrapper.find('textarea').setValue(EFT_TEXT)
  await wrapper.find('input[type="number"]').setValue(MULTIPLIER)
  await buttonLabelled(wrapper, t('industry.stockpile.import.calculate')).trigger('click')
  await flushPromises()
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(respondByUrl)
})

describe('StockpileItemsImportPanel', () => {
  it.each([['en'], ['fr']] as const)('keeps the calculate button disabled until there is a text (%s)', async locale => {
    const { wrapper, t } = mountPanel(locale)

    expect(buttonLabelled(wrapper, t('industry.stockpile.import.calculate')).attributes('disabled')).toBeDefined()

    await wrapper.find('textarea').setValue(EFT_TEXT)

    expect(buttonLabelled(wrapper, t('industry.stockpile.import.calculate')).attributes('disabled')).toBeUndefined()
  })

  it.each([[0], [1001], [1.5]])('refuses the multiplier %s', async multiplier => {
    const { wrapper, t } = mountPanel()
    await wrapper.find('textarea').setValue(EFT_TEXT)

    await wrapper.find('input[type="number"]').setValue(multiplier)

    expect(buttonLabelled(wrapper, t('industry.stockpile.import.calculate')).attributes('disabled')).toBeDefined()
  })

  it('sends the source, the text and the multiplier to the preview and lists the rows and the names left out', async () => {
    const { wrapper, t } = mountPanel()

    await previewEft(wrapper, t)

    expect(sentBody(PREVIEW_URL)).toEqual({ source: 'eft', text: EFT_TEXT, multiplier: MULTIPLIER })
    expect(wrapper.text()).toContain('Rifter')
    expect(wrapper.get('[data-testid="stockpile-items-unresolved"]').text()).toContain(UNRESOLVED_NAME)
  })

  it.each([
    ['industry.stockpile.import.addToStockpile', 'replace'],
    ['industry.stockpile.import.mergeWithExisting', 'merge'],
  ] as const)('sends the mode to the import (%s) and keeps the names left out visible after it', async (buttonKey, mode) => {
    const { wrapper, t } = mountPanel()
    await previewEft(wrapper, t)

    await buttonLabelled(wrapper, t(buttonKey)).trigger('click')
    await flushPromises()

    expect(sentBody(IMPORT_URL)).toEqual({ source: 'eft', text: EFT_TEXT, multiplier: MULTIPLIER, mode })
    expect(wrapper.get('[data-testid="stockpile-items-unresolved"]').text()).toContain(UNRESOLVED_NAME)
  })

  it('reads the doctrines only once the saved doctrine source is chosen and sends its identifier without a text', async () => {
    const { wrapper, t } = mountPanel()
    expect(vi.mocked(apiRequest).mock.calls.map(([url]) => url)).not.toContain(DOCTRINES_URL)

    await wrapper.find('select').setValue('doctrine')
    await flushPromises()
    await wrapper.findAll('select')[1].setValue(RIFTER_WING_ID)
    await wrapper.find('input[type="number"]').setValue(2)
    await buttonLabelled(wrapper, t('industry.stockpile.import.calculate')).trigger('click')
    await flushPromises()

    expect(wrapper.findAll('select')[1].findAll('option').map(option => option.text())).toContain('Merlin wing')
    expect(sentBody(PREVIEW_URL)).toEqual({ source: 'doctrine', doctrineId: RIFTER_WING_ID, multiplier: 2 })
  })

  it('drops the previous preview when the source changes', async () => {
    const { wrapper, t } = mountPanel()
    await previewEft(wrapper, t)
    expect(wrapper.text()).toContain('Rifter')

    await wrapper.find('select').setValue('multibuy')

    expect(wrapper.find('[data-testid="stockpile-items-unresolved"]').exists()).toBe(false)
    expect(wrapper.text()).toContain(t('industry.stockpile.itemsImport.empty'))
  })
})
