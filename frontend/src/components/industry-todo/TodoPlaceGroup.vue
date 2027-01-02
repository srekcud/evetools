<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import type { AccessCheckFailure, AccessCheckState } from '@/stores/group-industry/placeActions'
import type { PlacedAction, PlacedActionCode } from '@/stores/group-industry/types'
import { launchJobSplitOf, type LaunchJobSplitRow } from '@/utils/launchJobSplit'
import { identicalActionRows, type ActionRow } from '@/utils/identicalActions'
import { marketChoiceTypeIdsOf, type BulkMarketChoice } from '@/utils/bulkMarketChoice'
import { multibuyText } from '@/utils/multibuy'
import { actionRouteOf, placeMultibuy, projectMultibuys, reservedHoldersText, type MultibuyLine, type PlaceGroup, type ProjectMultibuy } from '@/utils/todoPlaces'

const COPIED_FEEDBACK_MS = 2000
const KNOWN_UNKNOWN_REASONS = ['market_not_chosen', 'market_structure_unset', 'station_unresolved']
const INVENTION_ACTIVITY = 'invention'
const PLURAL_DETAIL_CODES: PlacedActionCode[] = ['launch_job', 'review_contributions', 'review_join_requests']

const TYPED_ACTION_CODES: PlacedActionCode[] = ['launch_job', 'source_material']

const PERCENT = 100
const SMALLEST_SHOWN_PERCENT = 1

type SplitOverheadMaterial = NonNullable<PlacedAction['splitOverhead']>['materials'][number]

