export interface StationQuantity {
  locationId: number | null
  stationName: string | null
  needed: number
  consumed: number
  inProduction: number
  onSite: number | null
  out: number | null
  toBring: number | null
  inTransit: number | null
  unknownReason: string | null
}

export interface TypeStationQuantities {
  typeId: number
  typeName: string
  lineIds: string[]
  unknownReason: string | null
  stations: StationQuantity[] | null
}

export type StructureHealthState = 'ok' | 'low-fuel' | 'offline-service' | 'unknown'

export interface StructureHealthRow {
  structureId: string
  name: string
  kind: string
  state: StructureHealthState
  fuelDays: number | null
  offlineServices: string[]
  facilityTaxPercent: number | null
}

export interface ProjectStructureHealth {
  id: string
  lowFuelThresholdDays: number
  rows: StructureHealthRow[]
}

export interface ProjectReferenceRow {
  productTypeId: number
  projectId: string
  completedAt: string
  units: number | null
  unitCost: number | null
  marginPercent: number | null
}

export interface ProjectReferences {
  id: string
  rows: ProjectReferenceRow[]
}

export interface ProjectSurplusLine {
  lineId: string
  typeId: number
  typeName: string
  requiredQuantity: number
  contributedQuantity: number
  surplusQuantity: number
  unitPrice: number | null
  surplusValue: number | null
  source: 'contribution' | 'production'
}

export interface ProjectSurplus {
  id: string
  totalValue: number | null
  stored: boolean
  storedAt: string | null
  storedBy: string | null
  lines: ProjectSurplusLine[]
}

export interface ProjectActivityEvent {
  id: string
  kind: string
  occurredAt: string
  data: Record<string, unknown>
}

export interface ProjectRunningJob {
  characterName: string
  typeId: number
  typeName: string
  jobCount: number
  runs: number
  startedAt: string | null
  endsAt: string
  cost: number | null
}

export interface ProjectActivity {
  events: ProjectActivityEvent[]
  runningJobs: ProjectRunningJob[]
}
