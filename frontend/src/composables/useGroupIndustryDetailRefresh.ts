import { ref, watch, type Ref } from 'vue'
import { useGroupActivityStore } from '@/stores/group-industry/activity'
import { useGroupContributionStore } from '@/stores/group-industry/contribution'
import { useGroupDistributionStore, type ReadProjectResource } from '@/stores/group-industry/distribution'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupSettlementStore } from '@/stores/group-industry/settlement'
import { useGroupSurplusStore } from '@/stores/group-industry/surplus'
import type { SharedReadOptions } from '@/stores/group-industry/sharedInFlightReads'
import type { ProjectCockpit } from '@/stores/group-industry/types'
import { useSyncStore } from '@/stores/sync'
import { useCoalescedGroupProjectEvents } from '@/composables/useCoalescedGroupProjectEvents'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useFlash } from '@/composables/useUpdateFlash'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'
import { flowReadsFor, refreshesWithSettlementBlock, type FlowRead, type GroupProjectRefresh } from '@/views/GroupIndustry/groupProjectRefreshes'

const EVENT_READ: SharedReadOptions = { fresh: true }
const STRUCTURE_ACCESS_CHANGED_ACTION = 'structure_access_changed'
const PROJECT_SYNC_ACTION = 'industry_project_synced'
const SECTION_READ_FRESH_MS = 5 * 60 * 1000

interface DetailRefreshOptions {
  projectId: Readonly<Ref<string>>
  activeTab: Readonly<Ref<ProjectDetailTab | null>>
  canRecordSales: Readonly<Ref<boolean>>
  showSettlementBlock: Readonly<Ref<boolean>>
  containerCount: Readonly<Ref<number>>
  loadMembers: (id: string) => Promise<void>
  refreshFlow: (id: string, reads?: FlowRead[]) => Promise<void>[]
  financesOpenAtMount: boolean
}

export function useGroupIndustryDetailRefresh(options: DetailRefreshOptions) {
  const { projectId, activeTab, canRecordSales, showSettlementBlock, containerCount, loadMembers, refreshFlow, financesOpenAtMount } = options
  const projectStore = useGroupProjectStore()
  const contributionStore = useGroupContributionStore()
  const distributionStore = useGroupDistributionStore()
  const settlementStore = useGroupSettlementStore()
  const surplusStore = useGroupSurplusStore()
  const placeActionsStore = useGroupPlaceActionsStore()
  const activityStore = useGroupActivityStore()
  const syncStore = useSyncStore()

  const cockpit = ref<ProjectCockpit | null>(null)
  const cockpitAnswered = ref(false)

  async function loadCockpit(id: string, readOptions?: SharedReadOptions): Promise<void> {
    await projectStore.fetchCockpit(id, readOptions)
    cockpit.value = projectStore.cockpit
    cockpitAnswered.value = true
  }

  function isStillFresh(resource: ReadProjectResource): boolean {
    return syncStore.isConnected && distributionStore.wasReadWithin(resource, SECTION_READ_FRESH_MS)
  }

  function loadFinances(id: string): Promise<void> {
    return Promise.all([
      isStillFresh('distribution') ? Promise.resolve() : distributionStore.fetchDistribution(id),
      isStillFresh('sales') ? Promise.resolve() : distributionStore.fetchSales(id),
      ...(showSettlementBlock.value ? [] : [settlementStore.fetchForProject(id)]),
    ]).then(() => undefined)
  }

  if (financesOpenAtMount) {
    void loadFinances(projectId.value)
  }

  let containerVerificationRequestedFor: string | null = null

  watch(
    () => [activeTab.value, projectId.value, containerCount.value] as const,
    ([tab, id, count]) => {
      if (tab !== 'bom' || count === 0 || containerVerificationRequestedFor === id) return
      containerVerificationRequestedFor = id
      void projectStore.fetchContainerVerification(id)
    },
    { immediate: true },
  )

  const refreshGroupProject: Record<GroupProjectRefresh, (id: string, readOptions?: SharedReadOptions) => Promise<void>> = {
    bom: projectStore.fetchBom,
    contributions: contributionStore.fetchContributions,
    members: loadMembers,
    projectDetail: projectStore.fetchProjectDetail,
    sales: distributionStore.fetchSales,
    saleSuggestions: id => (canRecordSales.value ? distributionStore.fetchSaleSuggestions(id) : Promise.resolve()),
    distribution: id => Promise.all([distributionStore.fetchDistribution(id), settlementStore.fetchForProject(id)]).then(() => undefined),
    settlement: settlementStore.fetchForProject,
    surplus: surplusStore.fetchSurplus,
    cockpit: loadCockpit,
    activity: activityStore.fetchActivity,
  }

  const { isFlashing: projectUpdated, flash: flashProject } = useFlash()

  const { enqueue: enqueueProjectChange } = useCoalescedGroupProjectEvents(
    () => projectId.value,
    (actions) => {
      if (actions.includes(STRUCTURE_ACCESS_CHANGED_ACTION)) placeActionsStore.finishAccessCheck()
      const refreshes = refreshesWithSettlementBlock(actions, activeTab.value, showSettlementBlock.value)
      const reads = refreshes.map(refresh => refreshGroupProject[refresh](projectId.value, EVENT_READ))
      const flowReads = flowReadsFor(actions).filter(read => !(read === 'sales' && refreshes.includes('sales')) && !(read === 'distribution' && refreshes.includes('distribution')))
      return Promise.all([...reads, ...refreshFlow(projectId.value, flowReads)]).then(flashProject)
    },
  )

  watch(
    () => syncStore.getSyncProgress('industry-project'),
    (progress) => {
      if (progress?.data?.projectId === projectId.value) enqueueProjectChange(PROJECT_SYNC_ACTION)
    },
  )

  useRefetchOnReconnect(() => Promise.all([
    refreshGroupProject.bom(projectId.value),
    refreshGroupProject.projectDetail(projectId.value),
    refreshGroupProject.cockpit(projectId.value),
    ...refreshFlow(projectId.value),
  ]).then(flashProject))

  // Tab switching triggers lazy data loading
  watch(activeTab, (tab) => {
    if (tab === 'contributions') {
      contributionStore.fetchContributions(projectId.value)
    } else if (tab === 'distribution') {
      loadFinances(projectId.value)
    } else if (tab === 'members') {
      if (!isStillFresh('members')) loadMembers(projectId.value)
    } else if (tab === 'journal') {
      activityStore.fetchActivity(projectId.value)
    }
  })

  return { cockpit, cockpitAnswered, loadCockpit, projectUpdated, refreshGroupProject }
}
