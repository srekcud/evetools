import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_WORKSHOP_PROJECTS_ENDPOINT } from '@/services/keptEndpoints'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useSyncStore } from '@/stores/sync'
import type { components } from '@/types/api.generated'

export type WorkshopProject = components['schemas']['IndustryWorkshopProject']
export type WorkshopProjectMember = WorkshopProject['members'][number]
export type WorkshopProjectProfitStatus = WorkshopProject['profit']['status']

export const useIndustryWorkshopProjectsStore = defineStore('industry-workshop-projects', () => {
  const syncStore = useSyncStore()
  const rows = ref<WorkshopProject[]>([])
  const isLoaded = ref(false)
  const error = ref<string | null>(null)
  const isStale = ref(false)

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
    isStale.value = false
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
    isStale.value = true
  })

  useRefetchOnReconnect(fetchWorkshopProjects)

  return { rows, isLoaded, isShowingKept: kept.isShowingKept, error, isStale, showKeptAnswer, fetchWorkshopProjects }
})
