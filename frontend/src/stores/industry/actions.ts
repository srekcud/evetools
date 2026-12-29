import { defineStore } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import { INDUSTRY_ACTIONS_ENDPOINT } from '@/services/keptEndpoints'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useSyncStore } from '@/stores/sync'
import type { GroupProjectStatus, ProjectNextActionCode, ProjectNextActionTab, ProjectSellOrder } from '@/stores/group-industry/types'

export type IndustryActionSeverity = 'warning' | 'info' | 'unknown'

export const PRICE_ALERT_ACTION_CODE = 'price_below_break_even'

export const UNDERCUT_ORDER_ACTION_CODE = 'undercut_sell_order'

export type IndustryActionCode = ProjectNextActionCode | typeof PRICE_ALERT_ACTION_CODE | typeof UNDERCUT_ORDER_ACTION_CODE

export type IndustryAction = {
  projectId: string
  projectName: string | null
  code: IndustryActionCode
  blocked: boolean
  tab: ProjectNextActionTab | null
  targetStatus: GroupProjectStatus | null
  bomLineId: string | null
  typeId: number | null
  typeName: string | null
  quantity: number | null
  endsAt: string | null
  severity: IndustryActionSeverity
  impactIsk: number | null
  jitaUnitPrice: number | null
  breakEvenPerUnit: number | null
  undercutOrder: ProjectSellOrder | null
}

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

  watch(() => syncStore.getSyncProgress('industry-project'), () => {
    void fetchActions()
  })

  useRefetchOnReconnect(fetchActions)

  return { actions, isLoaded, isShowingKept: kept.isShowingKept, error, count, showKeptAnswer, fetchActions }
})
