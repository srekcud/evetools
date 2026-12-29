import { computed, type Ref } from 'vue'
import type { StructureConfig } from '@/stores/industry'

export const NPC_STATION_FACILITY_TAX_RATE = 0.25
export const MIN_FACILITY_TAX_RATE = 0
export const MAX_FACILITY_TAX_RATE = 50

export function editableFacilityTaxRate(structure: StructureConfig): number | null {
  return structure.structureType === 'station' ? null : structure.facilityTaxRate
}

export function useStructureFacilityTax(facilityTaxRate: Ref<number | ''>, structureType: Ref<string>) {
  const isNpcStation = computed(() => structureType.value === 'station')
  const enteredFacilityTaxRate = computed<number | null>(() =>
    facilityTaxRate.value === '' ? null : facilityTaxRate.value,
  )
  const isFacilityTaxRateOutOfRange = computed(() => {
    const rate = enteredFacilityTaxRate.value
    return !isNpcStation.value && rate != null && (rate < MIN_FACILITY_TAX_RATE || rate > MAX_FACILITY_TAX_RATE)
  })

  function facilityTaxRateToUpdate(original: StructureConfig): number | null {
    const rate = enteredFacilityTaxRate.value
    if (isNpcStation.value || rate == null || rate === editableFacilityTaxRate(original)) {
      return null
    }
    return rate
  }

  return { isNpcStation, enteredFacilityTaxRate, isFacilityTaxRateOutOfRange, facilityTaxRateToUpdate }
}
