import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { components } from '@/types/api.generated'

type GeneratedFleetDoctrine = components['schemas']['FleetDoctrine']
export type FleetDoctrineFit = GeneratedFleetDoctrine['fits'][number] & { eft?: string }
export type FleetDoctrine = Omit<GeneratedFleetDoctrine, 'createdAt' | 'fits'> & { fits: FleetDoctrineFit[] }
export type FleetDoctrineSummary = Omit<components['schemas']['FleetDoctrineSummary'], 'createdAt'>
export type FleetDoctrinePilot = FleetDoctrineFit['pilots'][number]
export type FlyingVerdict = FleetDoctrinePilot['verdict']
export type CreateFleetDoctrineInput = { name: string, eft: string }
export type CharacterFittings = components['schemas']['CharacterFittings']['characters'][number]
export type GameFitting = CharacterFittings['fittings'][number]
export type CharacterFittingsStatus = CharacterFittings['status']

const DOCTRINES_PATH = '/industry/doctrines'
const CHARACTER_FITTINGS_PATH = '/industry/character-fittings'

function messageOf(cause: unknown, fallback: string): string {
  return cause instanceof Error ? cause.message : fallback
}

function summaryOf(doctrine: FleetDoctrine): FleetDoctrineSummary {
  return {
    id: doctrine.id,
    name: doctrine.name,
    fits: doctrine.fits.map(fit => ({
      id: fit.id,
      name: fit.name,
      hullTypeId: fit.hullTypeId,
      hullName: fit.hullName,
      countByVerdict: fit.countByVerdict,
    })),
  }
}

export const useDoctrinesStore = defineStore('industry-doctrines', () => {
  const doctrines = ref<FleetDoctrineSummary[]>([])
  const selected = ref<FleetDoctrine | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)
  const detailLoading = ref(false)
  const detailError = ref<string | null>(null)
  const characterFittings = ref<CharacterFittings[]>([])
  const characterFittingsLoading = ref(false)
  const characterFittingsError = ref<string | null>(null)

  async function fetchCharacterFittings(): Promise<void> {
    characterFittingsLoading.value = true
    characterFittingsError.value = null
    try {
      const response = await apiRequest<components['schemas']['CharacterFittings']>(CHARACTER_FITTINGS_PATH)
      characterFittings.value = response.characters
    } catch (cause) {
      characterFittingsError.value = messageOf(cause, 'Failed to read the fittings saved in game')
    } finally {
      characterFittingsLoading.value = false
    }
  }

  let latestDetailRequest = 0

  function keep(doctrine: FleetDoctrine): void {
    selected.value = doctrine
    const summary = summaryOf(doctrine)
    doctrines.value = doctrines.value.some(candidate => candidate.id === doctrine.id)
      ? doctrines.value.map(candidate => (candidate.id === doctrine.id ? summary : candidate))
      : [summary, ...doctrines.value]
  }

  async function fetchDoctrines(): Promise<void> {
    loading.value = true
    error.value = null
    try {
      doctrines.value = await apiRequest<FleetDoctrineSummary[]>(DOCTRINES_PATH)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch fleet doctrines')
    } finally {
      loading.value = false
    }
  }

  async function fetchDoctrine(id: string): Promise<void> {
    const request = ++latestDetailRequest
    detailLoading.value = true
    detailError.value = null
    try {
      const doctrine = await apiRequest<FleetDoctrine>(`${DOCTRINES_PATH}/${id}`)
      if (request === latestDetailRequest) selected.value = doctrine
    } catch (cause) {
      if (request === latestDetailRequest) detailError.value = messageOf(cause, 'Failed to fetch the fleet doctrine')
    } finally {
      if (request === latestDetailRequest) detailLoading.value = false
    }
  }

  async function createDoctrine(input: CreateFleetDoctrineInput): Promise<FleetDoctrine> {
    const created = await apiRequest<FleetDoctrine>(DOCTRINES_PATH, {
      method: 'POST',
      body: JSON.stringify(input),
    })
    keep(created)
    return created
  }

  async function addFits(doctrineId: string, eft: string): Promise<FleetDoctrine> {
    const updated = await apiRequest<FleetDoctrine>(`${DOCTRINES_PATH}/${doctrineId}/fits`, {
      method: 'POST',
      body: JSON.stringify({ eft }),
    })
    keep(updated)
    return updated
  }

  async function deleteFit(doctrineId: string, fitId: string): Promise<void> {
    await apiRequest(`${DOCTRINES_PATH}/${doctrineId}/fits/${fitId}`, { method: 'DELETE' })
    const updated = await apiRequest<FleetDoctrine>(`${DOCTRINES_PATH}/${doctrineId}`)
    keep(updated)
  }

  async function deleteDoctrine(doctrineId: string): Promise<void> {
    await apiRequest(`${DOCTRINES_PATH}/${doctrineId}`, { method: 'DELETE' })
    doctrines.value = doctrines.value.filter(doctrine => doctrine.id !== doctrineId)
    if (selected.value?.id === doctrineId) selected.value = null
  }

  function closeDoctrine(): void {
    latestDetailRequest++
    selected.value = null
    detailLoading.value = false
    detailError.value = null
  }

  return {
    doctrines, selected, loading, error, detailLoading, detailError,
    characterFittings, characterFittingsLoading, characterFittingsError, fetchCharacterFittings,
    fetchDoctrines, fetchDoctrine, createDoctrine, addFits, deleteFit, deleteDoctrine, closeDoctrine,
  }
})
