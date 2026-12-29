<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'

defineProps<{
  lastScanAt: Date | null
  scanLoading: boolean
}>()

const emit = defineEmits<{
  scan: []
}>()

const { t } = useI18n()
const { formatDateTime } = useFormatters()
</script>

<template>
  <div class="flex items-center justify-between">
    <div>
      <h3 class="text-lg font-bold text-slate-100 flex items-center gap-2">
        <svg class="w-5 h-5 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
        </svg>
        {{ t('industry.scanner.batch.title') }}
      </h3>
      <p class="text-sm text-slate-500 mt-0.5">{{ t('industry.scanner.batch.subtitle') }}</p>
    </div>
    <div class="flex items-center gap-4">
      <div v-if="lastScanAt && !isNaN(lastScanAt.getTime())" class="text-xs text-slate-500 text-right">
        <div>{{ t('industry.scanner.batch.lastScan') }}</div>
        <div class="font-mono text-slate-400">{{ formatDateTime(lastScanAt.toISOString()) }}</div>
      </div>
      <button
        @click="emit('scan')"
        :disabled="scanLoading"
        class="px-5 py-2.5 btn-primary text-sm font-semibold flex items-center gap-2 transition-colors shadow-lg shadow-cyan-600/20 disabled:opacity-50"
      >
        <svg v-if="scanLoading" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
        </svg>
        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        {{ t('industry.scanner.batch.scanNow') }}
      </button>
    </div>
  </div>
</template>
