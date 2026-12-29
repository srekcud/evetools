<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineProps<{
  isRefreshing: boolean
  refreshDisabled: boolean
}>()

defineEmits<{
  refresh: []
}>()

const { t } = useI18n()
</script>

<template>
  <div class="text-center py-20">
    <template v-if="isRefreshing">
      <svg class="w-16 h-16 mx-auto text-cyan-500 mb-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
      </svg>
      <p class="text-slate-300 font-medium mb-2">{{ t('assets.syncInProgress') }}</p>
      <p class="text-slate-500 text-sm max-w-md mx-auto">
        {{ t('assets.syncDescription') }}
      </p>
    </template>
    <template v-else>
      <svg class="w-16 h-16 mx-auto text-slate-500 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
      </svg>
      <p class="text-slate-500 mb-4">{{ t('assets.noAssets') }}</p>
      <button
        @click="$emit('refresh')"
        :disabled="refreshDisabled"
        class="text-cyan-400 hover:underline text-sm"
      >
        {{ t('assets.refreshFromEve') }}
      </button>
    </template>
  </div>
</template>
