import type { ContributionType, JobLocations } from './project'

export type ChainStage = 'blueprint' | 'material' | 'component' | 'product' | 'sale'

export type ChainActivity = 'manufacturing' | 'reaction' | 'copy' | 'invention'

export type ChainStatus = 'done' | 'active' | 'todo' | 'missing_materials' | 'blocked' | 'unknown'

export type ChainCostState = 'none' | 'unknown' | 'known'

export type PlannedStructureStatus =
  | 'assigned'
  | 'best_in_favorite_system'
  | 'best_configured'
  | 'best_outside_favorite_system'
  | 'best_by_total_cost'

export type ChainSupplier = {
  participantId: string
  characterName: string | null
  type: ContributionType
  quantity: number
}

export type ChainJob = {
  esiJobId: number
  status: string
  runs: number
  characterName: string | null
  endDate: string | null
  cost: number | null
  facilityName: string | null
  locations?: JobLocations | null
}

export type ChainPlannedStructure = {
  name: string | null
  status: PlannedStructureStatus
}

export type ChainPlannedCopyDuration = {
  seconds: number | null
  missingData: ProjectMissingData[]
  characterName: string | null
}

export type ChainStepMarkState = 'launched' | 'done'

export type ChainStepMark = {
  state: ChainStepMarkState
  runs: number
}

export type ChainSkillGap = {
  skillId: number
  skillName: string | null
  requiredLevel: number
  heldLevel: number | null
}

export type ChainNode = {
  id: string
  stage: ChainStage
  parentId: string | null
  typeId: number | null
  typeName: string | null
  blueprintName: string | null
  skillGaps: ChainSkillGap[]
  activity: ChainActivity | null
  runs: number | null
  meLevel: number | null
  teLevel: number | null
  requiredQuantity: number | null
  fulfilledQuantity: number | null
  level: number | null
  status: ChainStatus
  costState: ChainCostState
  realCost: number | null
  suppliers: ChainSupplier[]
  jobs: ChainJob[]
  structures: string[]
  plannedStructure: ChainPlannedStructure | null
  plannedCopyDuration: ChainPlannedCopyDuration | null
  soldQuantity: number | null
  grossRevenue: number | null
  mark: ChainStepMark | null
}

export type ProjectChain = {
  id: string
  nodes: ChainNode[]
}

export interface ProjectMissingData {
  reason: string
  typeId: number | null
}

export interface ProjectPartialPriceWarning {
  reason: string
  typeId: number
  coveragePercent: number
}
