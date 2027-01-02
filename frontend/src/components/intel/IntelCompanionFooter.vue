<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelSegmented from '@/components/intel/IntelSegmented.vue'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { playAlertSound } from '@/intel/alertSound'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { INTEL_MAP_RANGES } from '@/stores/intelMap'

const { t } = useI18n()
const companion = useIntelCompanionStore()
const { alertSettings, soundMutedForSession } = useIntelAlertSettings()

const rangeOptions = INTEL_MAP_RANGES.map(value => ({ value, label: String(value) }))
const thresholdText = computed(() => t('intel.alerts.withinJumps', { count: alertSettings.value.soundThresholdJumps }, alertSettings.value.soundThresholdJumps))

function playTestSound(): void {
  void playAlertSound(alertSettings.value.soundVolume)
}
</script>

<template>
  <footer class="flex flex-shrink-0 flex-wrap items-center gap-x-3 gap-y-1 border-t border-slate-800 bg-slate-950 px-3 py-1.5 text-xs text-slate-400" data-testid="intel-companion-footer">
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
  </footer>
</template>
