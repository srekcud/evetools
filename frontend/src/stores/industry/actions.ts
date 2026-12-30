import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_ACTIONS_ENDPOINT } from '@/services/keptEndpoints'
import { useCoalescedGroupProjectEvents } from '@/composables/useCoalescedGroupProjectEvents'
import { PROJECT_SYNCHRONISED_ACTION } from '@/composables/useProjectPanelReload'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useSyncStore } from '@/stores/sync'
import type { components } from '@/types/api.generated'

export type IndustryAction = components['schemas']['IndustryAction']

export type IndustryActionSeverity = IndustryAction['severity']

export const PRICE_ALERT_ACTION_CODE = 'price_below_break_even'

export const UNDERCUT_ORDER_ACTION_CODE = 'undercut_sell_order'

export type IndustryActionCode = IndustryAction['code']

export const useIndustryActionsStore = defineStore('industry-actions', () => {
  const syncStore = useSyncStore()
  const actions = ref<IndustryAction[]>([])
  const isLoaded = ref(false)
  const error = ref<string | null>(null)
  const count = computed<number | null>(() => (isLoaded.value && error.value === null ? actions.value.length : null))

  const kept = useKeptAnswer<IndustryAction[]>(
    answer => {
      actions.value = answer
      isLoaded.value = true
    },
    () => {
      actions.value = []
      isLoaded.value = false
    },
  )

  function showKeptAnswer(): void {
    if (!isLoaded.value) kept.showKept(INDUSTRY_ACTIONS_ENDPOINT)
  }

  let pendingRead: Promise<void> | null = null

  async function readActions(): Promise<void> {
    try {
      await kept.reread(INDUSTRY_ACTIONS_ENDPOINT)
      error.value = null
    } catch (e) {
      actions.value = []
      isLoaded.value = false
      error.value = e instanceof Error ? e.message : 'Failed to fetch the action queue'
    }
  }

  function fetchActions(): Promise<void> {
    pendingRead ??= readActions().finally(() => {
      pendingRead = null
    })
    return pendingRead
  }

  const { enqueue: enqueueProjectSynchronisation } = useCoalescedGroupProjectEvents(() => null, () => fetchActions())

  watch(() => syncStore.getSyncProgress('industry-project'), () => {
    enqueueProjectSynchronisation(PROJECT_SYNCHRONISED_ACTION)
  })

  useRefetchOnReconnect(fetchActions)

  return { actions, isLoaded, isShowingKept: kept.isShowingKept, error, count, showKeptAnswer, fetchActions }
})
