<script setup lang="ts">
import { computed, onBeforeUnmount, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import type { PlacedAction, PlacedActionCode } from '@/stores/group-industry/types'
import { marketChoiceTypeIdsOf, type BulkMarketChoice } from '@/utils/bulkMarketChoice'
import { multibuyText } from '@/utils/multibuy'
import { actionRouteOf, placeMultibuy, projectMultibuys, reservedHoldersText, type MultibuyLine, type PlaceGroup, type ProjectMultibuy } from '@/utils/todoPlaces'

const COPIED_FEEDBACK_MS = 2000
const KNOWN_UNKNOWN_REASONS = ['market_not_chosen', 'market_structure_unset', 'station_unresolved']
const PLURAL_DETAIL_CODES: PlacedActionCode[] = ['launch_job', 'review_contributions', 'review_join_requests']

const TYPED_ACTION_CODES: PlacedActionCode[] = ['launch_job', 'source_material']

const props = defineProps<{
  group: PlaceGroup
  projectScoped?: boolean
  canChooseMarket?: boolean
  marketChoiceSaving?: boolean
  marketChoiceError?: string | null
}>()

const emit = defineEmits<{
  'select-action': [action: PlacedAction]
  'choose-market': [choice: BulkMarketChoice]
}>()

const { t, n } = useI18n()
const { getTypeIconUrl, onImageError } = useEveImages()

const copied = ref(false)
const copyFailed = ref(false)
let copiedTimer: ReturnType<typeof setTimeout> | null = null

function isKnownReason(reason: string | null): reason is string {
  return reason !== null && KNOWN_UNKNOWN_REASONS.includes(reason)
}

const multibuy = computed(() => placeMultibuy(props.group))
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

function detailOf(action: PlacedAction): string {
  if (action.quantity === null) {
    return action.code === 'launch_job' ? t('industryTodo.details.launchJobUnknownRuns') : ''
  }
  const key = `industryTodo.details.${action.code}`
  const quantityText = PLURAL_DETAIL_CODES.includes(action.code) ? t(key, { n: n(action.quantity) }, action.quantity) : t(key, { n: n(action.quantity) })
  return action.code === 'launch_job' && launchJobCount(action) > 1 ? `${quantityText} · ${launchJobSplitText(action)}` : quantityText
}

function launchJobCount(action: PlacedAction): number {
  return action.jobs.reduce((total, job) => total + job.count, 0)
}

function launchJobSplitText(action: PlacedAction): string {
  const partsByCharacter = new Map<string | null, string[]>()
  for (const job of action.jobs) {
    partsByCharacter.set(job.characterName, [...(partsByCharacter.get(job.characterName) ?? []), `${n(job.count)} × ${n(job.runs)}`])
  }
  const groups = [...partsByCharacter].map(([characterName, parts]) => (characterName === null ? parts.join(' + ') : `${characterName}: ${parts.join(' + ')}`))
  return t('industryTodo.details.launchJobSplit', { jobs: groups.join('; ') })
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

async function copyLines(lines: readonly MultibuyLine[]): Promise<void> {
  if (copiedTimer !== null) {
    clearTimeout(copiedTimer)
    copiedTimer = null
  }
  copyFailed.value = false
  try {
    await navigator.clipboard.writeText(multibuyText(lines))
  } catch {
    copied.value = false
    copyFailed.value = true
    return
  }
  copyFailed.value = false
  copied.value = true
  copiedTimer = setTimeout(() => { copied.value = false }, COPIED_FEEDBACK_MS)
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
    <component
      :is="projectScoped === true ? 'button' : 'router-link'"
      v-for="action in group.actions"
      :key="action.id"
      v-bind="rowBinding(action)"
      data-testid="todo-action"
      class="flex w-full items-center gap-2 px-3 py-1.5 text-left transition-colors hover:bg-slate-800/60"
    >
      <span class="w-16 shrink-0 font-display text-xs font-semibold uppercase tracking-wider text-amber-400">{{ t(`industryTodo.verbs.${action.code}`) }}</span>{{ ' ' }}
      <img
        v-if="action.typeId !== null"
        :src="getTypeIconUrl(action.typeId, 32)"
        alt=""
        class="h-8 w-8 shrink-0"
        @error="onImageError"
      >{{ ' ' }}
      <span class="min-w-0 flex-1">
        <span v-if="typeNameOf(action) !== null" class="block truncate text-sm text-slate-200" :title="typeNameOf(action) ?? undefined">{{ typeNameOf(action) }}</span>{{ ' ' }}
        <small v-if="detailOf(action)" class="block text-xs text-slate-400">{{ detailOf(action) }}</small>{{ ' ' }}
        <small
          v-if="action.reservedByOthers.length > 0"
          data-testid="todo-reserved-by-others"
          class="block text-xs text-cyan-400/80"
        >{{ reservedByOthersText(action) }}</small>{{ ' ' }}
        <span v-if="projectScoped !== true" class="mt-0.5 inline-block rounded-sm border border-slate-700 px-1 text-[10.5px] text-slate-400">{{ projectLabel(action) }}</span>{{ ' ' }}
        <span
          v-if="action.access === 'unknown'"
          data-testid="todo-access-unknown"
          class="mt-0.5 inline-block rounded-sm border border-amber-400/30 px-1 text-[10.5px] text-amber-400"
        >{{ t('industryTodo.accessUnknown') }}</span>
      </span>
      <svg class="h-4 w-4 shrink-0 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
      </svg>
    </component>
  </section>
</template>
