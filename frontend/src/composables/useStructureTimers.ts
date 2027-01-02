import { ref, watch } from 'vue'
import { apiRequest } from '@/services/api'
import { useSyncStore } from '@/stores/sync'

const TIMERS_ENDPOINT = '/structure-timers'

export type StructureTimerKind = 'armor' | 'hull' | 'other'

export type StructureTimerSource = 'notification' | 'manual'

export interface StructureTimer {
  id: string
  corporationId: number
  structureId: number | null
  structureTypeId: number | null
  structureTypeName: string | null
  solarSystemId: number | null
  solarSystemName: string | null
  structureName: string | null
  kind: StructureTimerKind
  source: StructureTimerSource
  exitAt: string
  note: string | null
  createdAt: string
}

export interface NewStructureTimer {
  corporationId: number
  kind: StructureTimerKind
  solarSystemId: number
  structureName: string | null
  exitAt: string
  note: string | null
}

type StructureTimerPayload = Omit<StructureTimer, 'structureId' | 'structureTypeId' | 'structureTypeName' | 'solarSystemId' | 'solarSystemName' | 'structureName' | 'note'>
  & Partial<Pick<StructureTimer, 'structureId' | 'structureTypeId' | 'structureTypeName' | 'solarSystemId' | 'solarSystemName' | 'structureName' | 'note'>>

function normalize(payload: StructureTimerPayload): StructureTimer {
  return {
    ...payload,
    structureId: payload.structureId ?? null,
    structureTypeId: payload.structureTypeId ?? null,
    structureTypeName: payload.structureTypeName ?? null,
    solarSystemId: payload.solarSystemId ?? null,
    solarSystemName: payload.solarSystemName ?? null,
    structureName: payload.structureName ?? null,
    note: payload.note ?? null,
  }
}

export function useStructureTimers() {
  const syncStore = useSyncStore()
  const timers = ref<StructureTimer[]>([])
  const isLoading = ref(false)
  const hasError = ref(false)

  async function load(): Promise<void> {
    isLoading.value = true
    try {
      const response = await apiRequest<StructureTimerPayload[]>(TIMERS_ENDPOINT)
      if (!Array.isArray(response)) throw new Error('Unexpected structure timers payload')
      timers.value = response.map(normalize)
      hasError.value = false
    } catch (e) {
      console.error('Failed to load the structure timers:', e)
      hasError.value = true
    } finally {
      isLoading.value = false
    }
  }

  async function create(timer: NewStructureTimer): Promise<void> {
    await apiRequest<StructureTimerPayload>(TIMERS_ENDPOINT, { method: 'POST', body: JSON.stringify(timer) })
    await load()
  }

  async function remove(id: string): Promise<void> {
    await apiRequest<void>(`${TIMERS_ENDPOINT}/${id}`, { method: 'DELETE' })
    await load()
  }

  watch(() => syncStore.structureTimersSignal, () => {
    void load()
  })

  return { timers, isLoading, hasError, load, create, remove }
}
