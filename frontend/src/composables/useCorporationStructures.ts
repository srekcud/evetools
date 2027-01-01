import { ref, watch } from 'vue'
import { apiRequest } from '@/services/api'
import { useSyncStore } from '@/stores/sync'
import type { CorporationMiningAccess } from '@/composables/useCorporationMiningExtractions'

const STRUCTURES_ENDPOINT = '/mining/corporation-structures'

export type StructureHealthState = 'ok' | 'low-fuel' | 'offline-service' | 'unknown'

export type StructureFuelStageValue = 'week' | 'three_days' | 'day' | 'empty'

export interface CorporationStructureRow {
  structureId: number
  name: string | null
  typeId: number | null
  typeName: string | null
  solarSystemId: number | null
  solarSystemName: string | null
  state: string
  health: StructureHealthState
  fuelDays: number | null
  fuelExpiresAt: string | null
  offlineServiceNames: string[]
  stage: StructureFuelStageValue | null
}

export interface CorporationStructures {
  corporationId: number
  access: CorporationMiningAccess
  lastSuccessAt: string | null
  structures: CorporationStructureRow[]
}

export interface CorporationStructuresResponse {
  corporations: CorporationStructures[]
}

export function useCorporationStructures() {
  const syncStore = useSyncStore()
  const corporations = ref<CorporationStructures[]>([])
  const isLoading = ref(false)
  const hasError = ref(false)

  async function load(): Promise<void> {
    isLoading.value = true
    try {
      const response = await apiRequest<CorporationStructuresResponse>(STRUCTURES_ENDPOINT)
      if (!Array.isArray(response.corporations)) throw new Error('Unexpected corporation structures payload')
      corporations.value = response.corporations
      hasError.value = false
    } catch (e) {
      console.error('Failed to load the corporation structures:', e)
      hasError.value = true
    } finally {
      isLoading.value = false
    }
  }

  watch(() => syncStore.corporationMiningExtractionsProgress, progress => {
    if (progress?.status === 'completed') void load()
  })

  return { corporations, isLoading, hasError, load }
}
