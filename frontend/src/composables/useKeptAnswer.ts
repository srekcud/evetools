import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { forgetAnswer, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { hasFreshKeptAnswer } from '@/services/keptFreshness'

export function useKeptAnswer<T>(show: (answer: T) => void, erase: () => void) {
  const isShowingKept = ref(false)

  function showKept(endpoint: string, hasContent: (answer: T) => boolean = () => true): boolean {
    const kept = recallAnswer<T>(endpoint)
    if (kept === undefined || !hasContent(kept)) return false
    show(kept)
    isShowingKept.value = true
    return true
  }

  function showIfFresh(endpoint: string): boolean {
    if (!hasFreshKeptAnswer(endpoint)) return false
    const kept = recallAnswer<T>(endpoint)
    if (kept === undefined) return false
    show(kept)
    isShowingKept.value = false
    return true
  }

  function showFresh(endpoint: string, answer: T): void {
    rememberAnswer(endpoint, answer)
    show(answer)
    isShowingKept.value = false
  }

  function discard(endpoint: string): void {
    forgetAnswer(endpoint)
    if (isShowingKept.value) {
      erase()
      isShowingKept.value = false
    }
  }

  function dismiss(): void {
    isShowingKept.value = false
  }

  async function reread(endpoint: string): Promise<void> {
    try {
      showFresh(endpoint, await apiRequest<T>(endpoint))
    } catch (error) {
      discard(endpoint)
      throw error
    }
  }

  return { isShowingKept, showKept, showIfFresh, showFresh, discard, dismiss, reread }
}
