import { computed, watch, type ComputedRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useScannerStore } from '@/stores/industry/scanner'
import { useStructuresStore } from '@/stores/industry/structures'
import { diagnoseBatchScan } from '@/utils/batchScanDiagnosis'

export type ScanDiagnosisLine = { text: string; linksToIndustrySettings: boolean }

const UNKNOWN_MARGIN_LINE_KEYS: Record<string, string> = {
  missing_cost_index: 'unknownCostIndex',
  missing_adjusted_price: 'unknownAdjustedPrice',
  missing_sales_fees: 'unknownSalesFees',
  missing_invention_probability: 'unknownInventionProbability',
  missing_market_price: 'unknownMarketPrice',
  missing_volume: 'unknownTransportVolume',
}

function plainLine(text: string): ScanDiagnosisLine {
  return { text, linksToIndustrySettings: false }
}

export function useBatchScanDiagnosis(filtersChangedSinceScan: ComputedRef<boolean>) {
  const { t } = useI18n()
  const scannerStore = useScannerStore()
  const structuresStore = useStructuresStore()

  const scanDiagnosisLines = computed((): ScanDiagnosisLine[] => {
    if (filtersChangedSinceScan.value) return []
    if (scannerStore.scanDiagnosisFailed) return [plainLine(t('industry.scanner.batchDiagnosis.failed'))]
    const rows = scannerStore.scanDiagnosisRows
    if (rows === null) return []

    const diagnosis = diagnoseBatchScan(rows, scannerStore.scanFilters.minMargin, scannerStore.scanFilters.minDailyVolume)
    if (diagnosis.scanned === 0) return [plainLine(t('industry.scanner.batchDiagnosis.nothingScanned'))]

    const prefix = 'industry.scanner.batchDiagnosis.'
    const lines = [plainLine(t(`${prefix}scanned`, { count: diagnosis.scanned }))]
    if (diagnosis.withoutSalePrice > 0) lines.push(plainLine(t(`${prefix}noSalePrice`, { count: diagnosis.withoutSalePrice })))
    if (diagnosis.withoutMaterialPrice > 0) lines.push(plainLine(t(`${prefix}noMaterialPrice`, { count: diagnosis.withoutMaterialPrice })))
    if (diagnosis.withoutDailyVolume > 0) lines.push(plainLine(t(`${prefix}noDailyVolume`, { count: diagnosis.withoutDailyVolume })))
    if (diagnosis.belowMinMargin > 0) lines.push(plainLine(t(`${prefix}belowMargin`, { count: diagnosis.belowMinMargin, min: scannerStore.scanFilters.minMargin })))
    if (diagnosis.belowMinDailyVolume > 0) lines.push(plainLine(t(`${prefix}belowVolume`, { count: diagnosis.belowMinDailyVolume, min: scannerStore.scanFilters.minDailyVolume })))

    for (const [reason, lineKey] of Object.entries(UNKNOWN_MARGIN_LINE_KEYS)) {
      const count = diagnosis.unknownMargin.byReason[reason] ?? 0
      if (count > 0) lines.push(plainLine(t(`${prefix}${lineKey}`, { count })))
    }
    for (const [structureId, count] of Object.entries(diagnosis.unknownMargin.facilityTaxByStructure)) {
      const structureName = structuresStore.structures.find(structure => structure.id === structureId)?.name
      const text = structureName === undefined
        ? t(`${prefix}unknownFacilityTaxUnnamed`, { count })
        : t(`${prefix}unknownFacilityTax`, { count, structure: structureName })
      lines.push({ text, linksToIndustrySettings: true })
    }
    if (diagnosis.unknownMargin.other > 0) lines.push(plainLine(t(`${prefix}unknownOther`, { count: diagnosis.unknownMargin.other })))
    return lines
  })

  watch(() => scannerStore.scanDiagnosisRows, async rows => {
    const hasMissingFacilityTax = rows?.some(row => row.marginPercent === null && row.unknownReason === 'missing_facility_tax') ?? false
    if (!hasMissingFacilityTax || structuresStore.structures.length > 0) return
    try {
      await structuresStore.fetchStructures()
    } catch (error) {
      console.error('Failed to fetch structures for the scan diagnosis:', error)
    }
  })

  return { scanDiagnosisLines }
}
