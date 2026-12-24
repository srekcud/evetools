import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import AppraisalResultsTable, { type MergedItem } from '@/components/appraisal/AppraisalResultsTable.vue'
import { expectNoneOf } from '../../localeTexts'

const TRITANIUM_ITEM: MergedItem = {
  typeId: 34,
  typeName: 'Tritanium',
  quantity: 12_500,
  volume: 0.01,
  totalVolume: 125,
  sellPrice: 5.35,
  sellPriceWeighted: 5.4,
  sellTotal: 66_875,
  sellTotalWeighted: 67_500,
  sellCoverage: 1,
  buyPrice: 4.95,
  buyPriceWeighted: 4.9,
  buyTotal: 61_875,
  buyTotalWeighted: 61_250,
  buyCoverage: 1,
  avgDailyVolume: 9_400_000,
  jitaWithImport: 68_900,
  structureTotal: 69_300,
  structureCoverage: 1,
  structureCoverageQty: 12_500,
  bestLocation: 'jita',
}

enableAutoUnmount(afterEach)

describe('AppraisalResultsTable in french', () => {
  it('labels the sell and buy rows and the item count in french, in the rows and in the footer', () => {
    const wrapper = mount(AppraisalResultsTable, {
      global: { plugins: [createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })], stubs: { OpenInGameButton: true } },
      props: {
        items: [TRITANIUM_ITEM],
        hasStructureResults: true,
        shortStructureName: 'C-J6MT',
        itemCount: 1,
        jitaItemCount: 1,
        structureItemCount: 0,
        totalVolume: 125,
        sellValue: 67_500,
        sellValueBest: 66_875,
        buyValue: 61_250,
        buyValueBest: 61_875,
        jitaPlusTransport: 68_900,
        structureTotal: 69_300,
        bestPrice: 68_900,
        lowCoverageItems: 0,
        hasSellTotalWeighted: true,
        hasBuyTotalWeighted: true,
      },
    })

    const rowText = wrapper.get('tbody').text()
    const footerText = wrapper.get('tfoot').text()
    const text = wrapper.text()

    expect(rowText).toMatch(/Vente/)
    expect(rowText).toMatch(/Achat/)
    expect(footerText).toMatch(/Vente/)
    expect(footerText).toMatch(/Achat/)
    expectNoneOf(rowText, ['Sell', 'Buy'])
    expectNoneOf(footerText, ['Sell', 'Buy'])
    expectNoneOf(text, ['Items ('])
  })
})
