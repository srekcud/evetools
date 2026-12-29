import { ref, watch, type Ref } from 'vue'
import { useIndustryStore } from '@/stores/industry'
import type { StructureBonusPreview } from '@/stores/industry'

const PREVIEW_DEBOUNCE_MS = 300

export function useStructureBonusPreview(
  isFormOpen: Ref<boolean>,
  structureType: Ref<string>,
  securityType: Ref<'highsec' | 'lowsec' | 'nullsec'>,
  rigs: Ref<string[]>,
) {
  const store = useIndustryStore()

  const bonusPreview = ref<StructureBonusPreview | null>(null)
  const bonusPreviewFailed = ref(false)
  let previewTimeout: number | undefined
  let previewRequestId = 0

  async function refreshBonusPreview() {
    const requestId = ++previewRequestId
    try {
      const preview = await store.previewStructureBonuses({
        securityType: securityType.value,
        structureType: structureType.value,
        rigs: [...rigs.value],
      })
      if (requestId !== previewRequestId) return
      bonusPreview.value = preview
      bonusPreviewFailed.value = false
    } catch (e) {
      if (requestId !== previewRequestId) return
      console.error('Failed to preview structure bonuses:', e)
      bonusPreview.value = null
      bonusPreviewFailed.value = true
    }
  }

  watch(
    [isFormOpen, structureType, securityType, rigs],
    () => {
      clearTimeout(previewTimeout)
      // A response to an earlier configuration must not be shown for this one
      previewRequestId++
      bonusPreview.value = null
      bonusPreviewFailed.value = false
      if (!isFormOpen.value) return
      previewTimeout = window.setTimeout(refreshBonusPreview, PREVIEW_DEBOUNCE_MS)
    },
    { deep: true },
  )

  return { bonusPreview, bonusPreviewFailed }
}
