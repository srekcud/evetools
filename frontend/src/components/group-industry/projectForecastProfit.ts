import type { Distribution, SellForecast } from '@/stores/group-industry/types'

export type ForecastProfitColumn = {
  netRevenueSold: number | null
  netRevenueLeft: number | null
  transportLeft: number | null
  costIncurred: number | null
  costLeft: number | null
  profit: number | null
  marginPercent: number | null
}

export type ForecastProfit = {
  structure: ForecastProfitColumn | null
  jita: ForecastProfitColumn
}

export function buildForecastProfit(distribution: Distribution, forecast: SellForecast): ForecastProfit {
  return {
    structure: forecast.sellStructure === null ? null : columnOf(distribution, forecast, forecast.totals.structureNetRevenue, forecast.totals.structureTransportCost),
    jita: columnOf(distribution, forecast, forecast.totals.jitaNetRevenue, forecast.totals.jitaTransportCost),
  }
}

export function hasProductsLeftToSell(forecast: SellForecast | null): forecast is SellForecast {
  return forecast !== null && forecast.products.length > 0
}

function columnOf(distribution: Distribution, forecast: SellForecast, netRevenueLeft: number | null, transportLeft: number | null): ForecastProfitColumn {
  const netRevenueSold = distribution.awaitingSales ? 0 : distribution.netRevenue
  const costIncurred = distribution.totalProjectCost
  const costLeft = forecast.totals.remainingCost

  if (netRevenueSold === null || netRevenueLeft === null || transportLeft === null || costIncurred === null || costLeft === null) {
    return { netRevenueSold, netRevenueLeft, transportLeft, costIncurred, costLeft, profit: null, marginPercent: null }
  }

  const totalCost = costIncurred + costLeft
  const profit = netRevenueSold + netRevenueLeft - transportLeft - totalCost

  return { netRevenueSold, netRevenueLeft, transportLeft, costIncurred, costLeft, profit, marginPercent: totalCost > 0 ? profit / totalCost * 100 : null }
}
