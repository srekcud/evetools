import { ref } from 'vue'
import type { StructureConfig } from '@/stores/industry'
import {
  MAX_FACILITY_TAX_RATE,
  MIN_FACILITY_TAX_RATE,
  editableFacilityTaxRate,
  useStructureFacilityTax,
} from '@/composables/useStructureFacilityTax'
import { mountComposable } from './mountComposable'

const SAVED_RATE = 1.5

function savedStructure(structureType: StructureConfig['structureType'], facilityTaxRate: number | null): StructureConfig {
  return { structureType, facilityTaxRate } as StructureConfig
}

function mountFacilityTax(rate: number | '', structureType: string) {
  const facilityTaxRate = ref<number | ''>(rate)
  const type = ref(structureType)
  const { result } = mountComposable(() => useStructureFacilityTax(facilityTaxRate, type))
  return { tax: result, facilityTaxRate, type }
}

describe('useStructureFacilityTax', () => {
  it('reads an empty field as an unknown rate, zero included as a known one', () => {
    const empty = mountFacilityTax('', 'raitaru').tax
    const zero = mountFacilityTax(0, 'raitaru').tax

    expect([empty.enteredFacilityTaxRate.value, zero.enteredFacilityTaxRate.value]).toEqual([null, 0])
  })

  it('flags a rate outside the allowed range, bounds excluded from the flag', () => {
    const rates = [MIN_FACILITY_TAX_RATE - 1, MIN_FACILITY_TAX_RATE, MAX_FACILITY_TAX_RATE, MAX_FACILITY_TAX_RATE + 1]

    const flags = rates.map(rate => mountFacilityTax(rate, 'raitaru').tax.isFacilityTaxRateOutOfRange.value)

    expect(flags).toEqual([true, false, false, true])
  })

  it('never flags the rate of an NPC station, whose tax is fixed', () => {
    const { tax } = mountFacilityTax(MAX_FACILITY_TAX_RATE + 1, 'station')

    expect({ npc: tax.isNpcStation.value, outOfRange: tax.isFacilityTaxRateOutOfRange.value }).toEqual({ npc: true, outOfRange: false })
  })

  it('sends a rate only when it differs from the saved one', () => {
    const { tax, facilityTaxRate } = mountFacilityTax(SAVED_RATE, 'raitaru')
    const saved = savedStructure('raitaru', SAVED_RATE)

    const unchanged = tax.facilityTaxRateToUpdate(saved)
    facilityTaxRate.value = SAVED_RATE + 1
    const changed = tax.facilityTaxRateToUpdate(saved)
    facilityTaxRate.value = ''
    const cleared = tax.facilityTaxRateToUpdate(saved)

    expect([unchanged, changed, cleared]).toEqual([null, SAVED_RATE + 1, null])
  })

  it('never sends a rate for an NPC station', () => {
    const { tax } = mountFacilityTax(SAVED_RATE, 'station')

    expect(tax.facilityTaxRateToUpdate(savedStructure('station', null))).toBeNull()
  })

  it('has no editable rate on a saved NPC station', () => {
    expect([
      editableFacilityTaxRate(savedStructure('station', SAVED_RATE)),
      editableFacilityTaxRate(savedStructure('raitaru', SAVED_RATE)),
    ]).toEqual([null, SAVED_RATE])
  })
})
