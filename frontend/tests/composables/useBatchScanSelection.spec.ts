import { computed } from 'vue'
import { useBatchScanSelection } from '@/composables/useBatchScanSelection'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { useIndustryStore } from '@/stores/industry'
import { useScannerStore } from '@/stores/industry/scanner'
import { batchScanItem } from './batchScanFixtures'
import { mountComposable } from './mountComposable'

const ITEMS = [batchScanItem({ typeId: 1, typeName: 'Rifter' }), batchScanItem({ typeId: 2, typeName: 'Slasher' })]

function mountSelection() {
  return mountComposable(() => useBatchScanSelection(computed(() => ITEMS))).result
}

describe('useBatchScanSelection', () => {
  it('toggles a row and selects then clears every visible row with the select-all toggle', () => {
    const selection = mountSelection()

    selection.toggleRowSelection(1)
    const afterRow = selection.selectedProducts.value.map(item => item.typeId)
    selection.toggleAllVisibleSelection()
    const afterSelectAll = selection.allVisibleSelected.value
    selection.toggleAllVisibleSelection()

    expect({ afterRow, afterSelectAll, afterClear: selection.selectedProducts.value }).toEqual({ afterRow: [1], afterSelectAll: true, afterClear: [] })
  })

  it('clears the selection and the start error when a new scan replaces the results', async () => {
    const selection = mountSelection()
    selection.toggleRowSelection(1)
    selection.startProjectError.value = 'broken'

    useScannerStore().scanResults = []
    await Promise.resolve()

    expect({ selected: selection.selectedTypeIds.value.size, error: selection.startProjectError.value }).toEqual({ selected: 0, error: null })
  })

  it('reports an explicit error when the blueprint library cannot be loaded', async () => {
    const selection = mountSelection()
    const blueprintsStore = useBlueprintsStore()
    blueprintsStore.library = null
    blueprintsStore.fetchLibrary = vi.fn(async () => { blueprintsStore.error = 'ESI down' })

    await selection.startProjectFromSelection()

    expect({ error: selection.startProjectError.value, intent: useIndustryStore().navigationIntent }).toEqual({
      error: 'Blueprint library unavailable, no project started: ESI down',
      intent: null,
    })
  })
})
