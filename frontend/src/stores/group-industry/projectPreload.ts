import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { projectDisplayNameOf } from '@/components/group-industry/projectDisplayName'
import type { BomItem, CharacterLocationRead, ChainNode, GroupMember, GroupProject, IntermediateStockProposal, PlacedAction, ProjectChain, ProjectCockpit, ProjectPriceAlert, ProjectSellOrder, ProjectStationTransfer, ProjectTransportLegs } from './types'

export const PROJECT_SNAPSHOT_MAX_AGE_MS = 10 * 60 * 1000

const PROJECTS_ENDPOINT = '/industry/projects'
const POSITIONS_ENDPOINT = '/me/characters/locations'
const COMPLETED_PROJECT_STATUS = 'completed'

export type ProjectPreloadRowState = 'waiting' | 'running' | 'loaded' | 'failed' | 'timedOut'

export interface ProjectPreloadRow {
  projectId: string
  name: string
  state: ProjectPreloadRowState
}

export interface ProjectSnapshot {
  project: GroupProject
  bomItems: BomItem[]
  chainNodes: ChainNode[]
  priceAlert: ProjectPriceAlert | null
  undercutOrders: ProjectSellOrder[]
  placedActions: PlacedAction[]
  positions: CharacterLocationRead[]
  transfers: ProjectStationTransfer[]
  transportLegs: ProjectTransportLegs
  stockProposal: IntermediateStockProposal | null
  members: GroupMember[]
  readAt: number
}

function isAdminOf(project: GroupProject): boolean {
  return project.myRole === 'owner' || project.myRole === 'admin'
}

async function readSnapshot(projectId: string, positions: CharacterLocationRead[]): Promise<ProjectSnapshot> {
  const projectPath = `${PROJECTS_ENDPOINT}/${projectId}`
  const projectRead = apiRequest<GroupProject>(projectPath)
  const [project, stockProposal, bomItems, chain, cockpit, placedActions, transfers, transportLegs] = await Promise.all([
    projectRead,
    projectRead.then(project => (project.myStatus === 'accepted' ? apiRequest<IntermediateStockProposal>(`${projectPath}/intermediate-stock-proposal`) : null)),
    apiRequest<BomItem[]>(`${projectPath}/bom`),
    apiRequest<ProjectChain>(`${projectPath}/chain`),
    apiRequest<ProjectCockpit>(`${projectPath}/cockpit`),
    apiRequest<PlacedAction[]>(`${projectPath}/place-actions`),
    apiRequest<ProjectStationTransfer[]>(`${projectPath}/station-transfers`),
    apiRequest<ProjectTransportLegs>(`${projectPath}/transport-legs`),
  ])
  const members = isAdminOf(project) ? await apiRequest<GroupMember[]>(`${projectPath}/members`) : []
  return {
    project,
    bomItems,
    chainNodes: chain.nodes,
    priceAlert: cockpit.priceAlert,
    undercutOrders: cockpit.undercutOrders,
    placedActions,
    positions,
    transfers,
    transportLegs,
    stockProposal,
    members,
    readAt: Date.now(),
  }
}

export const useProjectPreloadStore = defineStore('group-project-preload', () => {
  const rows = ref<ProjectPreloadRow[]>([])
  const listFailed = ref(false)
  const listRead = ref(false)
  const snapshots = new Map<string, ProjectSnapshot>()

  async function loadActiveProjects(): Promise<GroupProject[] | null> {
    try {
      const projects = await apiRequest<GroupProject[]>(PROJECTS_ENDPOINT)
      return projects.filter(project => project.status !== COMPLETED_PROJECT_STATUS)
    } catch {
      return null
    }
  }

  async function loadProject(row: ProjectPreloadRow, positions: CharacterLocationRead[]): Promise<void> {
    row.state = 'running'
    try {
      snapshots.set(row.projectId, await readSnapshot(row.projectId, positions))
      if (row.state === 'running') row.state = 'loaded'
    } catch {
      if (row.state === 'running') row.state = 'failed'
    }
  }

  async function preloadActiveProjects(): Promise<ProjectPreloadRow[]> {
    rows.value = []
    listFailed.value = false
    listRead.value = false
    const activeProjects = await loadActiveProjects()
    if (activeProjects === null) {
      listFailed.value = true
      listRead.value = true
      return rows.value
    }
    rows.value = activeProjects.map(project => ({ projectId: project.id, name: projectDisplayNameOf(project), state: 'waiting' }))
    listRead.value = true
    let positions: CharacterLocationRead[]
    try {
      positions = await apiRequest<CharacterLocationRead[]>(POSITIONS_ENDPOINT)
    } catch {
      rows.value.forEach((row) => { row.state = 'failed' })
      return rows.value
    }
    for (const row of rows.value) {
      if (row.state === 'waiting') await loadProject(row, positions)
    }
    return rows.value
  }

  function snapshotOf(projectId: string): ProjectSnapshot | null {
    const snapshot = snapshots.get(projectId)
    if (snapshot === undefined || Date.now() - snapshot.readAt > PROJECT_SNAPSHOT_MAX_AGE_MS) return null
    return snapshot
  }

  function rememberSnapshot(projectId: string, snapshot: ProjectSnapshot): void {
    snapshots.set(projectId, snapshot)
  }

  function giveUpOnPendingProjects(): void {
    rows.value
      .filter(row => row.state === 'waiting' || row.state === 'running')
      .forEach((row) => { row.state = 'timedOut' })
  }

  return { rows, listFailed, listRead, preloadActiveProjects, snapshotOf, rememberSnapshot, giveUpOnPendingProjects }
})
