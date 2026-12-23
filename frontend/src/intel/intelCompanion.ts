import type { NearestThreat } from '@/intel/threats'
import type { IntelBridge, IntelRouteData, OwnCharacter } from '@/types/intel'

export type CharacterThreatDistance = { character: OwnCharacter; jumps: number | null }

export function bridgesInRange(bridges: readonly IntelBridge[], rangeJumps: number): IntelBridge[] {
  void bridges
  void rangeJumps
  return []
}

export function characterThreatDistances(
  characters: readonly OwnCharacter[],
  threatSolarSystemId: number | null,
  routes: ReadonlyMap<number, IntelRouteData>,
): CharacterThreatDistance[] {
  void characters
  void threatSolarSystemId
  void routes
  return []
}

export function compactHeadline(threat: NearestThreat | null, nowMs: number): string | null {
  void threat
  void nowMs
  return null
}
