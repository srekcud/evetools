import type { FlowColumn } from '@/components/group-industry/projectFlow'
import type { GroupProjectStatus, ProjectNextActionTab } from '@/stores/group-industry/types'

export type ProjectDetailTab = 'bom' | 'contributions' | 'distribution' | 'sales' | 'members' | 'chain' | 'journal' | 'invention'

export type ProjectComingSoonTab = 'invention'

export const DETAIL_TABS: ProjectDetailTab[] = ['members', 'bom', 'contributions', 'invention', 'chain', 'sales', 'distribution', 'journal']

export const COMING_SOON_TABS: ProjectComingSoonTab[] = []

const TAB_OF_NEXT_ACTION: Record<ProjectNextActionTab, ProjectDetailTab> = {
  materials: 'bom',
  contributions: 'contributions',
  sales: 'sales',
  finances: 'distribution',
  members: 'members',
}

export function detailTabOfNextAction(tab: ProjectNextActionTab): ProjectDetailTab {
  return TAB_OF_NEXT_ACTION[tab]
}

const TAB_OF_FLOW_COLUMN: Record<FlowColumn, ProjectDetailTab> = {
  toBring: 'bom',
  onSite: 'bom',
  inProduction: 'chain',
  out: 'sales',
  done: 'sales',
}

export function detailTabOfFlowColumn(column: FlowColumn): ProjectDetailTab {
  return TAB_OF_FLOW_COLUMN[column]
}

const START_PHASE_ORDER: ProjectDetailTab[] = ['bom', 'contributions', 'members', 'invention', 'chain', 'distribution', 'sales', 'journal']

const PRODUCTION_PHASE_ORDER: ProjectDetailTab[] = ['chain', 'bom', 'contributions', 'invention', 'journal', 'members', 'sales', 'distribution']

const SALE_PHASE_ORDER: ProjectDetailTab[] = ['sales', 'distribution', 'journal', 'contributions', 'chain', 'members', 'invention', 'bom']

const SECTION_ORDER_OF_STATUS: Record<GroupProjectStatus, ProjectDetailTab[]> = {
  draft: START_PHASE_ORDER,
  published: START_PHASE_ORDER,
  in_progress: PRODUCTION_PHASE_ORDER,
  selling: SALE_PHASE_ORDER,
  completed: SALE_PHASE_ORDER,
}

export function sectionOrderOfStatus(status: GroupProjectStatus): ProjectDetailTab[] {
  return [...SECTION_ORDER_OF_STATUS[status]]
}
