<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { dangerBarClass, dangerLevelClass, readyDanger, type DangerReading } from '@/intel/pilotDanger'

const props = withDefaults(defineProps<{
  danger: DangerReading | null
  retryAfterSeconds?: number | null
  meter?: boolean
  level?: boolean
  large?: boolean
}>(), { retryAfterSeconds: null, meter: false, level: false, large: false })

const { t } = useI18n()

const ready = computed(() => (props.danger === null ? null : readyDanger(props.danger)))
const textClass = computed(() => (props.danger === null ? 'text-slate-500' : dangerLevelClass(props.danger)))
const barClass = computed(() => (props.danger === null ? 'bg-slate-500' : dangerBarClass(props.danger)))
const isPending = computed(() => props.danger !== null && props.danger.state === 'pending')
const unavailableTitle = computed(() => {
  if (props.danger === null || props.danger.state !== 'unavailable') return undefined
  return props.retryAfterSeconds === null ? t('intel.danger.unavailableNoDelay') : t('intel.danger.unavailable', { seconds: props.retryAfterSeconds })
})
</script>

<template>
  <span class="inline-flex items-center gap-2 font-mono" :class="textClass" :title="unavailableTitle" data-testid="intel-danger-score">
    <template v-if="ready !== null">
      <span :class="large ? 'text-[34px] leading-none' : 'text-lg leading-none'">{{ ready.score }}</span>
      <span v-if="level" class="font-display text-xs font-bold uppercase tracking-wider">{{ t(`intel.danger.levels.${ready.level}`) }}</span>
      <span v-if="meter" class="relative inline-block h-1 w-14 bg-white/10" aria-hidden="true">
        <i class="absolute inset-y-0 left-0" :class="barClass" :style="{ width: `${ready.score}%` }"></i>
      </span>
    </template>
    <span v-else-if="isPending" class="text-sm">{{ t('intel.danger.pending') }}</span>
    <span v-else class="text-sm">{{ t('intel.unknown') }}</span>
  </span>
</template>
