import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import AlertFormModal from '@/components/market/AlertFormModal.vue'
import type { StructurePrice } from '@/stores/market'
import { expectNoneOf } from '../../localeTexts'

const PERIMETER_PRICES: StructurePrice = {
  structureId: 1035466617946,
  structureName: 'Perimeter - Tranquility Trading Tower',
  sell: 1_250_000,
  buy: 1_100_000,
}

enableAutoUnmount(afterEach)

describe('AlertFormModal in french', () => {
  it('words the Jita and structure sell and buy prices and price sources in french', async () => {
    const wrapper = mount(AlertFormModal, {
      global: { plugins: [createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })], stubs: { teleport: true } },
      props: {
        visible: false,
        typeName: 'Isogen',
        typeId: 37,
        currentSellPrice: 52.5,
        currentBuyPrice: 46.875,
        structurePrices: [PERIMETER_PRICES],
      },
    })
    await wrapper.setProps({ visible: true })

    const text = wrapper.text()
    const sources = wrapper.get('option[value="jita_sell"]').element.parentElement?.textContent ?? ''

    expect(text).toMatch(/Jita.*[Vv]ente/)
    expect(text).toMatch(/Jita.*[Aa]chat/)
    expect(sources).toMatch(/Perimeter.*[Vv]ente/)
    expectNoneOf(text, ['Jita Sell', 'Jita Buy', 'Perimeter Sell', 'Perimeter Buy'])
  })
})
