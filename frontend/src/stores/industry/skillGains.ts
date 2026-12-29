import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { skillGainsEndpoint } from '@/services/keptEndpoints'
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

  const kept = useKeptAnswer<SkillGains>(
    answer => {
      skillGains.value = answer
    },
    () => {
      skillGains.value = null
    },
  )

  function dropKeptSkillGains(): void {
    if (kept.isShowingKept.value) {
      skillGains.value = null
      kept.dismiss()
    }
  }

  function showKeptSkillGains(characterId: string): void {
    const displayed = skillGains.value
    if (displayed !== null && displayed.characterId === characterId) return
    const isShown = kept.showKept(skillGainsEndpoint(characterId), answer => answer.lines.length > 0)
    if (!isShown) dropKeptSkillGains()
  }

  async function fetchSkillGains(characterId: string): Promise<void> {
    const request = ++latestRequest
    isLoading.value = true
    error.value = null
    const endpoint = skillGainsEndpoint(characterId)

    try {
      const gains = await apiRequest<SkillGains>(endpoint)
      if (request === latestRequest) {
        kept.showFresh(endpoint, gains)
      }
    } catch (e) {
      if (request === latestRequest) {
        kept.discard(endpoint)
        error.value = e instanceof Error ? e.message : 'Failed to fetch skill gains'
      }
    } finally {
      if (request === latestRequest) {
        isLoading.value = false
      }
    }
  }

  return {
    skillGains, isShowingKept: kept.isShowingKept, isLoading, error,
    showKeptSkillGains, dropKeptSkillGains, fetchSkillGains,
  }
})
