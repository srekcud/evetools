<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { STANDING_PILL_CLASS, type PilotStanding } from '@/intel/pilotDanger'

const props = defineProps<{
  standing: PilotStanding | null
}>()

const { t } = useI18n()

const state = computed(() => (props.standing === null ? 'unknown' : props.standing.state))
const title = computed(() => {
  if (props.standing === null) return undefined
  if (props.standing.state === 'unknown') return props.standing.reason === null ? undefined : t(`intel.danger.standing.reasons.${props.standing.reason}`)
  return props.standing.source === null ? undefined : t(`intel.danger.standing.sources.${props.standing.source}`)
})
</script>

<template>
  <span class="inline-block rounded px-2 py-0.5 text-xs font-semibold" :class="STANDING_PILL_CLASS[state]" :title="title" data-testid="intel-standing">{{ t(`intel.danger.standing.${state}`) }}</span>
</template>
