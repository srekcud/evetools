import type { ChainPlanetRow } from '@/utils/planetaryChain'
import type { FactoryPlanetRow, PlannerPlanetType } from '@/utils/planetaryPlanets'
import type { PlannerCatalog, TreeNode } from '@/utils/planetaryPlanner'

export const REFERENCE_DIAMETER = 0.5
export const MIN_BUILDING_SPACING_RADIANS = 0.05

export interface GameTemplatePin {
  H: number
  La: number
  Lo: number
  S: number | null
  T: number
}

export interface GameTemplateLink {
  D: number
  Lv: number
  S: number
}

export interface GameTemplateRoute {
  P: number[]
  Q: number
  T: number
}

export interface GameTemplate {
  CmdCtrLv: number
  Cmt: string
  Diam: number
  L: GameTemplateLink[]
  P: GameTemplatePin[]
  Pln: number
  R: GameTemplateRoute[]
}

export interface GenerateColonyLayoutInput {
  row: FactoryPlanetRow | ChainPlanetRow
  trees: TreeNode[]
  catalog: PlannerCatalog
  planetType: PlannerPlanetType
  name?: string
}

export function generateColonyLayout(input: GenerateColonyLayoutInput): GameTemplate {
  void input
  return { CmdCtrLv: 0, Cmt: '', Diam: 0, L: [], P: [], Pln: 0, R: [] }
}
