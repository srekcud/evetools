import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { readPlanParts, setupPartOf, type SetupPlanPart } from './planReads'
import type { ProjectWorkStations, SetupMarketWrite, SourcingDecisions } from './types'

export type SetupSaveInput = {
  workStations: Record<string, string>
  blacklistTypeIds: number[] | null
  markets: SetupMarketWrite[]
}

type SourcingQuery = { buy: number[]; build: number[] }

export const SLOT_HOUR_STORAGE_KEY = 'evetools_sourcing_slot_hour_value'
export const REALIZED_SLOT_HOUR = 'realized'

function queryStringOf(query: SourcingQuery | undefined, slotHourOption: string): string {
  const parts: string[] = []
  if (query !== undefined && query.buy.length > 0) parts.push(`buy=${query.buy.join(',')}`)
  if (query !== undefined && query.build.length > 0) parts.push(`build=${query.build.join(',')}`)
  if (slotHourOption !== '') parts.push(`slotHourValue=${encodeURIComponent(slotHourOption)}`)
  return parts.length === 0 ? '' : `?${parts.join('&')}`
}

function readStoredSlotHourOption(): string {
  try {
    return localStorage.getItem(SLOT_HOUR_STORAGE_KEY) ?? ''
  } catch {
    return ''
  }
}

function writeStoredSlotHourOption(option: string): void {
  try {
    if (option === '') localStorage.removeItem(SLOT_HOUR_STORAGE_KEY)
    else localStorage.setItem(SLOT_HOUR_STORAGE_KEY, option)
  } catch {
    return
  }
}

export const useProjectSetupStore = defineStore('group-project-setup', () => {
  const workStations = ref<ProjectWorkStations | null>(null)
  const decisions = ref<SourcingDecisions | null>(null)
  const baselineTotal = ref<number | null>(null)
  const workStationsError = ref<string | null>(null)
  const decisionsError = ref<string | null>(null)
  const saveError = ref<string | null>(null)
  const saving = ref(false)
  const slotHourOption = ref(readStoredSlotHourOption())
  let latestDecisionsRequest = 0
  let latestWorkStationsRequest = 0
  let baselineProjectId: string | null = null

  async function adoptWorkStations(read: () => Promise<ProjectWorkStations>): Promise<void> {
    const request = ++latestWorkStationsRequest
    workStationsError.value = null
    try {
      const fetched = await read()
      if (request === latestWorkStationsRequest) workStations.value = fetched
    } catch (e) {
      if (request !== latestWorkStationsRequest) return
      workStations.value = null
      workStationsError.value = e instanceof Error ? e.message : 'Failed to fetch work stations'
    }
  }

  async function adoptDecisions(projectId: string, read: () => Promise<SourcingDecisions>): Promise<void> {
    const request = ++latestDecisionsRequest
    decisionsError.value = null
    try {
      const fetched = await read()
      if (request !== latestDecisionsRequest) return
      decisions.value = fetched
      if (baselineProjectId !== projectId) {
        baselineProjectId = projectId
        baselineTotal.value = fetched.totals.total
      }
    } catch (e) {
      if (request !== latestDecisionsRequest) return
      decisions.value = null
      decisionsError.value = e instanceof Error ? e.message : 'Failed to fetch sourcing decisions'
    }
  }

  function fetchWorkStations(projectId: string): Promise<void> {
    return adoptWorkStations(() => apiRequest<ProjectWorkStations>(`/industry/projects/${projectId}/work-stations`))
  }

  function fetchSourcingDecisions(projectId: string, query?: SourcingQuery, withSlotHours = false): Promise<void> {
    const option = withSlotHours ? slotHourOption.value : ''
    return adoptDecisions(projectId, () => apiRequest<SourcingDecisions>(`/industry/projects/${projectId}/sourcing-decisions${queryStringOf(query, option)}`))
  }

  function rememberSlotHourOption(option: string): void {
    slotHourOption.value = option
    writeStoredSlotHourOption(option)
  }

  async function fetchSetupParts(projectId: string, parts: readonly SetupPlanPart[]): Promise<void> {
    const reads = readPlanParts(projectId, parts)
    await Promise.all(parts.map(part => part === 'workStations'
      ? adoptWorkStations(() => setupPartOf(reads, part))
      : adoptDecisions(projectId, () => setupPartOf(reads, part))))
  }

  async function saveSetup(projectId: string, input: SetupSaveInput): Promise<boolean> {
    saving.value = true
    saveError.value = null
    try {
      const markets: Record<number, SetupMarketWrite['market']> = {}
      for (const write of input.markets) markets[write.typeId] = write.market
      const body = input.blacklistTypeIds === null
        ? { workStations: input.workStations, markets }
        : { workStations: input.workStations, blacklistTypeIds: input.blacklistTypeIds, markets }
      await apiRequest(`/industry/projects/${projectId}/setup`, { method: 'POST', body: JSON.stringify(body) })
      return true
    } catch (e) {
      saveError.value = e instanceof Error ? e.message : 'Failed to save the project setup'
      return false
    } finally {
      saving.value = false
    }
  }

  return { workStations, decisions, baselineTotal, workStationsError, decisionsError, saveError, saving, slotHourOption, fetchWorkStations, fetchSourcingDecisions, rememberSlotHourOption, fetchSetupParts, saveSetup }
})
