<script setup lang="ts">
import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelPilotCardActions from '@/components/intel/IntelPilotCardActions.vue'
import IntelPilotCardBody from '@/components/intel/IntelPilotCardBody.vue'
import type { PilotCard, PilotSummary } from '@/intel/pilotDanger'
import type { PilotPosition } from '@/intel/pilotNavigation'
import type { PilotRow } from '@/intel/pilotRows'

withDefaults(defineProps<{
  row: PilotRow
  position: PilotPosition
  nowMs: number
  summary?: PilotSummary | null
  card?: PilotCard | null
  cardError?: string | null
  retryAfterSeconds?: number | null
}>(), { summary: null, card: null, cardError: null, retryAfterSeconds: null })

const emit = defineEmits<{ close: []; next: [] }>()

const { t } = useI18n()
const backButton = ref<HTMLButtonElement | null>(null)
let opener: HTMLElement | null = null

function closeOnEscape(event: KeyboardEvent): void {
  if (event.key === 'Escape') emit('close')
}

onMounted(() => {
  opener = document.activeElement instanceof HTMLElement ? document.activeElement : null
  backButton.value?.focus()
  document.addEventListener('keydown', closeOnEscape)
})

onBeforeUnmount(() => {
  document.removeEventListener('keydown', closeOnEscape)
  const returnTo = opener
  void nextTick(() => {
    if (returnTo !== null && returnTo.isConnected) returnTo.focus()
  })
})
</script>

<template>
  <section
    class="mt-2 border-y border-cyan-400/30 bg-slate-950/95"
    :aria-label="t('intelCompanion.pilots.panelLabel', { name: row.name })"
    data-testid="intel-companion-pilot-panel"
  >
    <header class="flex items-center gap-2 border-b border-slate-800 px-3 py-2">
      <button ref="backButton" type="button" class="font-display text-xs font-bold uppercase tracking-[0.08em] text-cyan-400 hover:text-cyan-300" data-testid="intel-companion-pilot-back" @click="emit('close')">← {{ t('intelCompanion.pilots.backToReports') }}</button>
      <span class="ml-auto font-mono text-xs text-slate-400" data-testid="intel-companion-pilot-position">{{ t('intelCompanion.pilots.position', { index: position.index, total: position.total }) }}</span>
      <button v-if="position.total > 1" type="button" class="font-display text-sm font-bold text-cyan-400 hover:text-cyan-300" :aria-label="t('intelCompanion.pilots.next')" data-testid="intel-companion-pilot-next" @click="emit('next')">›</button>
    </header>
    <div class="px-3 py-2.5">
      <IntelPilotCardBody panel :row="row" :now-ms="nowMs" :summary="summary" :card="card" :card-error="cardError" :retry-after-seconds="retryAfterSeconds" />
      <div class="mt-3 flex items-center gap-1.5">
        <IntelPilotCardActions :row="row" :card="card" />
      </div>
    </div>
  </section>
</template>
