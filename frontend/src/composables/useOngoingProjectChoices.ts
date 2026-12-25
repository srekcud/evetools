import { computed, ref } from 'vue'
import { apiRequest } from '@/services/api'
import { ongoingProjectChoices } from '@/components/group-industry/projectChoices'
import type { GroupProject } from '@/stores/group-industry/types'

export function useOngoingProjectChoices() {
  const projects = ref<GroupProject[]>([])
  const error = ref<string | null>(null)
  const choices = computed(() => ongoingProjectChoices(projects.value))

  async function load(): Promise<void> {
    try {
      const loaded = await apiRequest<GroupProject[]>('/industry/projects')
      if (!Array.isArray(loaded)) throw new Error('Unexpected projects response')
      projects.value = loaded
      error.value = null
    } catch (failure) {
      projects.value = []
      error.value = failure instanceof Error ? failure.message : 'Failed to fetch projects'
    }
  }

  return { choices, error, load }
}
