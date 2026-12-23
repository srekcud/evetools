import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import AppraisalResultsTable from '@/components/appraisal/AppraisalResultsTable.vue'

const QUANTITY_FOOTER_COLUMN = 1
const UNIT_PRICE_FOOTER_COLUMN = 3

describe('AppraisalResultsTable footer', () => {
  it('shows the cells without a total as unknown values, never --', () => {
    const wrapper = mount(AppraisalResultsTable, {
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })], stubs: { OpenInGameButton: true } },
      props: {
        items: [],
        hasStructureResults: false,
        shortStructureName: 'C-J6MT',
        itemCount: 0,
        jitaItemCount: 0,
        structureItemCount: 0,
        totalVolume: 0,
        sellValue: 0,
        sellValueBest: 0,
        buyValue: 0,
        buyValueBest: 0,
        jitaPlusTransport: null,
        structureTotal: null,
        bestPrice: null,
        lowCoverageItems: 0,
        hasSellTotalWeighted: false,
        hasBuyTotalWeighted: false,
      },
    })

    const footerCells = wrapper.findAll('tfoot td')
    expect(footerCells[QUANTITY_FOOTER_COLUMN].text()).toBe('?Unknown value')
    expect(footerCells[UNIT_PRICE_FOOTER_COLUMN].text()).toBe('?Unknown value')
    expect(wrapper.get('tfoot').text()).not.toContain('--')
  })
})
