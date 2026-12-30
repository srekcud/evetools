import { watch } from 'vue'
import { useSyncStore } from '@/stores/sync'
import { useCoalescedGroupProjectEvents } from '@/composables/useCoalescedGroupProjectEvents'
import { panelsToReloadOn, type ProjectPanel } from '@/views/GroupIndustry/groupProjectRefreshes'

export const PROJECT_SYNCHRONISED_ACTION = 'industry_project_synced'

export function useProjectPanelReload(projectId: () => string, panel: ProjectPanel, reload: () => unknown): void {
  const syncStore = useSyncStore()

  const { enqueue } = useCoalescedGroupProjectEvents(() => null, () => reload())

  watch(
    () => syncStore.getGroupProjectEvent(projectId()),
    (event) => {
      if (event === null) return
      if (panelsToReloadOn([event.action]).includes(panel)) enqueue(event.action)
    },
    { flush: 'sync' },
  )

  watch(
    () => syncStore.getSyncProgress('industry-project'),
    (progress) => {
      if (progress?.data?.projectId !== projectId()) return
      enqueue(PROJECT_SYNCHRONISED_ACTION)
    },
  )
}
