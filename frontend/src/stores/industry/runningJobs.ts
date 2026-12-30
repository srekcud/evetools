import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_RUNNING_JOBS_ENDPOINT } from '@/services/keptEndpoints'
import type { RunningJobsData } from './types'

export const useRunningJobsStore = defineStore('industry-running-jobs', () => {
  const data = ref<RunningJobsData | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)

  const kept = useKeptAnswer<RunningJobsData>(
    answer => {
      data.value = answer
    },
    () => {
      data.value = null
    },
  )

  function showKeptAnswer(): void {
    if (data.value === null) kept.showKept(INDUSTRY_RUNNING_JOBS_ENDPOINT)
  }

  async function fetchRunningJobs(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      await kept.reread(INDUSTRY_RUNNING_JOBS_ENDPOINT)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch running jobs'
    } finally {
      loading.value = false
    }
  }

  return { data, isShowingKept: kept.isShowingKept, loading, error, showKeptAnswer, fetchRunningJobs }
})
