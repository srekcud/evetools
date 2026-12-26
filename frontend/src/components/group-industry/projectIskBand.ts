import type { BomItem, Distribution, SellForecast, TypeStationQuantities } from '@/stores/group-industry/types'

export type IskBandCellKey = 'committed' | 'onSite' | 'expected' | 'cashed' | 'costPerUnit' | 'profit'

export const SLOW_SALE_DAYS_THRESHOLD = 14
export const SLOW_SALE_JITA_RATIO = 3

export interface SlowSale {
  structureDays: number
  jitaDays: number | null
  jitaNetRevenue: number | null
}

export interface JitaHeadline {
  structureName: string
  structureNetRevenue: number | null
  structureDays: number
  jitaDays: number
}

export interface IskBandCell {
  key: IskBandCellKey
  amount: number | null
  estimate: boolean
  provisional: boolean
  market: string | null
  unsoldProductCount: number
  pendingStockLineCount: number
  slowSale: SlowSale | null
  jitaHeadline?: JitaHeadline
}

export interface IskBand {
  cells: IskBandCell[]
}

export interface IskBandInput {
  distribution: Distribution | null
  quantities: TypeStationQuantities[] | null
  bomItems: BomItem[]
  forecast: SellForecast | null
  personalUse: boolean
}

type Figure = Pick<IskBandCell, 'amount' | 'estimate'> & Partial<Omit<IskBandCell, 'key' | 'amount' | 'estimate'>>

function cellOf(key: IskBandCellKey, figure: Figure): IskBandCell {
  return { key, provisional: false, market: null, unsoldProductCount: 0, pendingStockLineCount: 0, slowSale: null, ...figure }
}

function differenceOrUnknown(minuend: number | null, subtrahend: number | null): number | null {
  return minuend === null || subtrahend === null ? null : minuend - subtrahend
}

function pricesOfTypes(bomItems: BomItem[]): Map<number, number> {
  const prices = new Map<number, number>()
  const pricedFirst = [...bomItems].sort((left, right) => Number(left.isJob) - Number(right.isJob))
  for (const line of pricedFirst) {
    if (line.estimatedPrice !== null && !prices.has(line.typeId)) prices.set(line.typeId, line.estimatedPrice)
  }
  return prices
}

function onSiteValueOf(quantities: TypeStationQuantities[] | null, bomItems: BomItem[]): number | null {
  if (quantities === null) return null
  const prices = pricesOfTypes(bomItems)
  let value = 0
  for (const type of quantities) {
    if (type.stations === null) return null
    for (const station of type.stations) {
      if (station.onSite === null) return null
      if (station.onSite === 0) continue
      const price = prices.get(type.typeId)
      if (price === undefined) return null
      value += station.onSite * price
    }
  }
  return value
}

function isDistribution(candidate: Distribution | null): candidate is Distribution {
  return typeof candidate === 'object' && candidate !== null && !Array.isArray(candidate) && typeof candidate.awaitingSales === 'boolean' && Array.isArray(candidate.unsoldProducts)
}

function committedOf(distribution: Distribution | null): number | null {
  if (distribution === null) return null
  return distribution.committedCost === undefined ? distribution.totalProjectCost : distribution.committedCost
}

function pendingStockLineCountOf(distribution: Distribution | null): number {
  return distribution?.unclaimedStockLines?.length ?? 0
}

function sellsOnJita(forecast: SellForecast, jitaHeadline: JitaHeadline | undefined): boolean {
  return forecast.sellStructure === null || jitaHeadline !== undefined
}

function forecastNetRevenueOf(forecast: SellForecast | null, jitaHeadline: JitaHeadline | undefined): number | null {
  if (forecast === null) return null
  return sellsOnJita(forecast, jitaHeadline) ? forecast.totals.jitaNetRevenue : forecast.totals.structureNetRevenue
}

function forecastProfitOf(forecast: SellForecast | null, jitaHeadline: JitaHeadline | undefined): number | null {
  if (forecast === null) return null
  return sellsOnJita(forecast, jitaHeadline) ? forecast.totals.jitaProfit : forecast.totals.structureProfit
}

