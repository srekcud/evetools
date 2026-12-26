import type { PlaceGroup } from '@/utils/todoPlaces'

export type BulkMarket = 'jita' | 'structure'

export interface BulkMarketChoice {
  market: BulkMarket
  typeIds: number[]
}

const MARKET_NOT_CHOSEN_REASON = 'market_not_chosen'

export function marketChoiceTypeIdsOf(group: PlaceGroup): number[] {
  if (group.place.kind !== 'unknown' || group.place.unknownReason !== MARKET_NOT_CHOSEN_REASON) {
    return []
  }
  const typeIds = new Set<number>()
  for (const action of group.actions) {
    if (action.code === 'source_material' && action.typeId !== null) {
      typeIds.add(action.typeId)
    }
  }
  return [...typeIds]
}
