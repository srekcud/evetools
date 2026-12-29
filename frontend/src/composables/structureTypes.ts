import type { StructureConfig } from '@/stores/industry'

// The security modifiers depend on the rig (manufacturing, reaction, Thukker): the backend applies them
export const securityLabels = {
  highsec: 'High-Sec',
  lowsec: 'Low-Sec',
  nullsec: 'Null-Sec',
}

const REFINERY_TYPES: readonly string[] = ['athanor', 'tatara', 'refinery']
const ENGINEERING_COMPLEX_TYPES: readonly string[] = ['raitaru', 'azbel', 'sotiyo', 'engineering_complex']

// Map structure type to rig size
export const STRUCTURE_RIG_SIZE: Record<string, string> = {
  raitaru: 'M',
  azbel: 'L',
  sotiyo: 'XL',
  athanor: 'M',
  tatara: 'L',
}

const HULLS_OF_LEGACY_TYPE: Record<string, StructureConfig['structureType'][]> = {
  engineering_complex: ['raitaru', 'azbel', 'sotiyo'],
  refinery: ['athanor', 'tatara'],
}

export function isRefineryType(structureType: string): boolean {
  return REFINERY_TYPES.includes(structureType)
}

export function isEngineeringComplexType(structureType: string): boolean {
  return ENGINEERING_COMPLEX_TYPES.includes(structureType)
}

export function hullsOf(structure: StructureConfig): StructureConfig['structureType'][] {
  return HULLS_OF_LEGACY_TYPE[structure.structureType] ?? []
}

export function formatRigName(name: string): string {
  // Remove common prefixes for display
  return name
    .replace('Standup M-Set ', '')
    .replace('Standup L-Set ', '')
    .replace('Standup XL-Set ', '')
}
