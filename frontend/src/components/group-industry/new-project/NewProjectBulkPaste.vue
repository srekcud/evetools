<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { BulkLineResult } from '@/composables/useNewProjectBulkPaste'
import {
  MAXIMUM_MATERIAL_EFFICIENCY,
  MAXIMUM_BLUEPRINT_COPIES,
  MAXIMUM_RUNS,
  MAXIMUM_TIME_EFFICIENCY,
  MINIMUM_BLUEPRINT_COPIES,
  MINIMUM_RUNS,
  copiesStarOf,
  splitBulkLineFields,
  type BulkFaultyField,
  type BulkLineFieldName,
  type BulkRejectedLine,
} from '@/components/group-industry/bulkPasteLines'

defineProps<{
  results: BulkLineResult[]
  isParsing: boolean
}>()

defineEmits<{
  parse: []
  acceptSuggestion: [index: number]
  correct: [index: number]
}>()

const bulkText = defineModel<string>('bulkText', { required: true })

const { t } = useI18n()

const BULK_EXAMPLE_LINES = ['Ferox 2 4 x100', 'Ishtar 4 8 50', 'Ogre II 2 4 x10 *5']
const BULK_ANATOMY_LINE = BULK_EXAMPLE_LINES[BULK_EXAMPLE_LINES.length - 1]
const BULK_FIELD_NAMES = ['item', 'materialEfficiency', 'timeEfficiency', 'runs', 'copies'] as const
const BULK_FIELD_BOUNDS: Record<(typeof BULK_FIELD_NAMES)[number], { min: number; max: number } | null> = {
  item: null,
  materialEfficiency: { min: 0, max: MAXIMUM_MATERIAL_EFFICIENCY },
  timeEfficiency: { min: 0, max: MAXIMUM_TIME_EFFICIENCY },
  runs: { min: MINIMUM_RUNS, max: MAXIMUM_RUNS },
  copies: { min: MINIMUM_BLUEPRINT_COPIES, max: MAXIMUM_BLUEPRINT_COPIES },
}
const BULK_FIELD_CLASSES: Record<BulkLineFieldName, string> = {
  item: 'border border-cyan-500/40 bg-cyan-500/10 text-cyan-300',
  materialEfficiency: 'border border-violet-500/40 bg-violet-500/10 text-violet-300',
  timeEfficiency: 'border border-blue-500/40 bg-blue-500/10 text-blue-300',
  runs: 'border border-emerald-500/40 bg-emerald-500/10 text-emerald-300',
  copies: 'border border-dashed border-amber-500/50 bg-amber-500/10 text-amber-300',
  copiesSyntax: 'border border-dashed border-amber-500/50 bg-amber-500/10 text-amber-300',
}
const BULK_FAULTY_FIELD_CLASS = 'border border-red-500 bg-red-500/10 text-red-300 underline decoration-red-400 decoration-2 underline-offset-4'
const bulkAnatomySegments = splitBulkLineFields(BULK_ANATOMY_LINE) ?? []

function bulkSegmentClass(field: BulkLineFieldName, faultyField: BulkFaultyField | undefined): string {
  return field === faultyField ? BULK_FAULTY_FIELD_CLASS : BULK_FIELD_CLASSES[field]
}

function bulkRejectionMessage(result: BulkRejectedLine): string {
  switch (result.rejection) {
    case 'format':
      return t('groupIndustry.modals.newProject.bulkInvalidFormat')
    case 'copiesSyntax':
      return t('groupIndustry.modals.newProject.bulkInvalidCopiesSyntax', {
        token: result.faultyToken,
        copies: copiesStarOf(result.faultyToken),
      })
    case 'materialEfficiency':
      return t('groupIndustry.modals.newProject.bulkInvalidMaterialEfficiency', { max: MAXIMUM_MATERIAL_EFFICIENCY })
    case 'timeEfficiency':
      return t('groupIndustry.modals.newProject.bulkInvalidTimeEfficiency', { max: MAXIMUM_TIME_EFFICIENCY })
    case 'runs':
      return t('groupIndustry.modals.newProject.bulkInvalidRuns', { min: MINIMUM_RUNS, max: MAXIMUM_RUNS })
    case 'copies':
      return t('groupIndustry.modals.newProject.bulkInvalidCopies', { min: MINIMUM_BLUEPRINT_COPIES, max: MAXIMUM_BLUEPRINT_COPIES })
  }
}
</script>

