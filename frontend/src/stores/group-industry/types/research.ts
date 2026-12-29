import type { InventionUnknownReason, ProfitMarginInventionOption } from '@/stores/industry/types'
import type { ProjectMissingData } from './chain'

export type ResearchVerdict = 'worth' | 'not_worth' | 'unknown'

export interface ResearchDuration {
  targetLevel: number
  seconds: number | null
  missingData: ProjectMissingData[]
}

export interface ResearchCost {
  amount: number | null
  missingData: ProjectMissingData[]
}

export interface ResearchRow {
  typeId: number
  typeName: string | null
  currentLevel: number
  targetLevel: number
  runs: number
  materialSaving: number | null
  researchCost: number | null
  net: number | null
  verdict: ResearchVerdict
  missingData: ProjectMissingData[]
  meResearchDuration: ResearchDuration
  teResearchDuration: ResearchDuration | null
  teResearchCost: ResearchCost | null
}

export interface ProjectResearch {
  id: string
  rows: ResearchRow[]
}

export type ProjectInventionOption = Omit<ProfitMarginInventionOption, 'bestMargin'>

export interface ProjectInventionProduct {
  typeId: number
  typeName: string | null
  runs: number
  me: number
  te: number
  selectedDecryptorTypeId: number | null
  planningFallback: InventionPlanningFallback
  ignoredEfficiency?: { me: number, te: number, keptMe: number, keptTe: number } | null
  invention: {
    baseProbability: number | null
    unknownReason: InventionUnknownReason | null
    datacores: (string | null)[]
    datacoresCostPerAttempt: number | null
    inventor: { characterId: string, characterName: string, skillsKnown: boolean } | null
    options: ProjectInventionOption[]
  }
}

export type InventionPlanningFallback = 'none' | 'no_inventor' | 'unknown_skills'

export interface ProjectInvention {
  id: string
  appliedInventor: { characterId: string, characterName: string } | null
  products: ProjectInventionProduct[]
}
