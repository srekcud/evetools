<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { ScanDiagnosisLine } from '@/composables/useBatchScanDiagnosis'

defineProps<{
  diagnosisLines: ScanDiagnosisLine[]
}>()

const { t } = useI18n()
</script>

<template>
  <div class="bg-slate-900 rounded-xl border border-slate-800 p-8 text-center">
    <svg class="w-12 h-12 mx-auto mb-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" />
    </svg>
    <p class="text-slate-500">{{ t('industry.scanner.batch.noResults') }}</p>
    <div v-if="diagnosisLines.length > 0" data-test="scan-diagnosis" class="mt-4 text-left max-w-xl mx-auto">
      <p class="text-xs text-slate-500 uppercase tracking-wider mb-2">{{ t('industry.scanner.batchDiagnosis.title') }}</p>
      <ul class="space-y-1 text-sm text-amber-400">
        <li v-for="line in diagnosisLines" :key="line.text">
          <router-link v-if="line.linksToIndustrySettings" :to="{ name: 'settings', params: { section: 'industry' } }" class="underline hover:text-amber-300">{{ line.text }}</router-link>
          <template v-else>{{ line.text }}</template>
        </li>
      </ul>
    </div>
  </div>
</template>
