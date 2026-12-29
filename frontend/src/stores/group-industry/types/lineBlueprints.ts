import type { ActionPlace } from './placedActions'
import type { GroupMemberRole } from './project'

export type LineBlueprintKind = 'bpc' | 'bpo'

export type LineBlueprintState = 'here' | 'elsewhere' | 'unknown'

export interface LineBlueprintTransferToMake {
  typeId: number
  typeName: string
  itemId: number
  quantity: number
  from: { locationId: number; name: string; solarSystemName: string | null }
  to: { locationId: number; name: string | null; solarSystemId: number | null; solarSystemName: string | null }
}

export interface LineBlueprintCandidate {
  bomLineId: string
  itemId: number
  typeId: number | null
  typeName: string | null
  kind: LineBlueprintKind | null
  runs: number | null
  materialEfficiency: number | null
  timeEfficiency: number | null
  state: LineBlueprintState
  unknownReason: string | null
  transferToMake: LineBlueprintTransferToMake | null
}

export interface ProjectLineBlueprint extends LineBlueprintCandidate {
  id: string
  attachedBy: string | null
  attachedAt: string
  stepPlace: ActionPlace
  blueprintPlace: { locationId: number | null; name: string | null; solarSystemName: string | null }
}

export interface AttachLineBlueprintInput {
  bomLineId: string
  itemId: number
}

export interface ProjectOverviewFlow {
  toBring: number
  onSite: number
  inProduction: number
  out: number
  done: number
}

export interface ProjectOverviewAwaited {
  name: string
  mine: boolean
  count: number
}

export interface ProjectOverview {
  projectId: string
  myRole: GroupMemberRole
  ownerName: string
  team: { name: string; role: GroupMemberRole }[]
  flow: ProjectOverviewFlow | null
  flowReason: string | null
  flowUnknown: number
  awaited: ProjectOverviewAwaited[]
}
