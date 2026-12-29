import { computed, ref } from 'vue'
import { apiFailureMessage, apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_CORPORATION_ASSET_VISIBILITY_ENDPOINT } from '@/services/keptEndpoints'
import type CorpVisibilityPanel from '@/components/assets/CorpVisibilityPanel.vue'
import type { CorpAssetVisibility } from '@/types'

const VISIBILITY_ENDPOINT = INDUSTRY_CORPORATION_ASSET_VISIBILITY_ENDPOINT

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

  const kept = useKeptAnswer<CorpAssetVisibility>(
    answer => {
      visibility.value = answer
    },
    () => {
      visibility.value = null
    },
  )

  const isDirector = computed(() => visibility.value?.isDirector === true)

  function showKeptVisibility(): void {
    if (visibility.value === null) kept.showKept(VISIBILITY_ENDPOINT, answer => Object.keys(answer.allDivisions).length > 0)
  }

  function dropKeptVisibility(): void {
    if (kept.isShowingKept.value) {
      visibility.value = null
      kept.dismiss()
    }
  }

  async function fetchVisibility(): Promise<void> {
    isLoading.value = true
    try {
      await kept.reread(VISIBILITY_ENDPOINT)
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
    kept.dismiss()
    loadFailed.value = false
  }

  return {
    visibility, visibilityPanel, isDirector, isShowingKept: kept.isShowingKept, loadFailed, isLoading, saveError,
    showKeptVisibility, dropKeptVisibility, fetchVisibility, saveVisibility, clearVisibility,
  }
}
