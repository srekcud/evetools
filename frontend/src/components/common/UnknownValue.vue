<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

const props = defineProps<{
  loading?: boolean
  reason?: string
}>()

const { t } = useI18n()

const readerText = computed(() =>
  props.reason ? t('common.unknownValueWithReason', { reason: props.reason }) : t('common.unknownValue'),
)

const tooltip = computed(() => props.reason ?? t('common.unknownValue'))
</script>

<template>
  <span v-if="loading" aria-busy="true" class="inline-block h-[1em] w-16 align-middle rounded bg-slate-700/60 animate-pulse"></span>
  <span v-else class="inline-flex items-center align-middle" :title="tooltip">
    <span
      aria-hidden="true"
      class="inline-flex h-[1.25em] min-w-[1.25em] items-center justify-center rounded-sm border border-amber-400/80 bg-amber-500/10 px-1 text-[0.85em] font-semibold leading-none text-amber-300"
    >?</span>
    <span class="sr-only">{{ readerText }}</span>
  </span>
</template>
