<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import type { PlacedAction } from '@/stores/group-industry/types'
import type { SlotActivity, SlotTrackerCharacter } from '@/stores/industry/types'
import { freeSlotFillOf, type FreeSlotFillCharacter } from '@/utils/freeSlotFill'

const SLOT_KINDS: SlotActivity[] = ['manufacturing', 'reaction', 'science']

const props = defineProps<{
  characters: SlotTrackerCharacter[]
  actions: PlacedAction[]
  loading: boolean
  error: string | null
}>()

const emit = defineEmits<{
  'open-slot-tracker': []
}>()

const { t, n } = useI18n()
const { formatNumber } = useFormatters()

const fill = computed(() => freeSlotFillOf(props.characters, props.actions))
const isEmpty = computed(() => fill.value.unassigned.length === 0 && fill.value.characters.every(character => character.lines.length === 0))

function freeTextOf(character: FreeSlotFillCharacter, kind: SlotActivity): string {
  const count = character.free[kind]
  return `${t(`industry.dashboard.fillSlots.kinds.${kind}`)} ${count === null ? t('industry.dashboard.fillSlots.unknown') : n(count)}`
}

function splitTextOf(character: FreeSlotFillCharacter, line: FreeSlotFillCharacter['lines'][number]): string {
  void character
  return line.split === null ? '' : line.split.groups.map(group => `${n(group.count)} × ${n(group.runs)}`).join(' + ')
}

function placeNameOf(action: PlacedAction): string {
  return action.place.name === null ? t('industry.dashboard.fillSlots.unknownPlace') : action.place.name
}

function projectNameOf(action: PlacedAction): string {
  return action.projectName === null || action.projectName === '' ? t('industry.dashboard.fillSlots.unnamedProject') : action.projectName
}

function suggestionKindOf(activityType: string): string {
  return SLOT_KINDS.includes(activityType as SlotActivity) ? t(`industry.dashboard.fillSlots.kinds.${activityType}`) : activityType
}
</script>

<template>
  <section data-testid="fill-free-slots" class="mb-6 rounded-xl border border-slate-800 bg-slate-900">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-800 px-6 py-4">
      <div>
        <h3 class="text-lg font-semibold text-slate-100">{{ t('industry.dashboard.fillSlots.title') }}</h3>
        <p class="mt-0.5 text-xs text-slate-500">{{ t('industry.dashboard.fillSlots.intro') }}</p>
      </div>
      <button
        type="button"
        data-testid="fill-free-slots-open-tracker"
        class="rounded border border-slate-600 bg-slate-800/60 px-3 py-1.5 text-xs text-slate-300 transition-colors hover:border-cyan-500/40 hover:text-cyan-300"
        @click="emit('open-slot-tracker')"
      >{{ t('industry.dashboard.fillSlots.openTracker') }}</button>
    </div>

    <p v-if="error !== null" data-testid="fill-free-slots-error" role="alert" class="px-6 py-4 text-sm text-red-300">{{ t('industry.dashboard.fillSlots.error') }} {{ error }}</p>
    <p v-else-if="loading && actions.length === 0" data-testid="fill-free-slots-loading" class="px-6 py-4 text-sm text-slate-400">{{ t('industry.dashboard.fillSlots.loading') }}</p>

    <div class="divide-y divide-slate-800/60">
      <div v-for="character in fill.characters" :key="character.characterId" data-testid="fill-free-slots-character" class="px-6 py-3.5">
        <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
          <span class="font-display text-sm font-semibold tracking-wide text-cyan-300">{{ character.characterName }}</span>
          <span v-for="kind in SLOT_KINDS" :key="kind" class="text-xs text-slate-400">{{ freeTextOf(character, kind) }}</span>
        </div>
        <p
          v-if="character.overbooked"
          data-testid="fill-free-slots-overbooked"
          class="mt-1 text-xs text-amber-400"
        >{{ t('industry.dashboard.fillSlots.overbooked', { jobs: formatNumber(character.assignedJobCount, 0), slots: formatNumber(character.freeJobSlotCount ?? 0, 0) }, character.freeJobSlotCount ?? 0) }}</p>
        <ul v-if="character.lines.length > 0" class="mt-2 space-y-1">
          <li v-for="line in character.lines" :key="line.action.id" data-testid="fill-free-slots-line" class="flex flex-wrap items-baseline gap-x-3 text-sm">
            <span class="font-display text-xs font-semibold uppercase tracking-wider text-amber-400">{{ t('industryTodo.verbs.launch_job') }}</span>
            <span class="text-slate-200">{{ line.action.typeName }}</span>
            <span class="tabular-nums text-slate-300">{{ splitTextOf(character, line) }}</span>
            <span class="text-xs text-slate-500">{{ placeNameOf(line.action) }} · {{ projectNameOf(line.action) }}</span>
          </li>
        </ul>
        <ul v-if="character.suggestions.some(entry => entry.suggestion !== null)" class="mt-2 space-y-1">
          <li
            v-for="entry in character.suggestions.filter(candidate => candidate.suggestion !== null)"
            :key="entry.activityType"
            data-testid="fill-free-slots-suggestion"
            class="text-xs text-slate-400"
          >
            {{ suggestionKindOf(entry.activityType) }}
            <span class="text-slate-200">{{ entry.suggestion?.typeName }}</span>
            <span v-if="entry.suggestion?.runs != null" class="tabular-nums"> · {{ t('industry.dashboard.fillSlots.runs', { runs: formatNumber(entry.suggestion.runs, 0) }) }}</span>
          </li>
        </ul>
      </div>
    </div>

    <div v-if="fill.unassigned.length > 0" data-testid="fill-free-slots-unassigned" class="border-t border-slate-800 px-6 py-3.5">
      <h4 class="text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('industry.dashboard.fillSlots.unassigned') }}</h4>
      <ul class="mt-2 space-y-1">
        <li v-for="action in fill.unassigned" :key="action.id" class="flex flex-wrap items-baseline gap-x-3 text-sm">
          <span class="font-display text-xs font-semibold uppercase tracking-wider text-amber-400">{{ t('industryTodo.verbs.launch_job') }}</span>
          <span class="text-slate-200">{{ action.typeName }}</span>
          <span class="text-xs text-slate-500">{{ placeNameOf(action) }} · {{ projectNameOf(action) }}</span>
        </li>
      </ul>
    </div>

    <p v-if="isEmpty && error === null && !loading" data-testid="fill-free-slots-empty" class="px-6 py-4 text-sm text-slate-400">{{ t('industry.dashboard.fillSlots.empty') }}</p>
  </section>
</template>
