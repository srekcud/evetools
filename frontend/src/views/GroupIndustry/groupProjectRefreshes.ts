import type { ProjectDetailTab } from './projectDetailTabs'

export type GroupProjectRefresh = 'bom' | 'contributions' | 'members' | 'projectDetail' | 'sales' | 'saleSuggestions' | 'distribution' | 'cockpit' | 'settlement' | 'surplus' | 'activity'

const REFRESHES_BY_ACTION: Record<string, GroupProjectRefresh[]> = {
  contribution_submitted: ['bom', 'contributions', 'projectDetail', 'cockpit'],
  contribution_approved: ['bom', 'contributions', 'projectDetail', 'cockpit'],
  contribution_rejected: ['bom', 'contributions', 'projectDetail', 'cockpit'],
  contribution_updated: ['bom', 'contributions', 'projectDetail', 'cockpit'],
  contribution_withdrawn: ['bom', 'contributions', 'projectDetail', 'cockpit'],
  contribution_synced: ['bom', 'contributions', 'distribution', 'projectDetail', 'cockpit'],
  contribution_valued: ['bom', 'contributions', 'distribution', 'projectDetail', 'cockpit'],
  unclaimed_stock_allocated: ['bom', 'contributions', 'projectDetail', 'cockpit'],
  line_reserved: ['bom'],
  member_joined: ['members', 'projectDetail'],
  member_accepted: ['members', 'projectDetail'],
  member_left: ['members', 'projectDetail'],
  sale_recorded: ['sales', 'saleSuggestions', 'distribution', 'cockpit'],
  sale_updated: ['sales', 'saleSuggestions', 'distribution', 'cockpit'],
  sale_deleted: ['sales', 'saleSuggestions', 'distribution', 'cockpit'],
  fees_updated: ['projectDetail', 'distribution', 'cockpit'],
  transfer_received: ['settlement'],
  surplus_stored: ['surplus', 'distribution'],
}

const DEFAULT_REFRESHES: GroupProjectRefresh[] = ['projectDetail', 'bom', 'cockpit']

const ACTIONS_RECORDED_IN_THE_ACTIVITY_FEED = new Set([
  'contribution_submitted',
  'contribution_approved',
  'contribution_rejected',
  'member_joined',
  'member_accepted',
  'member_left',
  'sale_recorded',
  'sale_updated',
  'sale_deleted',
  'status_changed',
  'fees_updated',
  'jobs_detected',
  'jobs_finished',
])

export function groupProjectRefreshes(action: string): GroupProjectRefresh[] {
  return REFRESHES_BY_ACTION[action] ?? DEFAULT_REFRESHES
}

export function refreshesActivityOn(action: string): boolean {
  return ACTIONS_RECORDED_IN_THE_ACTIVITY_FEED.has(action)
}

const TABS_SHOWING_REFRESH: Partial<Record<GroupProjectRefresh, ProjectDetailTab[]>> = {
  contributions: ['contributions'],
  sales: ['sales', 'distribution'],
  saleSuggestions: ['sales'],
  distribution: ['distribution'],
  settlement: ['distribution'],
  activity: ['journal'],
}

export function refreshesVisibleOn(actions: string[], openSection: ProjectDetailTab | null): GroupProjectRefresh[] {
  const wanted = new Set<GroupProjectRefresh>()
  for (const action of actions) {
    for (const refresh of groupProjectRefreshes(action)) wanted.add(refresh)
    if (refreshesActivityOn(action)) wanted.add('activity')
  }
  return [...wanted].filter((refresh) => {
    const tabsShowingIt = TABS_SHOWING_REFRESH[refresh]
    return tabsShowingIt === undefined || (openSection !== null && tabsShowingIt.includes(openSection))
  })
}

const SETTLEMENT_BLOCK_REFRESHES: GroupProjectRefresh[] = ['distribution', 'settlement']

export function refreshesWithSettlementBlock(actions: string[], openSection: ProjectDetailTab | null, settlementBlockShown: boolean): GroupProjectRefresh[] {
  const visible = refreshesVisibleOn(actions, openSection)
  if (!settlementBlockShown) return visible
  const blockRefreshes = actions
    .flatMap(action => groupProjectRefreshes(action))
    .filter(refresh => SETTLEMENT_BLOCK_REFRESHES.includes(refresh))
  return [...new Set([...visible, ...blockRefreshes])]
}

