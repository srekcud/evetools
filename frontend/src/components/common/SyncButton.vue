<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  loading?: boolean
  disabled?: boolean
  label?: string
  title?: string
}>()

const { t } = useI18n()

const text = computed(() => props.label ?? (props.loading ? t('common.actions.syncing') : t('common.actions.sync')))
</script>

<template>
  <button
    type="button"
    data-testid="sync-button"
    :disabled="loading || disabled"
    :title="title"
    class="btn-secondary inline-flex items-center gap-2 px-4 py-2 text-sm"
  >
    <svg :class="['w-4 h-4', loading && 'animate-spin']" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
    </svg>
    {{ text }}
  </button>
</template>
