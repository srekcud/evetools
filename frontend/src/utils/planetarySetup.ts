import type { FactoryTier, PlanetRow } from '@/utils/planetaryPlanets'

export interface SetupNode {
  id: number
  kind: 'launchpad' | 'factory' | 'extractor'
  tier: 'P1' | FactoryTier | null
}

export interface SetupLink {
  from: number
  to: number
}

export interface PlanetSetup {
  nodes: SetupNode[]
  links: SetupLink[]
}

export interface SetupPosition {
  x: number
  y: number
}

export function planetSetupOf(row: PlanetRow): PlanetSetup | null {
  void row
  return null
}

export function setupPositions(setup: PlanetSetup): Record<number, SetupPosition> {
  void setup
  return {}
}
