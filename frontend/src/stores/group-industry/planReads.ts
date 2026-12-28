import { apiRequest } from '@/services/api'
import type { ProjectTransportLegs, ProjectWorkStations, SourcingDecisions, TypeStationQuantities } from './types'

export type SetupPlanPart = 'workStations' | 'sourcingDecisions'
export type PlanPart = SetupPlanPart | 'stationQuantities' | 'transportLegs'

export const SETUP_PLAN_PARTS: readonly SetupPlanPart[] = ['workStations', 'sourcingDecisions']

export type PlanReads = {
  id: string
  workStations: ProjectWorkStations | null
  sourcingDecisions: SourcingDecisions | null
  stationQuantities: TypeStationQuantities[] | null
  transportLegs: ProjectTransportLegs | null
  errors: Partial<Record<SetupPlanPart, string>>
}

export function readPlanParts(projectId: string, parts: readonly PlanPart[]): Promise<PlanReads> {
  return apiRequest<PlanReads>(`/industry/projects/${projectId}/plan-reads?parts=${parts.join(',')}`)
}

export async function setupPartOf<Part extends SetupPlanPart>(reads: Promise<PlanReads>, part: Part): Promise<NonNullable<PlanReads[Part]>> {
  const read = await reads
  const value = read[part]
  if (value === null) {
    throw new Error(read.errors[part] ?? `The plan reads carry no ${part}`)
  }
  return value
}

export async function stationQuantitiesOf(reads: Promise<PlanReads>): Promise<TypeStationQuantities[]> {
  const { stationQuantities } = await reads
  if (stationQuantities === null) {
    throw new Error('The plan reads carry no stationQuantities')
  }
  return stationQuantities
}
