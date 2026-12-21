import { defineStore } from 'pinia'
import { ref } from 'vue'
import type { BomItem, CharacterLocationRead, ChainNode, GroupMember, GroupProject, IntermediateStockProposal, PlacedAction, ProjectPriceAlert, ProjectSellOrder, ProjectStationTransfer, ProjectTransportLegs } from './types'

export const PROJECT_SNAPSHOT_MAX_AGE_MS = 10 * 60 * 1000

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

export const useProjectPreloadStore = defineStore('group-project-preload', () => {
  const rows = ref<ProjectPreloadRow[]>([])
  const listFailed = ref(false)

  async function preloadActiveProjects(): Promise<ProjectPreloadRow[]> {
    return []
  }

  function snapshotOf(_projectId: string): ProjectSnapshot | null {
    return null
  }

  function rememberSnapshot(_projectId: string, _snapshot: ProjectSnapshot): void {}

  function giveUpOnPendingProjects(): void {}

  return { rows, listFailed, preloadActiveProjects, snapshotOf, rememberSnapshot, giveUpOnPendingProjects }
})
