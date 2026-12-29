import { computed, ref } from 'vue'
import { apiFailureMessage, apiRequest } from '@/services/api'
import type CorpVisibilityPanel from '@/components/assets/CorpVisibilityPanel.vue'
import type { CorpAssetVisibility } from '@/types'

const VISIBILITY_ENDPOINT = '/me/corporation/assets/visibility'

export interface CorporationVisibilityPayload {
  visibleDivisions: number[]
  restrictedDivisions: Record<number, string[]>
  shareBlueprintsOfHiddenDivisions: boolean
}

export function useCorporationAssetVisibility() {
  const visibility = ref<CorpAssetVisibility | null>(null)
  const loadFailed = ref(false)
  const isLoading = ref(false)
  const saveError = ref('')
  const visibilityPanel = ref<InstanceType<typeof CorpVisibilityPanel> | null>(null)

  const isDirector = computed(() => visibility.value?.isDirector === true)

  async function fetchVisibility(): Promise<void> {
    isLoading.value = true
    try {
      visibility.value = await apiRequest<CorpAssetVisibility>(VISIBILITY_ENDPOINT)
      loadFailed.value = false
    } catch (e) {
      console.error('Failed to load corp visibility:', e)
      visibility.value = null
      loadFailed.value = true
    } finally {
      isLoading.value = false
    }
  }

  async function saveVisibility(payload: CorporationVisibilityPayload): Promise<boolean> {
    try {
      await apiRequest(VISIBILITY_ENDPOINT, {
        method: 'PUT',
        headers: { 'Content-Type': 'application/ld+json' },
        body: JSON.stringify(payload),
      })
      saveError.value = ''
      visibilityPanel.value?.onSaveComplete()
      await fetchVisibility()
      return true
    } catch (e) {
      visibilityPanel.value?.onSaveError()
      saveError.value = apiFailureMessage(e, 'Failed to save visibility')
      return false
    }
  }

  function clearVisibility(): void {
    visibility.value = null
    loadFailed.value = false
  }

  return { visibility, visibilityPanel, isDirector, loadFailed, isLoading, saveError, fetchVisibility, saveVisibility, clearVisibility }
}
