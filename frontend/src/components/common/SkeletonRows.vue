<script setup lang="ts">
import { computed } from 'vue'
import SkeletonBlock from '@/components/common/SkeletonBlock.vue'
import { provideSkeletonReveal } from '@/composables/useSkeletonReveal'
import { SKELETON_DEFAULT_ROWS, skeletonCount, type SkeletonColumn } from '@/utils/skeleton'

const props = withDefaults(defineProps<{
  label: string
  count?: number
  lead?: boolean
  columns?: number
  headers?: SkeletonColumn[]
  compact?: boolean
}>(), {
  count: undefined,
  lead: true,
  columns: 1,
  headers: undefined,
  compact: false,
})

provideSkeletonReveal()

const rows = computed(() => skeletonCount(props.count, SKELETON_DEFAULT_ROWS))
const cellPadding = computed(() => props.compact ? 'px-3 py-2.5' : 'px-4 py-3')
const THUMB_SIZE = 32
const COMPACT_THUMB_SIZE = 28
const LINE_HEIGHT = 20
const SUB_LINE_HEIGHT = 16
</script>

<template>
  <div role="status">
    <span class="sr-only">{{ label }}</span>
    <div aria-hidden="true">
      <table v-if="headers" class="w-full">
        <thead>
          <tr class="border-b border-slate-800/50">
            <th
              v-for="(column, columnIndex) in headers"
              :key="columnIndex"
              class="text-xs font-medium uppercase tracking-wider text-slate-500"
              :class="[cellPadding, column.align === 'end' ? 'text-right' : 'text-left', column.cellClass]"
            >{{ column.label }}</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="row in rows" :key="row" data-testid="skeleton-row" class="border-t border-slate-800/30 first:border-t-0">
            <td
              v-for="(column, columnIndex) in headers"
              :key="columnIndex"
              :class="[cellPadding, column.cellClass]"
            >
              <div v-if="column.kind === 'lead'" class="flex items-center gap-3">
                <SkeletonBlock :width="`${THUMB_SIZE}px`" :height="THUMB_SIZE" fixed />
                <div class="min-w-0 flex-1">
                  <SkeletonBlock width="62%" :height="12" :line="LINE_HEIGHT" />
                  <SkeletonBlock width="28%" :height="9" :line="SUB_LINE_HEIGHT" />
                </div>
              </div>
              <SkeletonBlock v-else-if="column.kind === 'thumb'" :width="`${COMPACT_THUMB_SIZE}px`" :height="COMPACT_THUMB_SIZE" fixed />
              <SkeletonBlock v-else :width="column.width ?? '60px'" :height="12" :line="LINE_HEIGHT" :end="column.align === 'end'" />
            </td>
          </tr>
        </tbody>
      </table>
      <div v-else>
        <div
          v-for="row in rows"
          :key="row"
          data-testid="skeleton-row"
          class="flex min-h-14 items-center gap-3 border-t border-slate-800 px-5 py-2.5 first:border-t-0"
        >
          <SkeletonBlock v-if="lead" :width="`${THUMB_SIZE}px`" :height="THUMB_SIZE" fixed />
          <div class="min-w-0 flex-1">
            <SkeletonBlock width="60%" :height="12" :line="LINE_HEIGHT" />
            <SkeletonBlock width="35%" :height="9" :line="SUB_LINE_HEIGHT" />
          </div>
          <SkeletonBlock v-for="column in columns" :key="column" width="40px" :height="14" :line="28" fixed />
        </div>
      </div>
    </div>
  </div>
</template>
