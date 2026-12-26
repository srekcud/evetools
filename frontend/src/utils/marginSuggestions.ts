import type { GroupProject } from '@/stores/group-industry/types'
import type { ProductionOpportunity } from '@/stores/industry/types'

export const OPPORTUNITY_SUGGESTION_COUNT = 5

const COMPLETED_PROJECT_STATUS = 'completed'

export interface MarginSuggestion {
  typeId: number
  typeName: string
}

export interface MarginSuggestions {
  projectProducts: MarginSuggestion[]
  opportunities: MarginSuggestion[]
}

export function marginSuggestionsOf(
  projects: readonly Pick<GroupProject, 'status' | 'items'>[],
  opportunityRows: readonly Pick<ProductionOpportunity, 'typeId' | 'typeName'>[],
): MarginSuggestions {
  const projectProducts = new Map<number, MarginSuggestion>()
  for (const project of projects.filter(candidate => candidate.status !== COMPLETED_PROJECT_STATUS)) {
    for (const item of project.items) {
      projectProducts.set(item.typeId, projectProducts.get(item.typeId) ?? { typeId: item.typeId, typeName: item.typeName })
    }
  }
  const opportunities: MarginSuggestion[] = []
  for (const row of opportunityRows) {
    if (row.typeName !== null && !projectProducts.has(row.typeId)) {
      opportunities.push({ typeId: row.typeId, typeName: row.typeName })
    }
  }
  return { projectProducts: [...projectProducts.values()], opportunities: opportunities.slice(0, OPPORTUNITY_SUGGESTION_COUNT) }
}
