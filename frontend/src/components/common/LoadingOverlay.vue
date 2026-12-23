<template>
  <div class="relative" :aria-busy="loading ? 'true' : 'false'">
    <div :class="{ 'pointer-events-none select-none': loading }">
      <slot />
    </div>
    <div
      v-if="loading"
      data-testid="loading-overlay"
      class="absolute inset-0 z-20 flex items-start justify-center bg-slate-950/60"
    >
      <div
        role="status"
        class="sticky top-[35vh] mt-16 flex items-center gap-2.5 rounded-md border border-cyan-500/30 bg-slate-900/90 px-4 py-2.5 shadow-lg shadow-slate-950/50"
      >
        <LoadingSpinner size="md+" class="text-cyan-400 motion-reduce:animate-none" />
        <span class="font-display text-xs font-semibold uppercase tracking-[0.14em] text-cyan-300">{{ label ?? t('common.loadingOverlay.label') }}</span>
      </div>
    </div>
  </div>
</template>

<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'

defineProps<{
  loading: boolean
  label?: string
}>()

const { t } = useI18n()
</script>
