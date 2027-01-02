import type { IntelBridge, IntelRouteData, OwnCharacter } from '@/types/intel'

export type CharacterThreatDistance = { character: OwnCharacter; jumps: number | null }

export function bridgesInRange(bridges: readonly IntelBridge[], rangeJumps: number): IntelBridge[] {
  return bridges.filter(bridge => bridge.jumpsFromOrigin !== null && bridge.jumpsFromOrigin <= rangeJumps)
}

function distanceToThreat(
  character: OwnCharacter,
  threatSolarSystemId: number | null,
  routes: ReadonlyMap<number, IntelRouteData>,
): number | null {
  if (threatSolarSystemId === null || character.solarSystemId === null) {
    return null
  }
  if (character.solarSystemId === threatSolarSystemId) {
    return 0
  }
  const route = routes.get(character.eveCharacterId)
  return route === undefined || route.shortest === null ? null : route.shortest.jumps
}

export function characterThreatDistances(
  characters: readonly OwnCharacter[],
  threatSolarSystemId: number | null,
  routes: ReadonlyMap<number, IntelRouteData>,
): CharacterThreatDistance[] {
  return characters.map(character => ({ character, jumps: distanceToThreat(character, threatSolarSystemId, routes) }))
}