export type FlowRead = 'stationQuantities' | 'transportLegs' | 'placeActions' | 'sales' | 'distribution'

export const EVERY_FLOW_READ: FlowRead[] = ['stationQuantities', 'transportLegs', 'placeActions', 'sales', 'distribution']
const STOCK_READS: FlowRead[] = ['stationQuantities', 'transportLegs', 'placeActions']
const STOCK_AND_DISTRIBUTION_READS: FlowRead[] = [...STOCK_READS, 'distribution']

const FLOW_READS_BY_ACTION: Record<string, FlowRead[]> = {
  contribution_submitted: STOCK_AND_DISTRIBUTION_READS,
  contribution_approved: STOCK_AND_DISTRIBUTION_READS,
  contribution_rejected: STOCK_AND_DISTRIBUTION_READS,
  contribution_updated: STOCK_AND_DISTRIBUTION_READS,
  contribution_withdrawn: STOCK_AND_DISTRIBUTION_READS,
  contribution_synced: STOCK_AND_DISTRIBUTION_READS,
  contribution_valued: ['distribution'],
  unclaimed_stock_allocated: STOCK_AND_DISTRIBUTION_READS,
  surplus_stored: STOCK_AND_DISTRIBUTION_READS,
  jobs_detected: STOCK_AND_DISTRIBUTION_READS,
  jobs_finished: STOCK_AND_DISTRIBUTION_READS,
  line_blueprint_changed: STOCK_AND_DISTRIBUTION_READS,
  line_reserved: STOCK_READS,
  station_transfer_changed: STOCK_READS,
  sale_recorded: ['sales', 'distribution'],
  sale_updated: ['sales', 'distribution'],
  sale_deleted: ['sales', 'distribution'],
  fees_updated: ['distribution'],
  member_joined: [],
  member_accepted: [],
  member_left: [],
  transfer_received: [],
  structure_access_changed: ['placeActions'],
}

export function flowReadsFor(actions: string[]): FlowRead[] {
  const wanted = new Set<FlowRead>()
  for (const action of actions) {
    for (const read of FLOW_READS_BY_ACTION[action] ?? EVERY_FLOW_READ) wanted.add(read)
  }
  return [...wanted]
}

export type ProjectPanel = 'sourcing' | 'mineralPlan' | 'courier' | 'purchases' | 'chain' | 'research' | 'planning' | 'reactionSteps' | 'stockProposal'

export const EVERY_PROJECT_PANEL: ProjectPanel[] = ['sourcing', 'mineralPlan', 'courier', 'purchases', 'chain', 'research', 'planning', 'reactionSteps', 'stockProposal']

const PANELS_BY_ACTION: Record<string, ProjectPanel[]> = {
  sale_recorded: [],
  sale_updated: [],
  sale_deleted: [],
  fees_updated: [],
  transfer_received: [],
  structure_access_changed: [],
  member_joined: [],
  member_accepted: [],
  station_transfer_changed: ['courier', 'planning', 'purchases'],
  line_reserved: ['sourcing', 'planning', 'courier', 'purchases'],
  member_left: EVERY_PROJECT_PANEL,
  contribution_submitted: EVERY_PROJECT_PANEL,
  contribution_approved: EVERY_PROJECT_PANEL,
  contribution_rejected: EVERY_PROJECT_PANEL,
  contribution_updated: EVERY_PROJECT_PANEL,
  contribution_withdrawn: EVERY_PROJECT_PANEL,
  contribution_synced: EVERY_PROJECT_PANEL,
  contribution_valued: EVERY_PROJECT_PANEL,
  unclaimed_stock_allocated: EVERY_PROJECT_PANEL,
  surplus_stored: EVERY_PROJECT_PANEL,
  jobs_detected: EVERY_PROJECT_PANEL,
  jobs_finished: EVERY_PROJECT_PANEL,
  line_blueprint_changed: EVERY_PROJECT_PANEL,
  status_changed: EVERY_PROJECT_PANEL,
}

export function panelsToReloadOn(actions: string[]): ProjectPanel[] {
  const wanted = new Set<ProjectPanel>()
  for (const action of actions) {
    for (const panel of PANELS_BY_ACTION[action] ?? EVERY_PROJECT_PANEL) wanted.add(panel)
  }
  return [...wanted]
}