function longestDaysToSell(days: (number | null | undefined)[]): number | null {
  const known = days.filter((value): value is number => typeof value === 'number')
  return known.length === 0 ? null : Math.max(...known)
}

function slowSaleOf(forecast: SellForecast | null): SlowSale | null {
  if (forecast === null || forecast.sellStructure === null) return null
  const structureDays = longestDaysToSell(forecast.products.map(product => product.structure?.daysToSell))
  if (structureDays === null || structureDays <= SLOW_SALE_DAYS_THRESHOLD) return null
  const jitaDays = longestDaysToSell(forecast.products.map(product => product.jita.daysToSell))
  if (jitaDays !== null && structureDays <= jitaDays) return null
  return { structureDays, jitaDays, jitaNetRevenue: forecast.totals.jitaNetRevenue }
}

function jitaHeadlineOf(forecast: SellForecast | null, slowSale: SlowSale | null): JitaHeadline | undefined {
  if (forecast === null || forecast.sellStructure === null || slowSale === null) return undefined
  if (slowSale.jitaDays === null || slowSale.jitaNetRevenue === null) return undefined
  if (slowSale.structureDays <= SLOW_SALE_JITA_RATIO * slowSale.jitaDays) return undefined
  return { structureName: forecast.sellStructure.name, structureNetRevenue: forecast.totals.structureNetRevenue, structureDays: slowSale.structureDays, jitaDays: slowSale.jitaDays }
}

function profitCellOf(distribution: Distribution | null, forecast: SellForecast | null): IskBandCell {
  const committed = committedOf(distribution)
  const pendingStockLineCount = pendingStockLineCountOf(distribution)
  if (distribution === null || distribution.awaitingSales) {
    return cellOf('profit', { amount: differenceOrUnknown(forecastProfitOf(forecast, jitaHeadlineOf(forecast, slowSaleOf(forecast))), committed), estimate: true, pendingStockLineCount })
  }
  const provisional = distribution.unsoldProducts.length > 0
  return cellOf('profit', { amount: differenceOrUnknown(distribution.netRevenue, committed), estimate: provisional || pendingStockLineCount > 0, provisional, pendingStockLineCount })
}

function saleCellOf(distribution: Distribution | null, forecast: SellForecast | null): IskBandCell {
  if (distribution !== null && !distribution.awaitingSales) {
    return cellOf('cashed', { amount: distribution.netRevenue, estimate: false, unsoldProductCount: distribution.unsoldProducts.length })
  }
  const slowSale = slowSaleOf(forecast)
  const jitaHeadline = jitaHeadlineOf(forecast, slowSale)
  const cell = cellOf('expected', {
    amount: forecastNetRevenueOf(forecast, jitaHeadline),
    estimate: true,
    market: jitaHeadline === undefined ? forecast?.sellStructure?.name ?? null : null,
    slowSale,
  })
  return jitaHeadline === undefined ? cell : { ...cell, jitaHeadline }
}

function costPerUnitCellOf(distribution: Distribution | null): IskBandCell {
  const costPerUnit = distribution?.costPerUnit
  return cellOf('costPerUnit', { amount: costPerUnit === undefined ? null : costPerUnit, estimate: true })
}

export function buildIskBand(input: IskBandInput): IskBand {
  const distribution = isDistribution(input.distribution) ? input.distribution : null
  const pendingStockLineCount = pendingStockLineCountOf(distribution)
  const committed = cellOf('committed', { amount: committedOf(distribution), estimate: pendingStockLineCount > 0, pendingStockLineCount })
  const onSite = cellOf('onSite', { amount: onSiteValueOf(input.quantities, input.bomItems), estimate: false })
  if (input.personalUse) return { cells: [committed, onSite, costPerUnitCellOf(distribution)] }
  return { cells: [committed, onSite, saleCellOf(distribution, input.forecast), profitCellOf(distribution, input.forecast)] }
}
