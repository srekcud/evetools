import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_WORKSHOP_PROJECTS_ENDPOINT } from '@/services/keptEndpoints'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useSyncStore } from '@/stores/sync'
import type { GroupMemberRole, ProjectPhase } from '@/stores/group-industry/types'

export type WorkshopProjectProfitStatus = 'awaiting_sales' | 'forecast' | 'provisional' | 'final' | 'unknown'

export type WorkshopProjectMember = {
  characterId: number | null
  characterName: string
  role: GroupMemberRole
}

export type WorkshopProject = {
  projectId: string
  members: WorkshopProjectMember[]
  corporationName: string | null
  phases: ProjectPhase[]
  profit: { amount: number | null; status: WorkshopProjectProfitStatus }
  engagedCapital: number | null
}

export const useIndustryWorkshopProjectsStore = defineStore('industry-workshop-projects', () => {
  const syncStore = useSyncStore()
  const rows = ref<WorkshopProject[]>([])
  const isLoaded = ref(false)
  const error = ref<string | null>(null)

  const kept = useKeptAnswer<WorkshopProject[]>(
    answer => {
      rows.value = answer
      isLoaded.value = true
    },
    () => {
      rows.value = []
      isLoaded.value = false
    },
  )

  function showKeptAnswer(): void {
    if (!isLoaded.value) kept.showKept(INDUSTRY_WORKSHOP_PROJECTS_ENDPOINT)
  }

  async function fetchWorkshopProjects(): Promise<void> {
    try {
      await kept.reread(INDUSTRY_WORKSHOP_PROJECTS_ENDPOINT)
      error.value = null
    } catch (e) {
      rows.value = []
      isLoaded.value = false
      error.value = e instanceof Error ? e.message : 'Failed to fetch the workshop projects'
    }
  }

  watch(() => syncStore.getSyncProgress('industry-project'), () => {
    void fetchWorkshopProjects()
  })

  useRefetchOnReconnect(fetchWorkshopProjects)

  return { rows, isLoaded, isShowingKept: kept.isShowingKept, error, showKeptAnswer, fetchWorkshopProjects }
})
