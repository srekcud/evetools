<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelSegmented from '@/components/intel/IntelSegmented.vue'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { useIntelReader } from '@/composables/useIntelReader'
import { playAlertSound } from '@/intel/alertSound'
import { companionSources, type SourcesRelay, type SourcesRelayProblem } from '@/intel/companionSources'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { INTEL_MAP_RANGES } from '@/stores/intelMap'
import { useIntelRelayStore } from '@/stores/intelRelay'

withDefaults(defineProps<{ notice?: string | null }>(), { notice: null })

const RELAY_KEY: Record<SourcesRelay, string> = {
  both: 'relayBoth',
  receive: 'relayReceive',
  share: 'relayShare',
  off: 'relayOff',
}
const RELAY_PROBLEM_KEY: Record<SourcesRelayProblem, string> = { load: 'relayLoad', send: 'relaySend' }

const { t } = useI18n()
const companion = useIntelCompanionStore()
const { alertSettings, soundMutedForSession } = useIntelAlertSettings()
const { state, errorCause, chosenChannels } = useIntelReader()
const { settings, shareState, loadError, sendError } = storeToRefs(useIntelRelayStore())

const sources = computed(() => companionSources({
  readerState: state.value,
  channelCount: chosenChannels.value.length,
  relaySettings: settings.value,
  shareState: shareState.value,
  loadError: loadError.value,
}))
const readingText = computed(() => (sources.value.reading === 'channels'
  ? t('intelCompanion.sources.channels', { count: sources.value.channelCount }, sources.value.channelCount)
  : t(`intelCompanion.sources.${sources.value.reading}`)))
const relayText = computed(() => t(`intelCompanion.sources.${sources.value.relayProblem === null ? RELAY_KEY[sources.value.relay] : RELAY_PROBLEM_KEY[sources.value.relayProblem]}`))
const sourcesText = computed(() => `${readingText.value} · ${relayText.value}`)
const sourcesCause = computed(() => {
  const causes = [
    sources.value.reading === 'error' ? errorCause.value : null,
    sources.value.relayProblem === 'load' ? loadError.value : null,
    sources.value.relayProblem === 'send' ? sendError.value : null,
  ].filter((cause): cause is string => cause !== null)
  return causes.length === 0 ? '' : ` (${causes.join(' ; ')})`
})
const sourcesTitle = computed(() => t('intelCompanion.sources.title', { state: `${sourcesText.value}${sourcesCause.value}` }))

const rangeOptions = INTEL_MAP_RANGES.map(value => ({ value, label: String(value) }))
const thresholdText = computed(() => t('intel.alerts.withinJumps', { count: alertSettings.value.soundThresholdJumps }, alertSettings.value.soundThresholdJumps))

function playTestSound(): void {
  void playAlertSound(alertSettings.value.soundVolume)
}
</script>

<template>
  <footer class="flex flex-shrink-0 flex-col gap-y-1 border-t border-slate-800 bg-slate-950 px-3 py-1.5 text-xs text-slate-400" data-testid="intel-companion-footer">
    <p v-if="notice !== null" class="flex min-w-0 items-center gap-1.5 text-amber-200" role="status" :title="notice" data-testid="intel-companion-notice">
      <span class="h-1.5 w-1.5 flex-shrink-0 rounded-full bg-amber-400" aria-hidden="true" />
      <span class="min-w-0 truncate">{{ notice }}</span>
    </p>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
      <p
        class="flex min-w-0 items-center gap-1.5"
        :class="sources.hasProblem ? 'text-amber-200' : 'text-emerald-300'"
        :title="sourcesTitle"
        data-testid="intel-companion-sources"
        :data-problem="sources.hasProblem"
      >
        <span class="h-1.5 w-1.5 flex-shrink-0 rounded-full" :class="sources.hasProblem ? 'bg-amber-400' : 'bg-emerald-400'" aria-hidden="true" />
        <span class="min-w-0 truncate">{{ sourcesText }}</span>
      </p>
      <div class="ml-auto flex flex-wrap items-center gap-x-3 gap-y-1">
        <IntelSegmented v-model="companion.rangeJumps" :options="rangeOptions" :aria-label="t('intel.map.range')" />
        <span v-if="alertSettings.soundEnabled" class="font-mono" :title="t('intel.alerts.soundThreshold')" data-testid="intel-companion-threshold">{{ thresholdText }}</span>
        <span v-else class="italic" data-testid="intel-companion-sound-off">{{ t('intelCompanion.alerts.soundOff') }}</span>
        <span v-if="alertSettings.soundEnabled" class="ml-auto flex items-center gap-2">
          <button
            type="button"
            class="border border-slate-700 px-1.5 py-px font-display text-xs uppercase tracking-wider text-slate-300 hover:bg-slate-800"
            :title="t('intelCompanion.alerts.testTitle')"
            data-testid="intel-companion-test-sound"
            @click="playTestSound"
          >{{ t('intelCompanion.alerts.test') }}</button>
          <button
            type="button"
            class="border px-1.5 py-px font-display text-xs uppercase tracking-wider"
            :class="soundMutedForSession ? 'border-amber-400/60 text-amber-300' : 'border-slate-700 text-slate-300 hover:bg-slate-800'"
            :aria-pressed="soundMutedForSession"
            :title="t('intelCompanion.alerts.muteTitle')"
            data-testid="intel-companion-mute"
            @click="soundMutedForSession = !soundMutedForSession"
          >{{ soundMutedForSession ? t('intelCompanion.alerts.muted') : t('intelCompanion.alerts.mute') }}</button>
        </span>
      </div>
    </div>
  </footer>
</template>
