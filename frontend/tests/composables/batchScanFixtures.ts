import type { BatchScanItem } from '@/stores/industry/types'

export function batchScanItem(overrides: Partial<BatchScanItem> = {}): BatchScanItem {
  return {
    contractSales: null,
    typeId: 1,
    typeName: 'Rifter',
    groupName: 'Frigate',
    categoryLabel: 'T1 Ships',
    marginPercent: 10,
    profitPerUnit: 1_000,
    dailyVolume: 100,
    iskPerDay: 100_000,
    materialCost: 10_000,
    exportCost: 0,
    importCost: 0,
    sellPrice: 11_000,
    meUsed: 10,
    teUsed: 20,
    activityType: 'manufacturing',
    isFactionBlueprint: false,
    bpcCostPerRun: null,
    hasAllSkills: true,
    missingSkillCount: 0,
    unknownSkillCount: 0,
    unknownReason: null,
    unknownReasonStructureId: null,
    missingPriceTypeIds: [],
    ...overrides,
  }
}
