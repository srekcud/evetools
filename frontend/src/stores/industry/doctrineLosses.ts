import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { components } from '@/types/api.generated'

export type FleetDoctrineLosses = components['schemas']['FleetDoctrineLosses']
export type FleetDoctrineRestock = components['schemas']['FleetDoctrineRestock']
export type DoctrineHullLoss = FleetDoctrineLosses['hulls'][number]
export type LossReadingCharacter = FleetDoctrineLosses['characters'][number]
export type LossReadingStatus = LossReadingCharacter['status']

export const LOSS_PERIODS_IN_DAYS = [7, 14, 30] as const
export const DEFAULT_LOSS_PERIOD_IN_DAYS = 7

const LOSSES_PATH = '/industry/doctrine-losses'

function messageOf(cause: unknown, fallback: string): string {
  return cause instanceof Error ? cause.message : fallback
}

export const useDoctrineLossesStore = defineStore('industry-doctrine-losses', () => {
  const losses = ref<FleetDoctrineLosses | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const restocking = ref(false)
  const restockError = ref<string | null>(null)
  const restocked = ref<FleetDoctrineRestock | null>(null)

  let latestRequest = 0

  async function fetchLosses(days: number): Promise<void> {
    const request = ++latestRequest
    loading.value = true
    error.value = null
    restocked.value = null
    restockError.value = null
    try {
      const read = await apiRequest<FleetDoctrineLosses>(`${LOSSES_PATH}?days=${days}`)
      if (request === latestRequest) losses.value = read
    } catch (cause) {
      if (request === latestRequest) {
        losses.value = null
        error.value = messageOf(cause, 'Failed to read the losses')
      }
    } finally {
      if (request === latestRequest) loading.value = false
    }
  }

  async function restock(days: number): Promise<void> {
    restocking.value = true
    restockError.value = null
    restocked.value = null
    try {
      restocked.value = await apiRequest<FleetDoctrineRestock>(`${LOSSES_PATH}/restock`, {
        method: 'POST',
        body: JSON.stringify({ days }),
      })
    } catch (cause) {
      restockError.value = messageOf(cause, 'Failed to raise the stockpile targets')
    } finally {
      restocking.value = false
    }
  }

  return { losses, loading, error, restocking, restockError, restocked, fetchLosses, restock }
})
