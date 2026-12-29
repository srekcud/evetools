<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import { visiblePageNumbers } from '@/utils/visiblePageNumbers'

const props = defineProps<{
  totalPages: number
  totalItems: number
  pageSize: number
}>()

const currentPage = defineModel<number>('currentPage', { required: true })

const { t } = useI18n()
const { formatNumber } = useFormatters()

const visiblePages = computed(() => visiblePageNumbers(currentPage.value, props.totalPages))
</script>

<template>
  <div class="px-4 py-3 border-t border-slate-800 flex items-center justify-between">
    <span class="text-xs text-slate-500">
      {{ t('industry.scanner.batch.showing') }}
      <span class="text-slate-400 font-mono">{{ (currentPage - 1) * pageSize + 1 }}-{{ Math.min(currentPage * pageSize, totalItems) }}</span>
      {{ t('industry.scanner.batch.of') }}
      <span class="text-slate-400 font-mono">{{ formatNumber(totalItems, 0) }}</span>
      {{ t('industry.scanner.batch.profitableItems') }}
    </span>
    <div class="flex items-center gap-1">
      <button
        @click="currentPage = Math.max(1, currentPage - 1)"
        :disabled="currentPage === 1"
        :class="[
          'px-2.5 py-1 border rounded text-table-cell font-mono transition-colors',
          currentPage === 1
            ? 'bg-slate-800/50 border-slate-700/50 text-slate-500 cursor-not-allowed'
            : 'bg-slate-800 border-slate-700 text-slate-400 hover:border-cyan-500/30 hover:text-cyan-400',
        ]"
      >&laquo;</button>
      <template v-for="page in visiblePages" :key="page">
        <span v-if="page === '...'" class="text-xs text-slate-500 px-1">...</span>
        <button
          v-else
          @click="currentPage = page"
          :class="[
            'px-2.5 py-1 border rounded text-table-cell font-mono transition-colors',
            currentPage === page
              ? 'bg-cyan-600/20 border-cyan-500/30 text-cyan-400'
              : 'bg-slate-800 border-slate-700 text-slate-400 hover:border-cyan-500/30 hover:text-cyan-400',
          ]"
        >{{ page }}</button>
      </template>
      <button
        @click="currentPage = Math.min(totalPages, currentPage + 1)"
        :disabled="currentPage === totalPages"
        :class="[
          'px-2.5 py-1 border rounded text-table-cell transition-colors',
          currentPage === totalPages
            ? 'bg-slate-800/50 border-slate-700/50 text-slate-500 cursor-not-allowed'
            : 'bg-slate-800 border-slate-700 text-slate-400 hover:border-cyan-500/30',
        ]"
      >&raquo;</button>
    </div>
  </div>
</template>
