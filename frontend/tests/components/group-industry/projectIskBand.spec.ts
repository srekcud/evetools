import { buildIskBand, type IskBandCell, type IskBandInput } from '@/components/group-industry/projectIskBand'
import type { Distribution, SellForecast, SellForecastMarket, SellForecastProduct, UnclaimedStockLine } from '@/stores/group-industry/types'
import { bomLineOf, stationQuantity, typeQuantities, TRITANIUM, ZYDRINE } from './projectFlowFixtures'

const STRUCTURE_NAME = 'Perimeter - Tranquility Trade Hub'

function distributionOf(fields: Partial<Distribution> = {}): Distribution {
  const merged: Omit<Distribution, 'committedCost'> = {
    id: 'distribution',
    totalRevenue: 0,
    brokerFee: null,
    salesTax: null,
    netRevenue: null,
    totalProjectCost: 1_000,
    marginPercent: null,
    awaitingSales: true,
    unsoldProducts: [],
    projectedMarginPercent: null,
    members: [],
    marketRevenue: 0,
    contractRevenue: 0,
    contractFees: null,
    unmatchedSales: [],
    breakEvenPerUnit: null,
    breakEvenUnknownReason: null,
    costPerUnit: null,
    costPerUnitUnknownReason: null,
    surplusStored: false,
    storedSurplusValue: null,
    unclaimedStockLines: [],
    ...fields,
  }
  return { ...merged, committedCost: 'committedCost' in fields ? (fields.committedCost ?? null) : merged.totalProjectCost }
}

function unclaimedLines(count: number): UnclaimedStockLine[] {
  return Array.from({ length: count }, (_, index) => ({ bomLineId: `line-${index}`, typeId: 34 + index, typeName: `Type ${index}`, quantity: 10 + index }))
}

function forecastOf(fields: Partial<SellForecast['totals']> = {}, structure: boolean = false): SellForecast {
  return {
    projectId: 'project',
    sellStructure: structure ? { id: 1, name: STRUCTURE_NAME } : null,
    products: [],
    totals: {
      structureNetRevenue: 5_000,
      jitaNetRevenue: 4_000,
      structureUnknownProductCount: 0,
      jitaUnknownProductCount: 0,
      remainingCost: 500,
      remainingCostUnknownLineCount: 0, undeclaredConsumptionValue: 0, undeclaredConsumption: [],
      structureProfit: 4_500,
      jitaProfit: 3_500,
      structureTransportCost: 0,
      jitaTransportCost: 0,
      structureTransportUnknownProductCount: 0,
      jitaTransportUnknownProductCount: 0,
      ...fields,
    },
  }
}

function marketOf(daysToSell: number | null): SellForecastMarket {
  return { name: 'market', unitPrice: 100, coveragePercent: 100, feeRate: 0.02, netUnitPrice: 98, netRevenue: 980, transportCost: 0, daysToSell }
}

function productOf(typeId: number, structureDays: number | null | 'none', jitaDays: number | null): SellForecastProduct {
  return {
    typeId,
    typeName: `Product ${typeId}`,
    quantity: 10,
    structure: structureDays === 'none' ? null : marketOf(structureDays),
    jita: marketOf(jitaDays),
  }
}

function slowForecastOf(products: SellForecastProduct[], structure: boolean = true, totals: Partial<SellForecast['totals']> = {}): SellForecast {
  return { ...forecastOf(totals, structure), products }
}

function inputOf(fields: Partial<IskBandInput> = {}): IskBandInput {
  return {
    distribution: distributionOf(),
    quantities: [],
    bomItems: [],
    forecast: forecastOf(),
    personalUse: false,
    ...fields,
  }
}

function cellOf(input: IskBandInput, key: IskBandCell['key']): IskBandCell {
  const cell = buildIskBand(input).cells.find(candidate => candidate.key === key)
  if (cell === undefined) throw new Error(`cell ${key} missing`)
  return cell
}

function keysOf(input: IskBandInput): string[] {
  return buildIskBand(input).cells.map(cell => cell.key)
}