<template>
  <div>
    <textarea
      v-model="bulkText"
      :aria-label="t('groupIndustry.modals.newProject.itemsLabel')"
      rows="5"
      :placeholder="t('groupIndustry.modals.newProject.bulkPlaceholder')"
      class="form-input w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-3 text-sm text-slate-200 font-mono placeholder-slate-500 resize-none"
      style="font-variant-numeric: tabular-nums;"
    ></textarea>
    <div class="mt-2 space-y-2 text-xs text-slate-400" data-testid="bulk-format-anatomy">
      <p class="font-semibold text-slate-300">{{ t('groupIndustry.modals.newProject.bulkFormat') }}</p>
      <p class="font-mono text-sm whitespace-pre-wrap break-words">
        <span
          v-for="(segment, segmentIndex) in bulkAnatomySegments"
          :key="segmentIndex"
          :class="segment.field === null ? '' : ['rounded px-1.5 py-0.5', BULK_FIELD_CLASSES[segment.field]]"
        >{{ segment.text }}</span>
      </p>
      <ul class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1">
        <li v-for="fieldName in BULK_FIELD_NAMES" :key="fieldName" class="flex items-baseline gap-2">
          <span class="shrink-0 rounded px-1.5 py-0.5 font-mono" :class="BULK_FIELD_CLASSES[fieldName]">
            {{ t(`groupIndustry.modals.newProject.bulkFieldName.${fieldName}`) }}
          </span>
          <span>{{ t(`groupIndustry.modals.newProject.bulkFieldRule.${fieldName}`, BULK_FIELD_BOUNDS[fieldName] ?? {}) }}</span>
        </li>
      </ul>
      <p>{{ t('groupIndustry.modals.newProject.bulkReading') }}</p>
      <p class="flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <span class="text-slate-500">{{ t('groupIndustry.modals.newProject.bulkExamples') }}</span>
        <span v-for="exampleLine in BULK_EXAMPLE_LINES" :key="exampleLine" class="font-mono text-slate-300">{{ exampleLine }}</span>
      </p>
    </div>
    <button
      class="btn-action mt-2 px-4 py-2 btn-primary text-sm flex items-center gap-2"
      :disabled="!bulkText.trim() || isParsing"
      @click="$emit('parse')"
    >
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
      </svg>
      {{ t('groupIndustry.modals.newProject.parseAndAdd') }}
    </button>
    <ul
      v-if="results.length > 0"
      aria-live="polite"
      class="mt-3 space-y-1.5"
      data-testid="bulk-line-results"
    >
      <li
        v-for="(result, index) in results"
        :key="`${index}-${result.line}`"
        data-testid="bulk-line-result"
        :data-status="result.status"
        class="flex items-start gap-3 rounded-lg border px-3 py-2 text-sm"
        :class="{
          'border-emerald-500/30 bg-emerald-500/5': result.status === 'recognized',
          'border-amber-500/30 bg-amber-500/5': result.status === 'unknown',
          'border-red-500/30 bg-red-500/5': result.status === 'invalid',
        }"
      >
        <span
          class="shrink-0 w-28 text-xs font-semibold uppercase tracking-wider"
          :class="{
            'text-emerald-400': result.status === 'recognized',
            'text-amber-400': result.status === 'unknown',
            'text-red-400': result.status === 'invalid',
          }"
        >
          {{ t(`groupIndustry.modals.newProject.bulkStatus.${result.status}`) }}
        </span>
        <div class="min-w-0 flex-1 text-slate-300">
          <template v-if="result.status === 'recognized'">
            {{ t(result.items.length > 1 ? 'groupIndustry.modals.newProject.bulkRecognizedCopies' : 'groupIndustry.modals.newProject.bulkRecognized', {
              copies: result.items.length,
              name: result.items[0].typeName,
              me: result.items[0].meLevel,
              te: result.items[0].teLevel,
              runs: result.items[0].runs,
            }) }}
          </template>
          <template v-else-if="result.status === 'unknown'">
            <p class="font-mono text-xs break-words">{{ t('groupIndustry.modals.newProject.bulkUnknown', { name: result.request.typeName }) }}</p>
            <p v-if="result.suggestion" class="mt-0.5 text-slate-400">
              {{ t('groupIndustry.modals.newProject.bulkSuggestion', { name: result.suggestion.typeName }) }}
            </p>
          </template>
          <template v-else>
            <p v-if="splitBulkLineFields(result.line) !== null && result.faultyField !== undefined" class="font-mono text-xs whitespace-pre-wrap break-words">
              <span
                v-for="(segment, segmentIndex) in splitBulkLineFields(result.line)"
                :key="segmentIndex"
                :class="segment.field === null ? '' : ['rounded px-1 py-0.5', bulkSegmentClass(segment.field, result.faultyField)]"
                :data-faulty-field="segment.field !== null && segment.field === result.faultyField ? segment.field : undefined"
              >{{ segment.text }}</span>
            </p>
            <p v-else class="font-mono text-xs break-words">{{ result.line }}</p>
            <p class="mt-0.5 text-slate-400">{{ bulkRejectionMessage(result) }}</p>
            <p v-if="result.rejection === 'copiesSyntax'" class="mt-0.5 text-slate-400">
              {{ t('groupIndustry.modals.newProject.bulkSuggestion', { name: result.correctedLine }) }}
            </p>
          </template>
        </div>
        <button
          v-if="result.status === 'unknown' && result.suggestion"
          type="button"
          class="shrink-0 rounded-md border border-cyan-500/40 px-2.5 py-1 text-xs font-medium text-cyan-300 hover:bg-cyan-500/10"
          @click="$emit('acceptSuggestion', index)"
        >
          {{ t('groupIndustry.modals.newProject.bulkCorrect') }}
        </button>
        <button
          v-else-if="result.status === 'invalid' && result.rejection === 'copiesSyntax'"
          type="button"
          class="shrink-0 rounded-md border border-cyan-500/40 px-2.5 py-1 text-xs font-medium text-cyan-300 hover:bg-cyan-500/10"
          :disabled="isParsing"
          @click="$emit('correct', index)"
        >
          {{ t('groupIndustry.modals.newProject.bulkCorrect') }}
        </button>
      </li>
    </ul>
  </div>
</template>