const props = defineProps<{
  group: PlaceGroup
  projectScoped?: boolean
  canChooseMarket?: boolean
  marketChoiceSaving?: boolean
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

const { t, n } = useI18n()
const { getTypeIconUrl, onImageError } = useEveImages()

const MULTIBUY_COPY_KEY = 'multibuy'

const copiedKey = ref<string | null>(null)
const failedKey = ref<string | null>(null)
const copied = computed(() => copiedKey.value === MULTIBUY_COPY_KEY)
const copyFailed = computed(() => failedKey.value === MULTIBUY_COPY_KEY)
let copiedTimer: ReturnType<typeof setTimeout> | null = null

function isKnownReason(reason: string | null): reason is string {
  return reason !== null && KNOWN_UNKNOWN_REASONS.includes(reason)
}

const multibuy = computed(() => placeMultibuy(props.group))
const splitCellPadding = computed(() => (props.projectScoped === true ? 'pr-2.5' : 'pr-4'))
const splitHeaderClass = computed(() => [splitCellPadding.value, { 'whitespace-nowrap': props.projectScoped === true }])
const showAccessCheck = computed(() => props.projectScoped === true
  && props.canCheckAccess === true
  && props.group.place.kind === 'station'
  && props.group.actions.some(action => action.access === 'unknown'))
const accessCheckState = computed(() => props.accessCheck ?? 'idle')
const accessCheckBusy = computed(() => accessCheckState.value === 'sending' || accessCheckState.value === 'queued')
const accessCheckLabel = computed(() => t(`industryTodo.accessCheck.${accessCheckBusy.value ? accessCheckState.value : 'button'}`))
const actionRows = computed(() => identicalActionRows(props.group.actions))
const unfoldedRowKeys = ref<ReadonlySet<string>>(new Set())
const unfoldedSplitKeys = ref<ReadonlySet<string>>(new Set())

interface DisplayedAction {
  key: string
  action: PlacedAction
  count: number
  row: ActionRow
  member: boolean
  splitRows: LaunchJobSplitRow[]
}

function displayedActionOf(key: string, action: PlacedAction, count: number, row: ActionRow, member: boolean): DisplayedAction {
  return { key, action, count, row, member, splitRows: jobSplitRowsOf(action) }
}

const displayedActions = computed((): DisplayedAction[] => actionRows.value.flatMap((row) => {
  const lead = displayedActionOf(row.key, row.action, row.count, row, false)
  if (row.count === 1 || !unfoldedRowKeys.value.has(row.key)) return [lead]
  return [lead, ...row.members.map(member => displayedActionOf(`${row.key}:${member.id}`, member, 1, row, true))]
}))

function toggledKeys(keys: ReadonlySet<string>, key: string): ReadonlySet<string> {
  const next = new Set(keys)
  if (!next.delete(key)) next.add(key)
  return next
}

function toggleRow(row: ActionRow): void {
  unfoldedRowKeys.value = toggledKeys(unfoldedRowKeys.value, row.key)
}

function toggleSplit(key: string): void {
  unfoldedSplitKeys.value = toggledKeys(unfoldedSplitKeys.value, key)
}

function isSplitShown(displayed: DisplayedAction): boolean {
  return displayed.splitRows.length > 0 && (props.projectScoped !== true || unfoldedSplitKeys.value.has(displayed.key))
}
const marketChoiceTypeIds = computed(() => (props.projectScoped === true && props.canChooseMarket === true ? marketChoiceTypeIdsOf(props.group) : []))
const projectBuys = computed(() => projectMultibuys(props.group))

const placeTitle = computed(() => {
  const { place } = props.group
  if (place.kind === 'station') {
    return place.name === null ? t('industryTodo.unnamedStation') : place.name
  }
  if (place.kind === 'anywhere') {
    return t('industryTodo.anywhere')
  }
  return isKnownReason(place.unknownReason) ? t(`industryTodo.unknownReasons.${place.unknownReason}`) : t('industryTodo.unknownPlace')
})

const placeSubtitle = computed(() => {
  const { place } = props.group
  if (place.kind === 'station') {
    return place.solarSystemName
  }
  if (place.kind === 'unknown' && !isKnownReason(place.unknownReason)) {
    return place.unknownReason
  }
  return null
})

const multibuyLabel = computed(() => {
  const read = multibuy.value
  if (read === null) {
    return ''
  }
  if (props.projectScoped === true) {
    return t('industryTodo.multibuy.projectScopedButton', { lines: t('industryTodo.multibuy.lines', { n: n(read.lineCount) }, read.lineCount) })
  }
  return t('industryTodo.multibuy.button', {
    lines: n(read.lineCount),
    projects: t('industryTodo.multibuy.projects', read.projectCount),
  })
})

function projectBuyLabel(projectBuy: ProjectMultibuy): string {
  return t('industryTodo.multibuy.projectButton', {
    project: projectBuy.projectName === null || projectBuy.projectName === '' ? t('industryTodo.unnamedProject') : projectBuy.projectName,
    lines: t('industryTodo.multibuy.lines', { n: n(projectBuy.lineCount) }, projectBuy.lineCount),
  })
}

function detailOf(action: PlacedAction, count = 1): string {
  const isInvention = action.code === 'launch_job' && action.activityType === INVENTION_ACTIVITY
  if (action.quantity === null) {
    if (action.code !== 'launch_job') {
      return ''
    }
    const unknownText = t(isInvention ? 'industryTodo.details.launchJobInventionUnknownAttempts' : 'industryTodo.details.launchJobUnknownRuns')
    return count > 1 ? `${n(count)} × ${unknownText}` : unknownText
  }
  const key = isInvention ? 'industryTodo.details.launch_job_invention' : `industryTodo.details.${action.code}`
  const singleText = PLURAL_DETAIL_CODES.includes(action.code) ? t(key, { n: n(action.quantity) }, action.quantity) : t(key, { n: n(action.quantity) })
  return count > 1 ? `${n(count)} × ${singleText}` : singleText
}

function jobSplitRowsOf(action: PlacedAction): LaunchJobSplitRow[] {
  if (action.code !== 'launch_job' || action.jobs.reduce((total, job) => total + job.count, 0) <= 1) {
    return []
  }
  return launchJobSplitOf(action.jobs)
}

function allCoveredBySafetyMargin(materials: SplitOverheadMaterial[]): boolean {
  return materials.every(material => material.coveredBySafetyMargin)
}

function overheadPercentOf(material: SplitOverheadMaterial): number {
  return Math.max(SMALLEST_SHOWN_PERCENT, Math.round(material.extraQuantity / material.bomQuantity * PERCENT))
}

function jobSplitText(row: LaunchJobSplitRow): string {
  return row.groups.map(group => `${n(group.count)} × ${n(group.runs)}`).join(' + ')
}

function jobSplitCopyKey(action: PlacedAction, row: LaunchJobSplitRow): string {
  return `${action.id}:${row.characterName ?? ''}`
}

function reservedByOthersText(action: PlacedAction): string {
  return t('industryTodo.reservedByOthers', { holders: reservedHoldersText(action.reservedByOthers, t('industryTodo.unknownMember'), n) })
}

function typeNameOf(action: PlacedAction): string | null {
  if (action.typeName !== null && action.typeName !== '') {
    return action.typeName
  }
  return props.projectScoped === true && TYPED_ACTION_CODES.includes(action.code) ? t('industryTodo.unnamedType') : null
}

function rowBinding(action: PlacedAction): Record<string, unknown> {
  return props.projectScoped === true ? { type: 'button', onClick: () => emit('select-action', action) } : { to: actionRouteOf(action) }
}

function projectLabel(action: PlacedAction): string {
  return action.projectName === null || action.projectName === '' ? t('industryTodo.unnamedProject') : action.projectName
}

async function copyText(text: string, key: string): Promise<void> {
  if (copiedTimer !== null) {
    clearTimeout(copiedTimer)
    copiedTimer = null
  }
  failedKey.value = null
  try {
    await navigator.clipboard.writeText(text)
  } catch {
    copiedKey.value = null
    failedKey.value = key
    return
  }
  copiedKey.value = key
  copiedTimer = setTimeout(() => { copiedKey.value = null }, COPIED_FEEDBACK_MS)
}

function copyLines(lines: readonly MultibuyLine[]): Promise<void> {
  return copyText(multibuyText(lines), MULTIBUY_COPY_KEY)
}

async function copyMultibuy(): Promise<void> {
  if (multibuy.value !== null) {
    await copyLines(multibuy.value.lines)
  }
}

onBeforeUnmount(() => {
  if (copiedTimer !== null) {
    clearTimeout(copiedTimer)
  }
})
</script>

<template>
  <section class="border-b border-slate-800 last:border-b-0" data-testid="todo-place-group" :data-place-key="group.key">
    <header class="flex items-center gap-2 px-3 pb-1 pt-2" data-testid="todo-place-header">
      <span class="min-w-0 truncate font-display text-sm font-semibold tracking-wide text-cyan-300" :title="placeTitle">{{ placeTitle }}</span>
      <span v-if="placeSubtitle" class="shrink-0 text-xs text-slate-500">{{ placeSubtitle }}</span>
      <span
        v-if="group.here === true"
        data-testid="todo-here-badge"
        class="shrink-0 whitespace-nowrap rounded-sm border border-emerald-400/30 px-1.5 text-[10.5px] text-emerald-400"
      >{{ t('industryTodo.hereBadge') }}</span>
      <button
        v-if="showAccessCheck"
        type="button"
        data-testid="todo-access-check"
        :disabled="accessCheckBusy"
        class="ml-auto shrink-0 rounded border border-slate-600 bg-slate-800/60 px-2.5 py-1 text-xs font-medium text-slate-300 transition-colors hover:border-cyan-500/40 hover:text-cyan-300 disabled:cursor-not-allowed disabled:opacity-60"
        @click="emit('check-access')"
      >{{ accessCheckLabel }}</button>
    </header>
    <div v-if="marketChoiceTypeIds.length > 0" data-testid="todo-choose-market" class="flex flex-wrap items-center gap-2 px-3 pb-2">
      <span class="text-xs text-slate-400">{{ t('industryTodo.marketChoice.label') }}</span>
      <button
        v-for="market in (['jita', 'structure'] as const)"
        :key="market"
        type="button"
        :data-testid="`todo-choose-market-${market}`"
        :disabled="marketChoiceSaving === true"
        class="rounded border border-cyan-500/40 bg-cyan-500/10 px-2.5 py-1 text-xs font-medium text-cyan-300 transition-colors hover:bg-cyan-500/20 disabled:cursor-not-allowed disabled:opacity-50"
        @click="emit('choose-market', { market, typeIds: marketChoiceTypeIds })"
      >{{ t(`industryTodo.marketChoice.${market}`) }}</button>
      <p v-if="marketChoiceError" data-testid="todo-choose-market-error" role="alert" class="w-full text-xs text-red-400">{{ marketChoiceError }}</p>
    </div>
    <p v-if="showAccessCheck && accessCheckState === 'failed' && accessCheckFailure" data-testid="todo-access-check-error" role="alert" class="px-3 pb-1 text-xs text-red-400">{{ t(`industryTodo.accessCheck.${accessCheckFailure}`) }}</p>
    <div v-if="multibuy" class="px-3 pb-2">
      <button
        type="button"
        data-testid="todo-multibuy"
        class="rounded border border-cyan-500/40 bg-cyan-500/10 px-2.5 py-1 text-xs font-medium text-cyan-300 transition-colors hover:bg-cyan-500/20"
        @click="copyMultibuy"
      >{{ multibuyLabel }}</button>
      <button
        v-for="projectBuy in projectScoped === true ? [] : projectBuys"
        :key="projectBuy.projectId"
        type="button"
        data-testid="todo-multibuy-project"
        class="ml-2 rounded border border-slate-600 bg-slate-800/60 px-2.5 py-1 text-xs font-medium text-slate-300 transition-colors hover:border-cyan-500/40 hover:text-cyan-300"
        @click="copyLines(projectBuy.lines)"
      >{{ projectBuyLabel(projectBuy) }}</button>
      <p v-if="copied" data-testid="todo-multibuy-feedback" class="mt-1 text-xs text-emerald-400">{{ t('industryTodo.multibuy.copied') }}</p>
      <p v-if="copyFailed" data-testid="todo-copy-error" class="mt-1 text-xs text-red-400">{{ t('industryTodo.multibuy.copyFailed') }}</p>
      <p v-if="multibuy.skippedCount > 0" data-testid="todo-multibuy-skipped" class="mt-1 text-xs text-slate-500">{{ t('industryTodo.multibuy.skipped', multibuy.skippedCount) }}</p>
    </div>
    <div v-for="displayed in displayedActions" :key="displayed.key">
    <component
      :is="projectScoped === true ? 'button' : 'router-link'"
      v-bind="rowBinding(displayed.action)"
      :data-testid="displayed.member ? 'todo-action-member' : 'todo-action'"
      class="flex w-full items-center gap-2 px-3 py-1.5 text-left transition-colors hover:bg-slate-800/60"
      :class="displayed.member ? 'pl-8' : ''"
    >
      <span class="w-16 shrink-0 font-display text-xs font-semibold uppercase tracking-wider text-amber-400">{{ t(`industryTodo.verbs.${displayed.action.code}`) }}</span>{{ ' ' }}
      <img
        loading="lazy"
        decoding="async"
        width="32"
        height="32"
        v-if="displayed.action.typeId !== null"
        :src="getTypeIconUrl(displayed.action.typeId, 32)"
        alt=""
        class="h-8 w-8 shrink-0"
        @error="onImageError"
      >{{ ' ' }}
      <span class="min-w-0 flex-1">
        <span v-if="typeNameOf(displayed.action) !== null" class="block truncate text-sm text-slate-200" :title="typeNameOf(displayed.action) ?? undefined">{{ typeNameOf(displayed.action) }}</span>{{ ' ' }}
        <small v-if="detailOf(displayed.action, displayed.count)" class="block text-xs text-slate-400">{{ detailOf(displayed.action, displayed.count) }}</small>{{ ' ' }}
        <small
          v-if="displayed.action.reservedByOthers.length > 0"
          data-testid="todo-reserved-by-others"
          class="block text-xs text-cyan-400/80"
        >{{ reservedByOthersText(displayed.action) }}</small>{{ ' ' }}
        <span v-if="projectScoped !== true" class="mt-0.5 inline-block rounded-sm border border-slate-700 px-1 text-[10.5px] text-slate-400">{{ projectLabel(displayed.action) }}</span>{{ ' ' }}
        <span
          v-if="displayed.action.access === 'unknown'"
          data-testid="todo-access-unknown"
          class="mt-0.5 inline-block rounded-sm border border-amber-400/30 px-1 text-[10.5px] text-amber-400"
        >{{ t('industryTodo.accessUnknown') }}</span>
      </span>
      <svg class="h-4 w-4 shrink-0 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
      </svg>
    </component>
    <div
      v-if="displayed.action.splitOverhead !== null"
      data-testid="todo-split-overhead"
      class="px-3 pb-1.5 pl-[7.75rem] text-xs"
    >
      <p data-testid="todo-split-overhead-title" :class="allCoveredBySafetyMargin(displayed.action.splitOverhead.materials) ? 'text-slate-400' : 'text-amber-400'">{{ t('industryTodo.splitOverhead.title', { jobs: n(displayed.action.splitOverhead.jobCount), bomJobs: n(displayed.action.splitOverhead.bomJobCount) }) }}</p>
      <ul class="mt-0.5 space-y-0.5">
        <li v-for="material in displayed.action.splitOverhead.materials" :key="material.typeId" data-testid="todo-split-overhead-material" class="break-words" :class="{ 'text-slate-500': material.coveredBySafetyMargin }">
          <template v-if="material.coveredBySafetyMargin">
            <span class="tabular-nums">+{{ n(material.extraQuantity) }}</span> {{ material.typeName ?? t('industryTodo.unnamedType') }} <span class="tabular-nums">{{ t('industryTodo.splitOverhead.percent', { percent: n(overheadPercentOf(material)) }) }}</span>
            <span v-if="!allCoveredBySafetyMargin(displayed.action.splitOverhead.materials)" data-testid="todo-split-overhead-material-covered" class="inline-block rounded-sm border border-emerald-400/30 px-1 text-[10.5px] text-emerald-400">{{ t('industryTodo.splitOverhead.coveredByMargin') }}</span>
          </template>
          <template v-else>
            <span class="tabular-nums text-amber-400">+{{ n(material.extraQuantity) }}</span> <span class="text-slate-300">{{ material.typeName ?? t('industryTodo.unnamedType') }}</span> <span class="tabular-nums text-slate-500">{{ t('industryTodo.splitOverhead.percent', { percent: n(overheadPercentOf(material)) }) }}</span>
          </template>
        </li>
      </ul>
      <span
        v-if="allCoveredBySafetyMargin(displayed.action.splitOverhead.materials)"
        data-testid="todo-split-overhead-covered"
        class="mt-0.5 inline-block rounded-sm border border-emerald-400/30 px-1 text-[10.5px] text-emerald-400"
      >{{ t('industryTodo.splitOverhead.coveredBySafetyMargin') }}</span>
    </div>
    <button
      v-if="projectScoped === true && displayed.splitRows.length > 0"
      type="button"
      data-testid="todo-job-split-toggle"
      :aria-expanded="unfoldedSplitKeys.has(displayed.key)"
      class="block px-3 pb-1.5 pl-[7.75rem] text-xs text-cyan-400 hover:text-cyan-300"
      @click="toggleSplit(displayed.key)"
    >{{ unfoldedSplitKeys.has(displayed.key) ? '▾' : '▸' }} {{ t('industryTodo.jobSplit.toggle', { n: n(displayed.splitRows.length) }, displayed.splitRows.length) }}</button>
    <table v-if="isSplitShown(displayed)" data-testid="todo-job-split" class="ml-[7.75rem] mr-3 text-xs" :class="projectScoped === true ? 'mb-2 w-[calc(100%-8.5rem)]' : 'mb-1.5'">
      <thead>
        <tr class="text-left text-[10.5px] uppercase tracking-wider text-slate-500">
          <th class="font-medium" :class="splitHeaderClass">{{ t('industryTodo.jobSplit.pilot') }}</th>
          <th class="font-medium" :class="splitHeaderClass">{{ t(projectScoped === true ? 'industryTodo.jobSplit.jobsShort' : 'industryTodo.jobSplit.jobs') }}</th>
          <th class="text-right font-medium" :class="splitHeaderClass">{{ t('industryTodo.jobSplit.runs') }}</th>
          <th />
        </tr>
      </thead>
      <tbody>
        <tr v-for="row in displayed.splitRows" :key="row.characterName ?? ''" data-testid="todo-job-split-row" class="border-t border-slate-800">
          <td class="truncate py-0.5 text-slate-200" :class="projectScoped === true ? 'max-w-[7.5rem] pr-2.5' : 'max-w-[12rem] pr-4'" :title="row.characterName ?? undefined">{{ row.characterName ?? t('industryTodo.jobSplit.anyPilot') }}</td>
          <td class="py-0.5 text-slate-300" :class="projectScoped === true ? 'whitespace-nowrap pr-2.5 tabular-nums' : 'pr-4'">{{ jobSplitText(row) }}</td>
          <td class="py-0.5 text-right tabular-nums text-slate-400" :class="splitCellPadding">{{ n(row.runCount) }}</td>
          <td class="py-0.5" :class="{ 'text-right': projectScoped === true }">
            <button
              type="button"
              data-testid="todo-job-split-copy"
              class="rounded border border-slate-600 bg-slate-800/60 px-2 py-0.5 text-slate-300 transition-colors hover:border-cyan-500/40 hover:text-cyan-300"
              @click="copyText(row.copyText, jobSplitCopyKey(displayed.action, row))"
            >{{ t('industryTodo.jobSplit.copy') }}</button>
            <span v-if="copiedKey === jobSplitCopyKey(displayed.action, row)" data-testid="todo-job-split-feedback" class="ml-2 text-emerald-400">{{ t('industryTodo.jobSplit.copied') }}</span>
            <span v-if="failedKey === jobSplitCopyKey(displayed.action, row)" data-testid="todo-job-split-error" class="ml-2 text-red-400">{{ t('industryTodo.jobSplit.copyFailed') }}</span>
          </td>
        </tr>
      </tbody>
    </table>
    <button
      v-if="displayed.count > 1 && !displayed.member"
      type="button"
      data-testid="todo-action-expand"
      :aria-expanded="unfoldedRowKeys.has(displayed.row.key)"
      class="px-3 pb-1.5 pl-[7.75rem] text-xs text-cyan-400 hover:text-cyan-300"
      @click="toggleRow(displayed.row)"
    >{{ t(unfoldedRowKeys.has(displayed.row.key) ? 'industryTodo.identical.hide' : 'industryTodo.identical.show', { n: displayed.count }) }}</button>
    </div>
  </section>
</template>