describe('project ISK band', () => {
  describe('committed', () => {
    it('is the cost the project engaged so far, as a known figure', () => {
      expect(cellOf(inputOf(), 'committed')).toMatchObject({ amount: 1_000, estimate: false })
    })

    it('is unknown when the engaged cost is unknown, never zero', () => {
      const input = inputOf({ distribution: distributionOf({ totalProjectCost: null }) })

      expect(cellOf(input, 'committed').amount).toBeNull()
    })

    it('is unknown while the distribution is not loaded', () => {
      expect(cellOf(inputOf({ distribution: null }), 'committed').amount).toBeNull()
    })

    it('is unknown when the answer is not a distribution, whatever else it carries', () => {
      const notADistribution = { totalProjectCost: 1_000 } as unknown as Distribution

      expect(cellOf(inputOf({ distribution: notADistribution }), 'committed').amount).toBeNull()
      expect(cellOf(inputOf({ distribution: [] as unknown as Distribution }), 'committed').amount).toBeNull()
    })
  })

  describe('on site', () => {
    const bomItems = [
      bomLineOf({ id: 'a', ...TRITANIUM, estimatedPrice: 5 }),
      bomLineOf({ id: 'b', ...ZYDRINE, estimatedPrice: 1_000 }),
    ]

    it('values what the stations hold at the estimated price of the lines', () => {
      const quantities = [
        typeQuantities(TRITANIUM, [stationQuantity({ locationId: 1, stationName: 'A', onSite: 100 }), stationQuantity({ locationId: 2, stationName: 'B', onSite: 50 })]),
        typeQuantities(ZYDRINE, [stationQuantity({ locationId: 1, stationName: 'A', onSite: 2 })]),
      ]

      expect(cellOf(inputOf({ quantities, bomItems }), 'onSite')).toMatchObject({ amount: 100 * 5 + 50 * 5 + 2 * 1_000, estimate: false })
    })

    it('is a known zero when nothing is on site', () => {
      const quantities = [typeQuantities(TRITANIUM, [stationQuantity({ locationId: 1, stationName: 'A', onSite: 0 })])]

      expect(cellOf(inputOf({ quantities, bomItems }), 'onSite').amount).toBe(0)
    })

    it('is unknown when a station quantity is unknown', () => {
      const quantities = [typeQuantities(TRITANIUM, [stationQuantity({ locationId: 1, stationName: 'A', onSite: null })])]

      expect(cellOf(inputOf({ quantities, bomItems }), 'onSite').amount).toBeNull()
    })

    it('is unknown when the stations of a type are unknown', () => {
      const quantities = [typeQuantities(TRITANIUM, null, 'plan_unavailable')]

      expect(cellOf(inputOf({ quantities, bomItems }), 'onSite').amount).toBeNull()
    })

    it('is unknown when what is on site has no estimated price', () => {
      const quantities = [typeQuantities(TRITANIUM, [stationQuantity({ locationId: 1, stationName: 'A', onSite: 10 })])]
      const unpriced = [bomLineOf({ id: 'a', ...TRITANIUM, estimatedPrice: null })]

      expect(cellOf(inputOf({ quantities, bomItems: unpriced }), 'onSite').amount).toBeNull()
    })

    it('is unknown when the quantities could not be read', () => {
      expect(cellOf(inputOf({ quantities: null, bomItems }), 'onSite').amount).toBeNull()
    })

    it('takes the price of the material line when a job line of the same type has none', () => {
      const quantities = [typeQuantities(TRITANIUM, [stationQuantity({ locationId: 1, stationName: 'A', onSite: 10 })])]
      const lines = [
        bomLineOf({ id: 'job', ...TRITANIUM, isJob: true, estimatedPrice: null }),
        bomLineOf({ id: 'material', ...TRITANIUM, estimatedPrice: 5 }),
      ]

      expect(cellOf(inputOf({ quantities, bomItems: lines }), 'onSite').amount).toBe(50)
    })
  })

  describe('expected or cashed', () => {
    it('shows the forecast net revenue as a dashed estimate on Jita while nothing is sold', () => {
      const band = buildIskBand(inputOf())

      expect(band.cells.map(cell => cell.key)).toContain('expected')
      expect(band.cells.map(cell => cell.key)).not.toContain('cashed')
      expect(cellOf(inputOf(), 'expected')).toMatchObject({ amount: 4_000, estimate: true })
    })

    it('uses the sell structure forecast when the project has one', () => {
      const input = inputOf({ forecast: forecastOf({}, true) })

      expect(cellOf(input, 'expected')).toMatchObject({ amount: 5_000, estimate: true, market: STRUCTURE_NAME })
    })

    it('names no market on the Jita forecast', () => {
      expect(cellOf(inputOf(), 'expected').market).toBeNull()
    })

    it('is unknown when the forecast revenue is unknown', () => {
      const input = inputOf({ forecast: forecastOf({ jitaNetRevenue: null }) })

      expect(cellOf(input, 'expected')).toMatchObject({ amount: null })
    })

    it('is unknown when the forecast is not available', () => {
      expect(cellOf(inputOf({ forecast: null }), 'expected').amount).toBeNull()
    })

    it('shows the net revenue as a known figure once a sale is recorded', () => {
      const input = inputOf({ distribution: distributionOf({ awaitingSales: false, netRevenue: 3_000, totalRevenue: 3_200 }) })

      expect(keysOf(input)).toContain('cashed')
      expect(keysOf(input)).not.toContain('expected')
      expect(cellOf(input, 'cashed')).toMatchObject({ amount: 3_000, estimate: false })
    })

    it('shows an unknown cashed figure when the net revenue is unknown', () => {
      const input = inputOf({ distribution: distributionOf({ awaitingSales: false, netRevenue: null, totalRevenue: 3_200 }) })

      expect(cellOf(input, 'cashed').amount).toBeNull()
    })

    it('counts the unsold products beside the cashed figure', () => {
      const input = inputOf({
        distribution: distributionOf({ awaitingSales: false, netRevenue: 3_000, unsoldProducts: [{ typeId: 1, typeName: 'Ishtar', unsoldQuantity: 4, lastUnitPrice: null }] }),
      })

      expect(cellOf(input, 'cashed').unsoldProductCount).toBe(1)
    })
  })

  describe('slow sale', () => {
    const JITA_NET_REVENUE = 19_330_000_000

    function slowSaleOf(products: SellForecastProduct[], structure: boolean = true) {
      const forecast = slowForecastOf(products, structure, { jitaNetRevenue: JITA_NET_REVENUE })
      return cellOf(inputOf({ forecast }), 'expected').slowSale
    }

    it('warns when the sell structure takes 450 days while Jita takes 11 days', () => {
      expect(slowSaleOf([productOf(1, 450, 11)])).toEqual({ structureDays: 450, jitaDays: 11, jitaNetRevenue: JITA_NET_REVENUE })
    })

    it('does not warn when the sell structure sells in 14 days exactly', () => {
      expect(slowSaleOf([productOf(1, 14, 3)])).toBeNull()
    })

    it('warns when the sell structure takes just over 14 days', () => {
      expect(slowSaleOf([productOf(1, 15, 3)])).toEqual({ structureDays: 15, jitaDays: 3, jitaNetRevenue: JITA_NET_REVENUE })
    })

    it('does not warn when the sell structure sells in 10 days', () => {
      expect(slowSaleOf([productOf(1, 10, 2)])).toBeNull()
    })

    it('does not warn when Jita is slower than the sell structure', () => {
      expect(slowSaleOf([productOf(1, 30, 40)])).toBeNull()
    })

    it('does not warn when Jita is exactly as slow as the sell structure', () => {
      expect(slowSaleOf([productOf(1, 30, 30)])).toBeNull()
    })

    it('warns without a Jita figure when no Jita delay is known', () => {
      expect(slowSaleOf([productOf(1, 450, null)])).toEqual({ structureDays: 450, jitaDays: null, jitaNetRevenue: JITA_NET_REVENUE })
    })

    it('keeps an unknown Jita net revenue as null', () => {
      const forecast = slowForecastOf([productOf(1, 450, 11)], true, { jitaNetRevenue: null })

      expect(cellOf(inputOf({ forecast }), 'expected').slowSale).toEqual({ structureDays: 450, jitaDays: 11, jitaNetRevenue: null })
    })

    it('takes the slowest product on each market', () => {
      expect(slowSaleOf([productOf(1, 450, 5), productOf(2, 5, 11), productOf(3, 20, 8)])).toEqual({ structureDays: 450, jitaDays: 11, jitaNetRevenue: JITA_NET_REVENUE })
    })

    it('ignores products without a structure or without a known structure delay', () => {
      expect(slowSaleOf([productOf(1, 'none', 4), productOf(2, null, 4), productOf(3, 20, 4)])).toEqual({ structureDays: 20, jitaDays: 4, jitaNetRevenue: JITA_NET_REVENUE })
    })

    it('does not warn when no structure delay is known', () => {
      expect(slowSaleOf([productOf(1, null, 90), productOf(2, 'none', 90)])).toBeNull()
    })

    it('does not warn when the forecast has no product', () => {
      expect(slowSaleOf([])).toBeNull()
    })

    it('does not warn when the project sells on Jita only, however slow Jita is', () => {
      expect(slowSaleOf([productOf(1, 450, 60)], false)).toBeNull()
    })

    it('does not warn while the forecast is not available', () => {
      expect(cellOf(inputOf({ forecast: null }), 'expected').slowSale).toBeNull()
    })

    it('is carried by no other cell, even once the sale is recorded', () => {
      const forecast = slowForecastOf([productOf(1, 450, 11)])
      const awaiting = buildIskBand(inputOf({ forecast })).cells.filter(cell => cell.key !== 'expected')
      const sold = buildIskBand(inputOf({ forecast, distribution: distributionOf({ awaitingSales: false, netRevenue: 3_000 }) })).cells

      expect(awaiting.map(cell => cell.slowSale)).toEqual([null, null, null])
      expect(sold.map(cell => cell.slowSale)).toEqual([null, null, null, null])
    })

    it('is carried by no cell of a personal use project', () => {
      const forecast = slowForecastOf([productOf(1, 450, 11)])
      const cells = buildIskBand(inputOf({ forecast, personalUse: true, distribution: distributionOf({ costPerUnit: 250 }) })).cells

      expect(cells.map(cell => cell.slowSale)).toEqual([null, null, null])
    })
  })

  describe('profit', () => {
    it('is an estimate built from the forecast profit and the committed cost while nothing is sold', () => {
      expect(cellOf(inputOf(), 'profit')).toMatchObject({ amount: 3_500 - 1_000, estimate: true })
    })

    it('follows the sell structure forecast when the project has one', () => {
      const input = inputOf({ forecast: forecastOf({}, true) })

      expect(cellOf(input, 'profit').amount).toBe(4_500 - 1_000)
    })

    it('is unknown when the committed cost is unknown', () => {
      const input = inputOf({ distribution: distributionOf({ totalProjectCost: null }) })

      expect(cellOf(input, 'profit').amount).toBeNull()
    })

    it('is unknown when the forecast profit is unknown', () => {
      const input = inputOf({ forecast: forecastOf({ jitaProfit: null, structureTransportCost: 0, jitaTransportCost: 0, structureTransportUnknownProductCount: 0, jitaTransportUnknownProductCount: 0 }) })

      expect(cellOf(input, 'profit').amount).toBeNull()
    })

    it('is a provisional estimate while products remain unsold', () => {
      const input = inputOf({
        distribution: distributionOf({ awaitingSales: false, netRevenue: 3_000, unsoldProducts: [{ typeId: 1, typeName: 'Ishtar', unsoldQuantity: 4, lastUnitPrice: null }] }),
      })

      expect(cellOf(input, 'profit')).toMatchObject({ amount: 3_000 - 1_000, estimate: true, provisional: true })
    })

    it('is a known figure once everything is sold', () => {
      const input = inputOf({ distribution: distributionOf({ awaitingSales: false, netRevenue: 3_000 }) })

      expect(cellOf(input, 'profit')).toMatchObject({ amount: 2_000, estimate: false, provisional: false })
    })

    it('can be a known loss', () => {
      const input = inputOf({ distribution: distributionOf({ awaitingSales: false, netRevenue: 400 }) })

      expect(cellOf(input, 'profit').amount).toBe(-600)
    })

    it('is unknown once sold when the net revenue is unknown', () => {
      const input = inputOf({ distribution: distributionOf({ awaitingSales: false, netRevenue: null }) })

      expect(cellOf(input, 'profit').amount).toBeNull()
    })
  })

  describe('personal use', () => {
    it('has no sale: committed, on site and the cost per unit only', () => {
      const input = inputOf({ personalUse: true, distribution: distributionOf({ costPerUnit: 250 }) })

      expect(keysOf(input)).toEqual(['committed', 'onSite', 'costPerUnit'])
      expect(cellOf(input, 'costPerUnit')).toMatchObject({ amount: 250, estimate: true })
    })

    it('shows an unknown cost per unit when the distribution gives none', () => {
      const input = inputOf({ personalUse: true, distribution: distributionOf({ costPerUnit: null }) })

      expect(cellOf(input, 'costPerUnit').amount).toBeNull()
    })
  })

  describe('unclaimed container stock', () => {
    const ISHTAR_UNSOLD = [{ typeId: 12005, typeName: 'Ishtar', unsoldQuantity: 4, lastUnitPrice: null }]

    it('reads the committed cost of the distribution before the total cost, which stays unknown', () => {
      const input = inputOf({ distribution: distributionOf({ totalProjectCost: null, committedCost: 1_000, unclaimedStockLines: unclaimedLines(1) }) })

      expect(cellOf(input, 'committed')).toMatchObject({ amount: 1_000, estimate: true, pendingStockLineCount: 1 })
    })

    it('falls back on the total cost when an older payload carries no committed cost', () => {
      const olderPayload: Partial<Distribution> = distributionOf({ totalProjectCost: 1_750 })
      delete olderPayload.committedCost
      const input = inputOf({ distribution: olderPayload as Distribution })

      expect(cellOf(input, 'committed')).toMatchObject({ amount: 1_750, estimate: false, pendingStockLineCount: 0 })
    })

    it('shows a known zero committed cost as a lower bound beside the number of unclaimed lines', () => {
      const input = inputOf({ distribution: distributionOf({ totalProjectCost: null, committedCost: 0, unclaimedStockLines: unclaimedLines(76) }) })

      expect(cellOf(input, 'committed')).toMatchObject({ amount: 0, estimate: true, pendingStockLineCount: 76 })
      expect(cellOf(input, 'onSite').pendingStockLineCount).toBe(0)
      expect(cellOf(input, 'expected').pendingStockLineCount).toBe(0)
    })

    it('builds the profit awaiting sales from the committed cost and flags the unclaimed lines', () => {
      const input = inputOf({ forecast: forecastOf({}, true), distribution: distributionOf({ totalProjectCost: null, committedCost: 1_000, unclaimedStockLines: unclaimedLines(1) }) })

      expect(cellOf(input, 'profit')).toMatchObject({ amount: 4_500 - 1_000, estimate: true, provisional: false, pendingStockLineCount: 1 })
    })

    it('builds the profit once sold from the net revenue and the committed cost and flags the unclaimed lines', () => {
      const input = inputOf({
        distribution: distributionOf({ awaitingSales: false, netRevenue: 4_750, totalProjectCost: null, committedCost: 3_200, unclaimedStockLines: unclaimedLines(3) }),
      })

      expect(cellOf(input, 'profit')).toMatchObject({ amount: 4_750 - 3_200, estimate: true, provisional: false, pendingStockLineCount: 3 })
    })

    it('keeps the profit provisional while products remain unsold and still counts the unclaimed lines', () => {
      const input = inputOf({
        distribution: distributionOf({ awaitingSales: false, netRevenue: 3_000, unsoldProducts: ISHTAR_UNSOLD, totalProjectCost: null, committedCost: 1_200, unclaimedStockLines: unclaimedLines(2) }),
      })

      expect(cellOf(input, 'profit')).toMatchObject({ amount: 3_000 - 1_200, estimate: true, provisional: true, pendingStockLineCount: 2 })
    })

    it('flags the unclaimed lines on the committed cell of a personal use project and leaves the cost per unit alone', () => {
      const input = inputOf({
        personalUse: true,
        distribution: distributionOf({ totalProjectCost: null, committedCost: 2_300, costPerUnit: null, unclaimedStockLines: unclaimedLines(2) }),
      })

      expect(cellOf(input, 'committed')).toMatchObject({ amount: 2_300, estimate: true, pendingStockLineCount: 2 })
      expect(cellOf(input, 'costPerUnit')).toMatchObject({ amount: null, estimate: true, pendingStockLineCount: 0 })
    })

    it('is identical to the band without unclaimed stock when no line is unclaimed', () => {
      const input = inputOf({ distribution: distributionOf({ committedCost: 1_000, unclaimedStockLines: [] }) })

      expect(cellOf(input, 'committed')).toMatchObject({ amount: 1_000, estimate: false, pendingStockLineCount: 0 })
      expect(cellOf(input, 'profit')).toMatchObject({ amount: 3_500 - 1_000, estimate: true, provisional: false, pendingStockLineCount: 0 })
    })

    it('leaves the committed cost and the profit unknown when a contribution value is unknown, whatever the unclaimed lines', () => {
      const input = inputOf({ distribution: distributionOf({ totalProjectCost: null, committedCost: null, unclaimedStockLines: unclaimedLines(1) }) })

      expect(cellOf(input, 'committed').amount).toBeNull()
      expect(cellOf(input, 'profit').amount).toBeNull()
    })
  })

  it('lists committed, on site, expected and profit in that order for a project to sell', () => {
    expect(keysOf(inputOf())).toEqual(['committed', 'onSite', 'expected', 'profit'])
  })
})
