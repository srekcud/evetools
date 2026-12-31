import { buildIskBand, SLOW_SALE_JITA_RATIO, type IskBandCell, type IskBandInput } from '@/components/group-industry/projectIskBand'
import type { Distribution, SellForecast, SellForecastMarket, SellForecastProduct } from '@/stores/group-industry/types'

const STRUCTURE_NAME = 'Sell structure'
const STRUCTURE_NET_REVENUE = 19_880_000_000
const JITA_NET_REVENUE = 19_330_000_000
const STRUCTURE_PROFIT = 6_280_000_000
const JITA_PROFIT = 5_730_000_000
const COMMITTED_COST = 1_000

const FLOOR_DAYS = 14
const JITA_DAYS = 12

const DISTRIBUTION: Distribution = {
  id: 'distribution',
  totalRevenue: 0,
  brokerFee: null,
  salesTax: null,
  netRevenue: null,
  totalProjectCost: COMMITTED_COST,
  marginPercent: null,
  awaitingSales: true,
  unsoldProducts: [],
  projectedMarginPercent: null,
  members: [],
  marketRevenue: 0,
  contractRevenue: 0,
  contractFees: null,
  committedCost: COMMITTED_COST,
  unmatchedSales: [],
  breakEvenPerUnit: null,
  breakEvenUnknownReason: null,
  costPerUnit: null,
  costPerUnitUnknownReason: null,
  surplusStored: false,
  storedSurplusValue: null,
  unclaimedStockLines: [],
}

function marketOf(daysToSell: number | null): SellForecastMarket {
  return { name: 'market', unitPrice: 100, coveragePercent: 100, feeRate: 0.02, netUnitPrice: 98, netRevenue: 980, transportCost: 0, daysToSell }
}

function productOf(structureDays: number | null, jitaDays: number | null): SellForecastProduct {
  return { typeId: 1, typeName: 'Product', quantity: 10, structure: marketOf(structureDays), jita: marketOf(jitaDays) }
}

function forecastOf(structureDays: number | null, jitaDays: number | null, totals: Partial<SellForecast['totals']> = {}, structure = true): SellForecast {
  return {
    projectId: 'project',
    sellStructure: structure ? { id: 1, name: STRUCTURE_NAME } : null,
    products: [productOf(structureDays, jitaDays)],
    totals: {
      structureNetRevenue: STRUCTURE_NET_REVENUE,
      jitaNetRevenue: JITA_NET_REVENUE,
      structureUnknownProductCount: 0,
      jitaUnknownProductCount: 0,
      remainingCost: 500,
      remainingCostUnknownLineCount: 0, undeclaredConsumptionValue: 0, undeclaredConsumption: [],
      structureProfit: STRUCTURE_PROFIT,
      jitaProfit: JITA_PROFIT,
      structureTransportCost: 0,
      jitaTransportCost: 0,
      structureTransportUnknownProductCount: 0,
      jitaTransportUnknownProductCount: 0,
      ...totals,
    },
  }
}

function cellsOf(forecast: SellForecast): Record<string, IskBandCell> {
  const input: IskBandInput = { distribution: DISTRIBUTION, quantities: [], bomItems: [], forecast, personalUse: false }
  return Object.fromEntries(buildIskBand(input).cells.map(cell => [cell.key, cell]))
}

describe('Jita as the headline of the expected sales', () => {
  it('keeps the ratio at 3', () => {
    expect(SLOW_SALE_JITA_RATIO).toBe(3)
  })

  it('puts Jita first when the sell structure takes 450 days and Jita 12', () => {
    const cells = cellsOf(forecastOf(450, JITA_DAYS))

    expect(cells.expected.amount).toBe(JITA_NET_REVENUE)
    expect(cells.expected.market).toBeNull()
    expect(cells.profit.amount).toBe(JITA_PROFIT - COMMITTED_COST)
  })

  it('keeps the sell structure as the alternative with both delays', () => {
    const { expected } = cellsOf(forecastOf(450, JITA_DAYS))

    expect(expected.jitaHeadline).toEqual({ structureName: STRUCTURE_NAME, structureNetRevenue: STRUCTURE_NET_REVENUE, structureDays: 450, jitaDays: JITA_DAYS })
    expect(expected.slowSale).toEqual({ structureDays: 450, jitaDays: JITA_DAYS, jitaNetRevenue: JITA_NET_REVENUE })
  })

  it('puts Jita first as soon as the structure is more than 3 times slower', () => {
    expect(cellsOf(forecastOf(37, JITA_DAYS)).expected.amount).toBe(JITA_NET_REVENUE)
  })

  it('keeps the sell structure when it is exactly 3 times slower than Jita', () => {
    const { expected } = cellsOf(forecastOf(36, JITA_DAYS))

    expect(expected.amount).toBe(STRUCTURE_NET_REVENUE)
    expect(expected.market).toBe(STRUCTURE_NAME)
    expect(expected.jitaHeadline).toBeUndefined()
    expect(expected.slowSale).not.toBeNull()
  })

  it('keeps the sell structure under the 14 day floor even when it is far slower than Jita', () => {
    const { expected } = cellsOf(forecastOf(FLOOR_DAYS, 1))

    expect(expected.amount).toBe(STRUCTURE_NET_REVENUE)
    expect(expected.jitaHeadline).toBeUndefined()
  })

  it('keeps the sell structure when the Jita delay is unknown', () => {
    const { expected, profit } = cellsOf(forecastOf(450, null))

    expect(expected.amount).toBe(STRUCTURE_NET_REVENUE)
    expect(expected.jitaHeadline).toBeUndefined()
    expect(profit.amount).toBe(STRUCTURE_PROFIT - COMMITTED_COST)
  })

  it('keeps the sell structure when the Jita net revenue is unknown', () => {
    const { expected } = cellsOf(forecastOf(450, JITA_DAYS, { jitaNetRevenue: null }))

    expect(expected.amount).toBe(STRUCTURE_NET_REVENUE)
    expect(expected.jitaHeadline).toBeUndefined()
  })

  it('keeps an unknown structure revenue as unknown in the alternative', () => {
    const { expected } = cellsOf(forecastOf(450, JITA_DAYS, { structureNetRevenue: null }))

    expect(expected.jitaHeadline?.structureNetRevenue).toBeNull()
  })

  it('keeps Jita when the project has no sell structure', () => {
    const { expected } = cellsOf(forecastOf(450, JITA_DAYS, {}, false))

    expect(expected.amount).toBe(JITA_NET_REVENUE)
    expect(expected.jitaHeadline).toBeUndefined()
  })

  it('leaves the cells that are not sales untouched', () => {
    const cells = cellsOf(forecastOf(450, JITA_DAYS))

    expect(cells.committed.jitaHeadline).toBeUndefined()
    expect(cells.profit.jitaHeadline).toBeUndefined()
  })
})
