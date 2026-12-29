<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import SyncProgressBar from '@/components/common/SyncProgressBar.vue'
import type { SyncProgress } from '@/stores/sync'

defineProps<{
  progress: SyncProgress
}>()

const { t } = useI18n()
</script>

<template>
  <div class="bg-slate-900 rounded-lg p-4 border border-slate-800">
    <div class="flex items-center justify-between mb-2">
      <span class="text-sm text-slate-300">{{ progress.message || t('assets.syncing') }}</span>
      <span v-if="progress.progress !== null" class="text-sm text-cyan-400 font-mono">{{ progress.progress }}%</span>
    </div>
    <SyncProgressBar :progress="progress.progress" :label="progress.message || t('assets.syncing')" />
  </div>
</template>
