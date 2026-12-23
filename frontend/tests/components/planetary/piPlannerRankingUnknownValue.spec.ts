import { enableAutoUnmount } from '@vue/test-utils'
import en from '@/i18n/locales/en.json'
import {
  BROADCAST_NODE,
  RANKING_CATALOG,
  RANKING_INPUT_A,
  RANKING_MARKET,
  RANKING_PRODUCT_B,
  withSellPrices,
} from '../../planetaryPlannerFixtures'
import { cellOf, mountRanking } from '../../planetaryRankingHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const UNKNOWN_TEXT = '?Unknown value'

describe('PiPlannerRanking absent figures', () => {
  it('shows the margin as unknown with the unknown cost as reason when a price of the chain is missing', async () => {
    const { wrapper } = await mountRanking({ catalog: withSellPrices(RANKING_CATALOG, { [RANKING_INPUT_A]: null }), market: RANKING_MARKET })

    const margin = cellOf(wrapper, RANKING_PRODUCT_B, 'ranking-margin')
    expect(margin.text()).toBe(`${UNKNOWN_TEXT}: ${en.pi.planner.ranking.status.costUnknown}`)
    expect(margin.get('[title]').attributes('title')).toBe(en.pi.planner.ranking.status.costUnknown)
  })

  it('shows the weekly purchases as unknown when a price of the chain is missing', async () => {
    const { wrapper } = await mountRanking({ catalog: withSellPrices(RANKING_CATALOG, { [RANKING_INPUT_A]: null }), market: RANKING_MARKET })

    expect(cellOf(wrapper, RANKING_PRODUCT_B, 'ranking-purchases').text()).toBe(UNKNOWN_TEXT)
  })

  it('shows the trend of a product absent from the market as unknown', async () => {
    const { wrapper } = await mountRanking()

    expect(cellOf(wrapper, BROADCAST_NODE, 'ranking-trend').text()).toBe(UNKNOWN_TEXT)
  })
})
