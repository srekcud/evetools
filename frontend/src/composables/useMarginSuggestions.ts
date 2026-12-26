import { computed, ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { GroupProject } from '@/stores/group-industry/types'
import { useOpportunitiesStore } from '@/stores/industry/opportunities'
import { marginSuggestionsOf } from '@/utils/marginSuggestions'

export function useMarginSuggestions() {
  const projects = ref<GroupProject[]>([])
  const opportunities = useOpportunitiesStore()
  const suggestions = computed(() => marginSuggestionsOf(projects.value, opportunities.result === null || opportunities.result === undefined ? [] : opportunities.result.rows))

  async function loadProjects(): Promise<void> {
    try {
      const loaded = await apiRequest<GroupProject[]>('/industry/projects')
      projects.value = Array.isArray(loaded) ? loaded : []
    } catch {
      projects.value = []
    }
  }

  async function load(): Promise<void> {
    await Promise.all([loadProjects(), opportunities.fetchOpportunities('all', 'week', null)])
  }

  return { suggestions, load }
}
