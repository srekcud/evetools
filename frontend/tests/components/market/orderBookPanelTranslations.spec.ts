import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import OrderBookPanel from '@/components/market/OrderBookPanel.vue'
import type { MarketOrder } from '@/stores/market'
import { expectNoneOf } from '../../localeTexts'

const JITA_SELL_ORDERS: MarketOrder[] = [{ price: 5.12, volume: 1_200_000 }, { price: 5.15, volume: 800_000 }]
const JITA_BUY_ORDERS: MarketOrder[] = [{ price: 4.98, volume: 2_500_000 }]
const STRUCTURE_SELL_ORDERS: MarketOrder[] = [{ price: 5.6, volume: 90_000 }]
const STRUCTURE_BUY_ORDERS: MarketOrder[] = [{ price: 4.4, volume: 350_000 }]
const TABLES_WITH_STRUCTURE = 4

enableAutoUnmount(afterEach)

describe('OrderBookPanel in french', () => {
  it('heads the price column of each of the four order tables in french', () => {
    const wrapper = mount(OrderBookPanel, {
      global: { plugins: [createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })] },
      props: {
        sellOrders: JITA_SELL_ORDERS,
        buyOrders: JITA_BUY_ORDERS,
        structureSellOrders: STRUCTURE_SELL_ORDERS,
        structureBuyOrders: STRUCTURE_BUY_ORDERS,
        hasStructure: true,
        structureName: 'Perimeter - Tranquility Trading Tower',
      },
    })

    const headers = wrapper.findAll('thead th').map(header => header.text())
    const priceHeaders = headers.filter((_, index) => index % 2 === 0)

    expect(headers).toHaveLength(TABLES_WITH_STRUCTURE * 2)
    expect(priceHeaders.map(header => /^Prix/.test(header))).toEqual([true, true, true, true])
    expectNoneOf(headers.join(' '), ['Price'])
  })
})
