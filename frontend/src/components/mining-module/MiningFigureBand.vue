<script setup lang="ts">
import UnknownValue from '@/components/common/UnknownValue.vue'
import type { MiningFigureCell } from './miningFigureBand'

const props = withDefaults(
  defineProps<{
    cells: MiningFigureCell[]
    label: string
    testIdPrefix?: string
  }>(),
  { testIdPrefix: 'figure-band' },
)

const UNKNOWN_HATCH = 'bg-[repeating-linear-gradient(45deg,transparent_0_6px,rgba(100,116,139,0.13)_6px_12px)]'

function isUnknown(cell: MiningFigureCell): boolean {
  return cell.text === null && cell.loading !== true
}

function cellClassOf(cell: MiningFigureCell): string[] {
  const classes = ['block border-r border-slate-700 px-3.5 py-2.5 text-left last:border-r-0']
  if (isUnknown(cell)) classes.push(UNKNOWN_HATCH)
  return classes
}

function noteClassOf(cell: MiningFigureCell): string {
  return cell.noteTone === 'warning' ? 'text-amber-300' : 'text-slate-400'
}

const cellTestIdPrefix = `${props.testIdPrefix}-cell-`
</script>

<template>
  <div
    role="group"
    :aria-label="label"
    :data-testid="`${testIdPrefix}-group`"
    class="grid grid-cols-2 rounded-sm border border-slate-700 bg-slate-900/80 md:grid-cols-[repeat(var(--figure-band-cells),minmax(0,1fr))]"
    :style="{ '--figure-band-cells': cells.length }"
  >
    <div
      v-for="cell in cells"
      :key="cell.key"
      :data-testid="`${cellTestIdPrefix}${cell.key}`"
      :data-unknown="isUnknown(cell) ? 'true' : undefined"
      :class="cellClassOf(cell)"
    >
      <div data-testid="figure-band-label" class="font-display text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ cell.label }}</div>
      <div
        data-testid="figure-band-value"
        class="font-display text-[19px] font-bold tracking-[0.02em] [overflow-wrap:anywhere]"
        :class="cell.text === null ? 'text-slate-400' : 'text-slate-100'"
        :title="cell.text ?? undefined"
        style="font-variant-numeric: tabular-nums;"
      >
        <UnknownValue v-if="cell.text === null" :loading="cell.loading" />
        <template v-else>{{ cell.text }}</template>
      </div>
      <div v-if="cell.note !== undefined" data-testid="figure-band-note" :data-tone="cell.noteTone" class="text-xs [overflow-wrap:anywhere]" :class="noteClassOf(cell)">
        <UnknownValue v-if="cell.note === null" />
        <template v-else>{{ cell.note }}</template>
      </div>
    </div>
  </div>
</template>
