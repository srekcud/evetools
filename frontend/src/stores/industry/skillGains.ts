import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { components } from '@/types/api.generated'

export type SkillGains = components['schemas']['SkillGains']
export type SkillGainLine = SkillGains['lines'][number]
export type SkillEffect = SkillGainLine['effect']
export type SkillGainUnknownReason = NonNullable<SkillGainLine['gainUnknownReason']>
export type SkillTrainingUnknownReason = NonNullable<SkillGainLine['trainingUnknownReason']>

export const useSkillGainsStore = defineStore('industry-skill-gains', () => {
  const skillGains = ref<SkillGains | null>(null)
  const isLoading = ref(false)
  const error = ref<string | null>(null)

  let latestRequest = 0

  async function fetchSkillGains(characterId: string): Promise<void> {
    const request = ++latestRequest
    isLoading.value = true
    error.value = null

    try {
      const gains = await apiRequest<SkillGains>(`/me/characters/${characterId}/skill-gains`)
      if (request === latestRequest) {
        skillGains.value = gains
      }
    } catch (e) {
      if (request === latestRequest) {
        error.value = e instanceof Error ? e.message : 'Failed to fetch skill gains'
      }
    } finally {
      if (request === latestRequest) {
        isLoading.value = false
      }
    }
  }

  return { skillGains, isLoading, error, fetchSkillGains }
})
