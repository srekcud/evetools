import type { MergedItem } from '@/components/appraisal/AppraisalResultsTable.vue'

export interface SharedAppraisalItem {
  typeId: number
  typeName: string
  quantity: number
  volume: number | null
  totalVolume: number | null
  sellPrice: number | null
  sellTotal: number | null
  buyPrice: number | null
  buyTotal: number | null
  splitPrice: number | null
  splitTotal: number | null
  sellPriceWeighted: number | null
  sellTotalWeighted: number | null
  buyPriceWeighted: number | null
  buyTotalWeighted: number | null
  splitPriceWeighted: number | null
  splitTotalWeighted: number | null
  sellCoverage: number | null
  buyCoverage: number | null
  avgDailyVolume?: number | null
}

export interface SharedAppraisalTotals {
  sellTotal: number
  buyTotal: number
  splitTotal: number
  volume: number | null
  sellTotalWeighted: number | null
  buyTotalWeighted: number | null
  splitTotalWeighted: number | null
}

export function toResultsTableItems(items: SharedAppraisalItem[]): MergedItem[] {
  return items.map(item => ({
    typeId: item.typeId,
    typeName: item.typeName,
    quantity: item.quantity,
    volume: item.volume,
    totalVolume: item.totalVolume,
    sellPrice: item.sellPrice,
    sellPriceWeighted: item.sellPriceWeighted,
    sellTotal: item.sellTotal,
    sellTotalWeighted: item.sellTotalWeighted,
    sellCoverage: item.sellCoverage,
    buyPrice: item.buyPrice,
    buyPriceWeighted: item.buyPriceWeighted,
    buyTotal: item.buyTotal,
    buyTotalWeighted: item.buyTotalWeighted,
    buyCoverage: item.buyCoverage,
    avgDailyVolume: item.avgDailyVolume ?? null,
    jitaWithImport: null,
    structureTotal: null,
    structureCoverage: null,
    structureCoverageQty: null,
    bestLocation: null,
  }))
}
