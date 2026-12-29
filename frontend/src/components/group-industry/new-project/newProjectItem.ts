export type ProjectItem = {
  typeId: number
  typeName: string
  meLevel: number
  teLevel: number
  runs: number
  blueprintSource?: 'owned' | 'assumed'
  inventionSourceTypeId?: number
  inventionDecryptorTypeId?: number
  inventionDecryptorName?: string
}

export const ASSUMED_MATERIAL_EFFICIENCY = 2
export const ASSUMED_TIME_EFFICIENCY = 4
export const DEFAULT_ITEM_RUNS = 100
