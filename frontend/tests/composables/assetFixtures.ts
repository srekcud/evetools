import type { Asset, AssetLocationSummaryRow } from '@/types'

export const JITA_ID = 60003760
export const AMARR_ID = 60008494

export function locationRow(overrides: Partial<AssetLocationSummaryRow> = {}): AssetLocationSummaryRow {
  return {
    locationId: JITA_ID,
    locationType: 'station',
    locationName: 'Jita IV',
    solarSystemName: 'Jita',
    itemCount: 10,
    shipCount: 0,
    divisions: [],
    cachedAt: null,
    ...overrides,
  }
}

export function assetRow(overrides: Partial<Asset> = {}): Asset {
  return {
    id: 'a1',
    itemId: 1,
    typeId: 34,
    typeName: 'Tritanium',
    categoryId: 4,
    quantity: 5,
    locationId: JITA_ID,
    locationName: 'Jita IV',
    locationType: 'station',
    locationFlag: 'Hangar',
    divisionName: null,
    solarSystemId: 30000142,
    solarSystemName: 'Jita',
    itemName: null,
    isSingleton: false,
    canResolveItemName: false,
    cachedAt: '2026-11-14T10:00:00+00:00',
    ...overrides,
  }
}
