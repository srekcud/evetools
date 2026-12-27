import { computed } from 'vue'
import { useProjectSetupStore } from '@/stores/group-industry/projectSetup'
import type { BulkMarketChoice } from '@/utils/bulkMarketChoice'

export function useBulkMarketChoice(projectId: () => string, refresh: (projectId: string) => Promise<unknown>) {
  const setupStore = useProjectSetupStore()
  const saving = computed(() => setupStore.saving)
  const error = computed(() => setupStore.saveError)

  async function choose(choice: BulkMarketChoice): Promise<void> {
    if (choice.typeIds.length === 0) {
      return
    }
    const id = projectId()
    const saved = await setupStore.saveSetup(id, {
      workStations: {},
      blacklistTypeIds: null,
      markets: choice.typeIds.map(typeId => ({ typeId, market: choice.market })),
    })
    if (saved) {
      await refresh(id)
    }
  }

  return { saving, error, choose }
}
