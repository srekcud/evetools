import { computed, ref, watch, type ComputedRef } from 'vue'
import { useI18n } from 'vue-i18n'
import { useScannerStore } from '@/stores/industry/scanner'
import { useIndustryStore } from '@/stores/industry'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { useTypeNames } from '@/composables/useTypeNames'
import { buildScanPrefillItems } from '@/utils/scanProjectPrefill'
import type { BatchScanItem, BlueprintLibraryEntry } from '@/stores/industry/types'

export function useBatchScanSelection(results: ComputedRef<BatchScanItem[]>) {
  const { t } = useI18n()
  const scannerStore = useScannerStore()
  const industryStore = useIndustryStore()
  const blueprintsStore = useBlueprintsStore()
  const { typeNameLabel } = useTypeNames()

  const selectedTypeIds = ref<Set<number>>(new Set())
  const startProjectError = ref<string | null>(null)

  const selectedProducts = computed((): BatchScanItem[] =>
    results.value.filter(item => selectedTypeIds.value.has(item.typeId)),
  )
  const allVisibleSelected = computed((): boolean =>
    results.value.length > 0 && selectedProducts.value.length === results.value.length,
  )

  watch(() => scannerStore.scanResults, () => {
    selectedTypeIds.value = new Set()
    startProjectError.value = null
  })

  function toggleRowSelection(typeId: number): void {
    const next = new Set(selectedTypeIds.value)
    if (next.has(typeId)) next.delete(typeId)
    else next.add(typeId)
    selectedTypeIds.value = next
  }

  function toggleAllVisibleSelection(): void {
    const next = new Set(selectedTypeIds.value)
    for (const item of results.value) {
      if (allVisibleSelected.value) next.delete(item.typeId)
      else next.add(item.typeId)
    }
    selectedTypeIds.value = next
  }

  async function startProjectFromSelection(): Promise<void> {
    startProjectError.value = null
    let ownedBlueprints: BlueprintLibraryEntry[]
    try {
      ownedBlueprints = await blueprintsStore.fetchOwnedFor(selectedProducts.value.map(product => product.typeId))
    } catch (e) {
      startProjectError.value = t('industry.scanner.batch.startProjectError', { error: e instanceof Error ? e.message : String(e) })
      return
    }
    industryStore.navigationIntent = {
      target: 'projects',
      prefillItems: buildScanPrefillItems(selectedProducts.value, ownedBlueprints, product => typeNameLabel(product.typeName, product.typeId)),
    }
  }

  return { selectedTypeIds, startProjectError, selectedProducts, allVisibleSelected, toggleRowSelection, toggleAllVisibleSelection, startProjectFromSelection }
}
