import type {
  MineralPlanDirectLine,
  MineralPlanOreLine,
  MineralPlanOreMix,
  MineralPlanSurplusLine,
  MineralPlanUnavailableReason,
  ProjectMineralPlan,
} from '@/stores/group-industry/types'

export const COMPRESSED_VELDSPAR_TYPE_ID = 62_516
export const COMPRESSED_SCORDITE_TYPE_ID = 62_548
export const COMPRESSED_PYROXERES_TYPE_ID = 62_540
export const MEXALLON_TYPE_ID = 36
export const ISOGEN_TYPE_ID = 37
export const TRITANIUM_TYPE_ID = 34
export const PYERITE_TYPE_ID = 35

export const COMPRESSED_VELDSPAR_LINE: MineralPlanOreLine = {
  typeId: COMPRESSED_VELDSPAR_TYPE_ID,
  typeName: 'Compressed Veldspar',
  lots: 4_120,
  quantity: 412_000,
  volume: 4_944,
  deliveredCost: 420_300_000,
  market: 'jita',
  structureFallback: false,
}

export const COMPRESSED_SCORDITE_LINE: MineralPlanOreLine = {
  typeId: COMPRESSED_SCORDITE_TYPE_ID,
  typeName: 'Compressed Scordite',
  lots: 2_650,
  quantity: 265_000,
  volume: 3_975.5,
  deliveredCost: 338_100_000,
  market: 'structure',
  structureFallback: false,
}

export const COMPRESSED_PYROXERES_FALLBACK_LINE: MineralPlanOreLine = {
  typeId: COMPRESSED_PYROXERES_TYPE_ID,
  typeName: 'Compressed Pyroxeres',
  lots: 1_800,
  quantity: 180_000,
  volume: 1_980,
  deliveredCost: 95_250_000,
  market: 'jita',
  structureFallback: true,
}

export const MEXALLON_DIRECT_LINE: MineralPlanDirectLine = {
  typeId: MEXALLON_TYPE_ID,
  typeName: 'Mexallon',
  quantity: 2_400_000,
  deliveredCost: 281_600_000,
  market: 'structure',
}

export const ISOGEN_DIRECT_LINE: MineralPlanDirectLine = {
  typeId: ISOGEN_TYPE_ID,
  typeName: 'Isogen',
  quantity: 640_000,
  deliveredCost: 54_400_000,
  market: 'jita',
}

export const TRITANIUM_SURPLUS_LINE: MineralPlanSurplusLine = {
  typeId: TRITANIUM_TYPE_ID,
  typeName: 'Tritanium',
  quantity: 1_350_000,
  jitaBuyValue: 6_750_000,
}

export function oreMixOf(overrides: Partial<MineralPlanOreMix> = {}): MineralPlanOreMix {
  return {
    deliveredCost: 758_400_000,
    volume: 118_250,
    refineryTax: null,
    excludesRefineryTax: true,
    missingData: [],
    warnings: [],
    ores: [COMPRESSED_VELDSPAR_LINE, COMPRESSED_SCORDITE_LINE, COMPRESSED_PYROXERES_FALLBACK_LINE],
    direct: [MEXALLON_DIRECT_LINE, ISOGEN_DIRECT_LINE],
    surplus: [TRITANIUM_SURPLUS_LINE],
    surplusValue: 6_750_000,
    indicativeNetCost: 751_650_000,
    ...overrides,
  }
}

export function mineralPlanOf(projectId: string, overrides: Partial<ProjectMineralPlan> = {}): ProjectMineralPlan {
  return {
    id: projectId,
    choice: 'minerals',
    minerals: { deliveredCost: 1_234_500_000, volume: 630_000, missingData: [] },
    oreMix: oreMixOf(),
    unavailableReason: null,
    unpricedOreCount: 0,
    unknownFamilies: [],
    startedJobConsumptionUnknown: false,
    ...overrides,
  }
}

export function unavailableMineralPlanOf(
  projectId: string,
  reason: MineralPlanUnavailableReason,
  overrides: Partial<ProjectMineralPlan> = {},
): ProjectMineralPlan {
  return mineralPlanOf(projectId, { oreMix: null, unavailableReason: reason, ...overrides })
}
