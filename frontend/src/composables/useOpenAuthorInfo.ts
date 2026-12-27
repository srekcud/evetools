import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useOpenWindow } from '@/composables/useOpenWindow'
import { SUPPORT_CHARACTER_NAME } from '@/constants/projectLinks'

export type OpenInfoOutcome = 'idle' | 'success' | 'error'

export function useOpenAuthorInfo() {
  const { openInfo } = useOpenWindow()
  const outcome = ref<OpenInfoOutcome>('idle')
  const isOpening = ref(false)

  async function resolveAuthorId(): Promise<number | null> {
    const answer = await apiRequest<{ pilots: { characterId: number }[] }>('/intel/pilots/resolve', {
      method: 'POST',
      body: JSON.stringify({ names: [SUPPORT_CHARACTER_NAME] }),
    })
    return answer.pilots[0]?.characterId ?? null
  }

  async function openAuthorInfo(): Promise<void> {
    outcome.value = 'idle'
    isOpening.value = true
    try {
      const characterId = await resolveAuthorId()
      outcome.value = characterId !== null && await openInfo(characterId) ? 'success' : 'error'
    } catch {
      outcome.value = 'error'
    } finally {
      isOpening.value = false
    }
  }

  return { outcome, isOpening, openAuthorInfo }
}
