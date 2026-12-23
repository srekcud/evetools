<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import IskAmount from './IskAmount.vue'
import UnknownValue from './UnknownValue.vue'
import type { SummaryBandCell } from './summaryBand'

defineProps<{
  cells: SummaryBandCell[]
  label: string
}>()

const emit = defineEmits<{
  select: [key: string]
}>()

const { t } = useI18n()
const { formatNumber } = useFormatters()

const UNKNOWN_HATCH = 'bg-[repeating-linear-gradient(45deg,transparent_0_6px,rgba(100,116,139,0.13)_6px_12px)]'
const ESTIMATE_VALUE = 'border-b border-dashed border-slate-500 text-slate-300'
const INTERACTIVE_CELL = 'cursor-pointer hover:bg-slate-800/60 focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-cyan-400'
const PRESSED_CELL = 'border-b-2 border-b-cyan-400 bg-cyan-500/10'

function isUnknown(cell: SummaryBandCell): boolean {
  return cell.value === null && !cell.loading
}

function isPressable(cell: SummaryBandCell): boolean {
  return cell.pressed !== undefined
}

function elementOf(cell: SummaryBandCell) {
  if (cell.to !== undefined) return RouterLink
  return isPressable(cell) ? 'button' : 'div'
}

function attrsOf(cell: SummaryBandCell): Record<string, unknown> {
  if (cell.to !== undefined) return { to: cell.to }
  if (!isPressable(cell)) return {}
  return { type: 'button', 'aria-pressed': cell.pressed ? 'true' : 'false', onClick: () => emit('select', cell.key) }
}

function cellClassOf(cell: SummaryBandCell): string[] {
  const classes = ['block border-r border-slate-700 px-3.5 py-2.5 text-left last:border-r-0']
  if (isUnknown(cell)) classes.push(UNKNOWN_HATCH)
  if (cell.to !== undefined || isPressable(cell)) classes.push(INTERACTIVE_CELL)
  if (cell.pressed) classes.push(PRESSED_CELL)
  return classes
}

function valueClassOf(cell: SummaryBandCell): string[] {
  if (cell.value === null) return ['text-slate-400']
  if (cell.estimate) return [ESTIMATE_VALUE]
  if (cell.tone === 'signed') return [cell.value < 0 ? 'text-red-400' : 'text-emerald-400']
  return ['text-slate-100']
}

function partialCount(cell: SummaryBandCell): number {
  return cell.value !== null && cell.missingCount !== undefined ? cell.missingCount : 0
}
</script>

<template>
  <div
    role="group"
    :aria-label="label"
    class="mb-4 grid grid-cols-2 rounded-sm border border-slate-700 bg-slate-900/80 md:grid-cols-[repeat(var(--summary-band-cells),minmax(0,1fr))]"
    :style="{ '--summary-band-cells': cells.length }"
  >
    <component
      :is="elementOf(cell)"
      v-for="cell in cells"
      :key="cell.key"
      v-bind="attrsOf(cell)"
      :data-testid="`summary-band-cell-${cell.key}`"
      :data-unknown="isUnknown(cell) ? 'true' : undefined"
      :data-estimate="cell.estimate && cell.value !== null ? 'true' : undefined"
      :class="cellClassOf(cell)"
    >
      <div data-testid="summary-band-label" class="font-display text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ cell.label }}</div>
      <div
        data-testid="summary-band-value"
        class="inline-block font-display text-[19px] font-bold tracking-[0.02em]"
        :class="valueClassOf(cell)"
        style="font-variant-numeric: tabular-nums;"
      >
        <UnknownValue v-if="cell.value === null" :loading="cell.loading" :reason="cell.unknownReason" />
        <IskAmount v-else-if="cell.unit !== 'count'" :value="cell.value" />
        <template v-else>{{ formatNumber(cell.value, 0) }}</template>
        <span v-if="partialCount(cell) > 0" class="block font-sans text-xs font-normal tracking-normal text-amber-300">{{ t('common.summaryBand.partial', { count: partialCount(cell) }) }}</span>
      </div>
      <div v-if="cell.note" data-testid="summary-band-note" class="text-xs text-slate-400">{{ cell.note }}</div>
    </component>
  </div>
</template>
