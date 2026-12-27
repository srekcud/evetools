<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import type { AccessCheckFailure, AccessCheckState } from '@/stores/group-industry/placeActions'
import type { PlacedAction } from '@/stores/group-industry/types'
import type { BulkMarketChoice } from '@/utils/bulkMarketChoice'
import { groupActionsByPlace } from '@/utils/todoPlaces'

const props = defineProps<{
  actions: PlacedAction[]
  loading: boolean
  error: string | null
  canChooseMarkets?: boolean
  choosingMarkets?: boolean
  marketChoiceError?: string | null
  canCheckAccess?: boolean
  accessCheck?: AccessCheckState
  accessCheckFailure?: AccessCheckFailure | null
}>()

const emit = defineEmits<{
  'select-action': [action: PlacedAction]
  'choose-market': [choice: BulkMarketChoice]
  'check-access': []
}>()

const { t } = useI18n()

const groups = computed(() => groupActionsByPlace(props.actions))
const isLoadingFirstRead = computed(() => props.loading && props.error === null && props.actions.length === 0)
const isEmpty = computed(() => !props.loading && props.error === null && props.actions.length === 0)
</script>

<template>
  <aside data-testid="project-flow-actions" class="border border-slate-800 bg-slate-950">
    <h2 class="border-b border-slate-800 px-3 py-2.5 font-display text-base font-semibold tracking-wide text-slate-100">{{ t('groupIndustry.flow.actions.title') }}</h2>
    <p v-if="error !== null" data-testid="flow-actions-error" role="alert" class="px-3 py-4 text-sm text-red-300">
      {{ t('groupIndustry.flow.actions.error') }} {{ error }}
    </p>
    <p v-else-if="isLoadingFirstRead" data-testid="flow-actions-loading" class="px-3 py-4 text-sm text-slate-400">{{ t('groupIndustry.flow.actions.loading') }}</p>
    <p v-else-if="isEmpty" data-testid="flow-actions-empty" class="px-3 py-4 text-sm text-slate-400">{{ t('groupIndustry.flow.actions.empty') }}</p>
    <TodoPlaceGroup
      v-for="group in groups"
      :key="group.key"
      :group="group"
      project-scoped
      :can-choose-market="canChooseMarkets"
      :market-choice-saving="choosingMarkets"
      :market-choice-error="marketChoiceError"
      @select-action="emit('select-action', $event)"
      @choose-market="emit('choose-market', $event)"
      :can-check-access="canCheckAccess"
      :access-check="accessCheck"
      :access-check-failure="accessCheckFailure"
      @check-access="emit('check-access')"
    />
  </aside>
</template>
