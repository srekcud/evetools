import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import type { SlotTrackerData } from './types'

const SLOTS_ENDPOINT = '/industry/slots'

export const useSlotsStore = defineStore('industry-slots', () => {
  const data = ref<SlotTrackerData | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const lastFetchAt = ref<Date | null>(null)

  const kept = useKeptAnswer<SlotTrackerData>(
    answer => {
      data.value = answer
    },
    () => {
      data.value = null
    },
  )

  function showKeptAnswer(): void {
    if (data.value === null) kept.showKept(SLOTS_ENDPOINT)
  }

  async function fetchSlots(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      await kept.reread(SLOTS_ENDPOINT)
      lastFetchAt.value = new Date()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch slot data'
    } finally {
      loading.value = false
    }
  }

  function clearError(): void {
    error.value = null
  }

  return { data, isShowingKept: kept.isShowingKept, loading, error, lastFetchAt, showKeptAnswer, fetchSlots, clearError }
})
