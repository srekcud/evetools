import { ref, watch, type Ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useGroupContributionStore } from '@/stores/group-industry/contribution'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem } from '@/stores/group-industry/types'
import { useSyncStore } from '@/stores/sync'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'

interface DetailContributeOptions {
  projectId: Readonly<Ref<string>>
  activeTab: Readonly<Ref<ProjectDetailTab | null>>
  loadCockpit: (id: string) => Promise<void>
}

export function useGroupIndustryDetailContribute({ projectId, activeTab, loadCockpit }: DetailContributeOptions) {
  const route = useRoute()
  const router = useRouter()
  const projectStore = useGroupProjectStore()
  const contributionStore = useGroupContributionStore()
  const syncStore = useSyncStore()

  // Contribute modal state
  const showContributeModal = ref(false)
  const prefilledBomItem = ref<BomItem | undefined>(undefined)

  function openContributeModal(bomItem?: BomItem): void {
    prefilledBomItem.value = bomItem
    showContributeModal.value = true
  }

  function openContributionOfQuery(): void {
    const lineId = route.query.contribute
    if (typeof lineId !== 'string') return
    const line = projectStore.bomItems.find(item => item.id === lineId)
    if (line !== undefined) openContributeModal(line)
    const { contribute: _consumed, ...remainingQuery } = route.query
    router.replace({ query: remainingQuery })
  }

  watch(() => route.query.contribute, openContributionOfQuery)

  function onContributionSubmitted(): void {
    showContributeModal.value = false
    if (syncStore.isConnected) return
    projectStore.fetchBom(projectId.value)
    projectStore.fetchProjectDetail(projectId.value)
    loadCockpit(projectId.value)
    if (activeTab.value === 'contributions') {
      contributionStore.fetchContributions(projectId.value)
    }
  }

  return { showContributeModal, prefilledBomItem, openContributeModal, openContributionOfQuery, onContributionSubmitted }
}
