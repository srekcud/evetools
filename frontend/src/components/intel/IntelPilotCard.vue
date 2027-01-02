<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelPilotCardActions from '@/components/intel/IntelPilotCardActions.vue'
import IntelPilotCardBody from '@/components/intel/IntelPilotCardBody.vue'
import { BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS } from '@/components/intel/intelStyles'
import type { PilotCard, PilotSummary } from '@/intel/pilotDanger'
import type { PilotRow } from '@/intel/pilotRows'

withDefaults(defineProps<{
  row: PilotRow | null
  nowMs: number
  summary?: PilotSummary | null
  card?: PilotCard | null
  cardError?: string | null
  retryAfterSeconds?: number | null
  closable?: boolean
}>(), { summary: null, card: null, cardError: null, retryAfterSeconds: null, closable: false })

const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
</script>

<template>
  <IntelCard :title="t('intel.pilots.card.title')">
    <template v-if="row !== null && row.characterId !== null" #actions>
      <IntelPilotCardActions :row="row" :card="card" />
      <button v-if="closable" type="button" :class="[BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS]" @click="emit('close')">{{ t('common.actions.close') }}</button>
    </template>
    <p v-if="row === null" class="px-3.5 py-6 text-[13px] text-slate-400">{{ t('intel.pilots.card.pick') }}</p>
    <IntelPilotCardBody v-else :row="row" :now-ms="nowMs" :summary="summary" :card="card" :card-error="cardError" :retry-after-seconds="retryAfterSeconds" />
  </IntelCard>
</template>
