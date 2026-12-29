<script setup lang="ts">
import { computed, ref, useTemplateRef, watch } from 'vue'
import { useRoute } from 'vue-router'
import { useI18n } from 'vue-i18n'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import ProjectFlowActions from '@/components/group-industry/ProjectFlowActions.vue'
import ProjectFlowCardDetail from '@/components/group-industry/ProjectFlowCardDetail.vue'
import ProjectFlowGrid from '@/components/group-industry/ProjectFlowGrid.vue'
import ProjectFlowPlanning from '@/components/group-industry/ProjectFlowPlanning.vue'
import { buildFlowGrid, cardHasKey, FLOW_COLUMNS } from '@/components/group-industry/projectFlow'
import { lineOfCard } from '@/components/group-industry/projectFlowCardDetail'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'
import type { GroupProject, PlacedAction } from '@/stores/group-industry/types'
import type { BulkMarketChoice } from '@/utils/bulkMarketChoice'
import { actionTargetOf } from '@/utils/todoPlaces'
import { flowStateSummary, readFlowCollapsed, writeFlowCollapsed } from '@/views/GroupIndustry/flowCollapse'
import { DETAIL_TABS, detailTabOfFlowColumn, type ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'

type FlowView = 'flux' | 'planning'
const FLOW_VIEWS: FlowView[] = ['flux', 'planning']
const CARD_QUERY_KEY = 'card'
const SELECTED_CARD_SELECTOR = '[data-selected="true"]'
const CARD_DETAIL_BESIDE_GRID_QUERY = '(min-width: 1280px)'

const props = defineProps<{
  projectId: string
  project: GroupProject
  flowLoaded: boolean
  flowNow: number
  isOwnerOrAdmin: boolean
  isAcceptedMember: boolean
  isCompleted: boolean
  canRecordSales: boolean
  choosingMarkets: boolean
  marketChoiceError: string | null
}>()

const emit = defineEmits<{
  'open-tab': [tab: ProjectDetailTab]
  'choose-market': [choice: BulkMarketChoice]
  switched: []
}>()

const { t } = useI18n()
const route = useRoute()
const projectStore = useGroupProjectStore()
const distributionStore = useGroupDistributionStore()
const placeActionsStore = useGroupPlaceActionsStore()
const stationQuantitiesStore = useGroupStationQuantitiesStore()

const flowView = ref<FlowView>('flux')

const flowGrid = computed(() => buildFlowGrid({
  quantities: stationQuantitiesStore.quantities,
  actions: placeActionsStore.actions,
  sales: distributionStore.sales,
  project: props.project,
  bomItems: projectStore.bomItems,
  now: props.flowNow,
}))

const flowCollapsed = ref(false)
const flowSummary = computed(() => flowStateSummary(flowGrid.value))

watch(() => props.projectId, id => {
  flowCollapsed.value = readFlowCollapsed(localStorage, id)
}, { immediate: true })

function toggleFlow(): void {
  flowCollapsed.value = !flowCollapsed.value
  writeFlowCollapsed(localStorage, props.projectId, flowCollapsed.value)
}

const arrivalCardKey = typeof route.query[CARD_QUERY_KEY] === 'string' && route.query[CARD_QUERY_KEY] !== '' ? route.query[CARD_QUERY_KEY] : null
const selectedCardKey = ref<string | null>(arrivalCardKey)
const flowGridRoot = useTemplateRef<InstanceType<typeof ProjectFlowGrid>>('flowGridRoot')
let arrivalCardPending = arrivalCardKey !== null
const cardDetail = useTemplateRef<InstanceType<typeof ProjectFlowCardDetail>>('cardDetail')

const selectedCard = computed(() => {
  const key = selectedCardKey.value
  if (key === null) return null
  return flowGrid.value.rows
    .flatMap(row => FLOW_COLUMNS.flatMap(column => row.cells[column]))
    .find(card => cardHasKey(card, key)) ?? null
})

watch(selectedCard, (card) => {
  if (card === null) selectedCardKey.value = null
})

function openActionTarget(action: PlacedAction): void {
  const target = actionTargetOf(action)
  if (target.kind === 'card') {
    selectedCardKey.value = target.key
    return
  }
  const tab = DETAIL_TABS.find(candidate => candidate === target.tab)
  if (tab !== undefined) emit('open-tab', tab)
}

watch(selectedCardKey, (key) => {
  if (key === null) return
  if (window.matchMedia?.(CARD_DETAIL_BESIDE_GRID_QUERY).matches === true) return
  const detailElement = cardDetail.value?.$el as HTMLElement | undefined
  detailElement?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
}, { flush: 'post' })

watch([selectedCard, flowGridRoot], ([card, grid]) => {
  if (card === null || grid === null || !arrivalCardPending) return
  arrivalCardPending = false
  grid.$el.querySelector(SELECTED_CARD_SELECTOR)?.scrollIntoView?.({ block: 'center' })
}, { flush: 'post' })

function refreshCardDetail(): Promise<void>[] {
  return cardDetail.value === null ? [] : [cardDetail.value.refresh()]
}

defineExpose({ refreshCardDetail })
</script>

<template>
  <div data-testid="flow-section-header" class="flex flex-wrap items-center gap-x-4 gap-y-1" :class="flowCollapsed ? 'mb-6' : 'mb-3'">
    <button
      type="button"
      data-testid="flow-section-toggle"
      :aria-expanded="!flowCollapsed"
      :title="t(flowCollapsed ? 'groupIndustry.flow.expand' : 'groupIndustry.flow.collapse')"
      class="flex items-center gap-2 font-display text-sm font-semibold uppercase tracking-widest text-slate-300 hover:text-cyan-300"
      @click="toggleFlow"
    >
      <svg class="h-3 w-3 flex-none text-slate-500 transition-transform" :class="flowCollapsed ? '' : 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
      </svg>
      {{ t('groupIndustry.flow.sectionTitle') }}
    </button>
    <ul v-if="flowCollapsed && flowSummary.length > 0" :aria-label="t('groupIndustry.flow.summaryLabel')" class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-400">
      <li
        v-for="entry in flowSummary"
        :key="entry.state"
        data-testid="flow-summary-state"
        :data-state="entry.state"
        :data-count="entry.count"
      >
        <span class="font-mono text-slate-200">{{ entry.count }}</span> {{ t(`groupIndustry.flow.states.${entry.state}`) }}
      </li>
    </ul>
  </div>

  <div v-if="!flowCollapsed" class="mb-6 grid gap-4 xl:grid-cols-[1fr_320px]">
    <div class="min-w-0">
      <p v-if="stationQuantitiesStore.error !== null" data-testid="flow-quantities-error" role="alert" class="mb-3 border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-300">
        {{ t('groupIndustry.flow.quantitiesError') }} {{ stationQuantitiesStore.error }}
      </p>
      <div v-if="!flowLoaded" data-testid="flow-loading" class="flex items-center gap-3 text-sm text-slate-400">
        <LoadingSpinner size="sm" />
        <span>{{ t('common.status.loading') }}</span>
      </div>
      <template v-else>
        <div class="mb-2 flex justify-end">
          <div class="inline-flex border border-slate-700" role="group">
            <button
              v-for="view in FLOW_VIEWS"
              :key="view"
              type="button"
              :data-testid="`flow-view-${view}`"
              :aria-pressed="flowView === view"
              class="px-3 py-1 font-display text-[11.5px] font-bold uppercase tracking-[0.1em] transition-colors"
              :class="flowView === view ? 'bg-cyan-400/15 text-cyan-300' : 'text-slate-500 hover:text-slate-300'"
              @click="flowView = view"
            >{{ t(`groupIndustry.flowPlanning.views.${view}`) }}</button>
          </div>
        </div>
        <ProjectFlowGrid
          v-if="flowView === 'flux'"
          ref="flowGridRoot"
          :grid="flowGrid"
          :personal-use="project.personalUse === true"
          :selected-key="selectedCardKey"
          @select="selectedCardKey = $event"
          @open-column="emit('open-tab', detailTabOfFlowColumn($event))"
        />
        <ProjectFlowPlanning v-else :project-id="projectId" :grid="flowGrid" :bom-items="projectStore.bomItems" />
      </template>
    </div>
    <div class="min-w-0 space-y-4">
      <ProjectFlowActions
        :actions="placeActionsStore.actions"
        :loading="placeActionsStore.loading"
        :error="placeActionsStore.error"
        :can-choose-markets="isOwnerOrAdmin && !isCompleted"
        :choosing-markets="choosingMarkets"
        :market-choice-error="marketChoiceError"
        @select-action="openActionTarget"
        @choose-market="emit('choose-market', $event)"
        :can-check-access="isOwnerOrAdmin"
        :access-check="placeActionsStore.accessCheck"
        :access-check-failure="placeActionsStore.accessCheckFailure"
        @check-access="placeActionsStore.requestAccessCheck(projectId)"
      />
      <ProjectFlowCardDetail
        v-if="selectedCard !== null"
        :key="selectedCard.key"
        ref="cardDetail"
        :project-id="projectId"
        :card="selectedCard"
        :line="lineOfCard(selectedCard, projectStore.bomItems)"
        :project="project"
        :can-link-jobs="isAcceptedMember"
        :can-record-sales="canRecordSales"
        :can-switch-sourcing="isOwnerOrAdmin && !isCompleted"
        @close="selectedCardKey = null"
        @switched="emit('switched')"
      />
    </div>
  </div>
</template>
