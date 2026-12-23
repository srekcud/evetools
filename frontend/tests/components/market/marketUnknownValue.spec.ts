import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import MarketResultsTable from '@/components/market/MarketResultsTable.vue'
import PriceComparisonTable from '@/components/market/PriceComparisonTable.vue'

const UNKNOWN_TEXT = '?Unknown value'
const TRITANIUM_TYPE_ID = 34
const PYERITE_TYPE_ID = 35

const UNPRICED_ITEM = { typeId: TRITANIUM_TYPE_ID, typeName: 'Tritanium', jitaSell: null, jitaBuy: null, spread: null, avgDailyVolume: 1_000, change30d: null }
const FLAT_SPREAD_ITEM = { typeId: PYERITE_TYPE_ID, typeName: 'Pyerite', jitaSell: 100, jitaBuy: 100, spread: 0, avgDailyVolume: 1_000, change30d: 0 }

function i18n() {
  return createI18n({ legacy: false, locale: 'en', messages: { en } })
}

enableAutoUnmount(afterEach)

describe('MarketResultsTable absent prices', () => {
  function mountTable() {
    setActivePinia(createPinia())
    return mount(MarketResultsTable, {
      props: { items: [UNPRICED_ITEM, FLAT_SPREAD_ITEM] },
      global: { plugins: [i18n()], stubs: { OpenInGameButton: true } },
    })
  }

  it('shows the Jita prices and the spread as unknown, never ---', () => {
    const cells = mountTable().findAll('tbody tr')[0].findAll('td')

    expect([cells[1].text(), cells[2].text(), cells[3].text()]).toEqual([UNKNOWN_TEXT, UNKNOWN_TEXT, UNKNOWN_TEXT])
  })

  it('shows a flat spread as an explicit zero percent', () => {
    const cells = mountTable().findAll('tbody tr')[1].findAll('td')

    expect(cells[3].text()).toBe('0.0%')
  })
})

describe('PriceComparisonTable absent prices', () => {
  function mountComparison(props: { jitaSell: number | null; jitaBuy: number | null; structureSell: number | null; structureBuy: number | null }) {
    return mount(PriceComparisonTable, { props, global: { plugins: [i18n()] } })
  }

  it('shows every price, spread and difference as unknown when nothing is priced, never --, --- or N/A', () => {
    const wrapper = mountComparison({ jitaSell: null, jitaBuy: null, structureSell: null, structureBuy: null })

    expect(wrapper.text()).not.toMatch(/--|N\/A/)
    expect(wrapper.findAll('[title="Unknown value"]')).toHaveLength(6)
  })

  it('shows nothing unknown when the four prices are known', () => {
    const wrapper = mountComparison({ jitaSell: 100, jitaBuy: 80, structureSell: 90, structureBuy: 70 })

    expect(wrapper.findAll('[title="Unknown value"]')).toHaveLength(0)
  })

  it('shows the difference as unknown when the Jita price is zero', () => {
    const wrapper = mountComparison({ jitaSell: 0, jitaBuy: 80, structureSell: 90, structureBuy: 70 })

    const differenceCells = wrapper.findAll('tbody tr')[2].findAll('td')
    expect(differenceCells[1].text()).toBe(UNKNOWN_TEXT)
  })
})
