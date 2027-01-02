import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { components } from '@/types/api.generated'

export type FleetDoctrineCorporation = components['schemas']['FleetDoctrineCorporation']
export type CorporationBoard = FleetDoctrineCorporation['corporations'][number]
export type CorporationBoardFit = CorporationBoard['fits'][number]
export type CorporationBoardPilot = CorporationBoardFit['pilots'][number]

const DOCTRINES_PATH = '/industry/doctrines'
const SETTINGS_PATH = '/me/settings'

function messageOf(cause: unknown, fallback: string): string {
  return cause instanceof Error ? cause.message : fallback
}

export const useDoctrineCorporationStore = defineStore('industry-doctrine-corporation', () => {
  const board = ref<FleetDoctrineCorporation | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const saving = ref(false)
  const saveError = ref<string | null>(null)

  let latestRequest = 0

  async function fetchBoard(doctrineId: string): Promise<void> {
    const request = ++latestRequest
    loading.value = true
    error.value = null
    try {
      const read = await apiRequest<FleetDoctrineCorporation>(`${DOCTRINES_PATH}/${doctrineId}/corporation`)
      if (request === latestRequest) board.value = read
    } catch (cause) {
      if (request === latestRequest) {
        board.value = null
        error.value = messageOf(cause, 'Failed to read the corporation board')
      }
    } finally {
      if (request === latestRequest) loading.value = false
    }
  }

  async function shareSkills(doctrineId: string, enabled: boolean): Promise<void> {
    saving.value = true
    saveError.value = null
    try {
      await apiRequest(SETTINGS_PATH, {
        method: 'PATCH',
        body: JSON.stringify({ shareSkillsWithCorporation: enabled }),
      })
    } catch (cause) {
      saveError.value = messageOf(cause, 'Failed to save the sharing choice')
      saving.value = false
      return
    }
    saving.value = false
    await fetchBoard(doctrineId)
  }

  function clear(): void {
    latestRequest++
    board.value = null
    loading.value = false
    error.value = null
    saveError.value = null
  }

  return { board, loading, error, saving, saveError, fetchBoard, shareSkills, clear }
})
