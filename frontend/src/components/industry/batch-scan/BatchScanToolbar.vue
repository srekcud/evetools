<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'

defineProps<{
  resultCount: number
  selectedCount: number
  blueprintsLoading: boolean
  startProjectError: string | null
  copied: boolean
}>()

const emit = defineEmits<{
  startProject: []
  copy: []
}>()

const { t } = useI18n()
const { formatNumber } = useFormatters()
</script>

<template>
  <div class="px-4 py-3 border-b border-slate-800 flex items-center justify-between">
    <div class="flex items-center gap-2">
      <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M3 14h18m-9-4v8m-7 0h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
      </svg>
      <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.scanner.batch.results') }}</h4>
      <span class="text-xs px-2 py-0.5 bg-cyan-500/10 text-cyan-400 rounded-full font-mono">{{ formatNumber(resultCount, 0) }}</span>
    </div>
    <div class="flex items-center gap-3">
      <span v-if="startProjectError" class="text-xs text-red-400" data-testid="scan-start-project-error">{{ startProjectError }}</span>
      <button
        type="button"
        class="px-3 py-1.5 btn-primary text-table-cell font-semibold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
        :disabled="selectedCount === 0 || blueprintsLoading"
        data-testid="scan-start-project"
        @click="emit('startProject')"
      >
        {{ t('industry.scanner.batch.startProject', { count: selectedCount }) }}
      </button>
      <button
        class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-slate-300 text-table-cell font-medium rounded-lg flex items-center gap-1.5 transition-colors border border-slate-700"
        @click="emit('copy')"
      >
        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2v-1M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
        </svg>
        <span v-if="copied">{{ t('industry.scanner.batch.copied') }}</span>
        <span v-else>{{ t('industry.scanner.batch.copyMultibuy') }}</span>
      </button>
      <span class="text-xs text-slate-500">{{ t('industry.scanner.batch.sortedBy') }} <span class="text-cyan-400 font-medium">{{ t('industry.scanner.batch.estIskDay') }}</span></span>
    </div>
  </div>
</template>
