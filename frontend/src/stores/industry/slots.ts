import { defineStore } from 'pinia'
import { ref } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_SLOTS_ENDPOINT } from '@/services/keptEndpoints'
import type { SlotTrackerData } from './types'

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
    if (data.value === null) kept.showKept(INDUSTRY_SLOTS_ENDPOINT)
  }

  async function fetchSlots(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      await kept.reread(INDUSTRY_SLOTS_ENDPOINT)
      lastFetchAt.value = new Date()
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to fetch slot data'
    } finally {
      loading.value = false
    }
  }

  async function loadSlots(): Promise<void> {
    if (kept.showIfFresh(INDUSTRY_SLOTS_ENDPOINT)) return
    await fetchSlots()
  }

  function clearError(): void {
    error.value = null
  }

  return { data, isShowingKept: kept.isShowingKept, loading, error, lastFetchAt, showKeptAnswer, loadSlots, fetchSlots, clearError }
})
