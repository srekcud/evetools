<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelSwitch from '@/components/intel/IntelSwitch.vue'
import { BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS, FIELD_CLASS } from '@/components/intel/intelStyles'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { ALERT_THRESHOLD_OPTIONS } from '@/intel/alertSettings'
import { playAlertSound } from '@/intel/alertSound'

const { t } = useI18n()
const { alertSettings } = useIntelAlertSettings()
const notificationsBlocked = ref(typeof Notification !== 'undefined' && Notification.permission === 'denied')
const notificationsUnsupported = typeof Notification === 'undefined'

async function toggleNotifications(enabled: boolean): Promise<void> {
  if (!enabled) {
    alertSettings.value.notificationEnabled = false
    return
  }
  if (notificationsUnsupported) return
  const permission = await Notification.requestPermission()
  notificationsBlocked.value = permission === 'denied'
  alertSettings.value.notificationEnabled = permission === 'granted'
}

function onThresholdChange(field: 'soundThresholdJumps' | 'notificationThresholdJumps', event: Event): void {
  alertSettings.value[field] = Number((event.target as HTMLSelectElement).value)
}

const PERCENT = 100
const volumePercent = computed(() => Math.round(alertSettings.value.soundVolume * PERCENT))

function onVolumeInput(event: Event): void {
  alertSettings.value.soundVolume = Number((event.target as HTMLInputElement).value) / PERCENT
}

function playTestSound(): void {
  void playAlertSound(alertSettings.value.soundVolume)
}
</script>

<template>
  <IntelCard :title="t('intel.alerts.title')">
    <div class="flex flex-col gap-1 p-3.5 text-[13.5px] text-slate-300">
      <div class="flex items-center justify-between gap-3 py-1.5">
        <div class="min-w-0">
          <p>{{ t('intel.alerts.sound') }}</p>
          <small class="block text-xs text-slate-500">{{ t('intel.alerts.soundHint') }}</small>
        </div>
        <select :aria-label="t('intel.alerts.soundThreshold')" :value="alertSettings.soundThresholdJumps" :class="FIELD_CLASS" @change="onThresholdChange('soundThresholdJumps', $event)">
          <option v-for="jumps in ALERT_THRESHOLD_OPTIONS" :key="jumps" :value="jumps">{{ t('intel.alerts.withinJumps', { count: jumps }, jumps) }}</option>
        </select>
        <IntelSwitch v-model="alertSettings.soundEnabled" :label="t('intel.alerts.sound')" />
      </div>
      <div class="flex items-center justify-between gap-3 py-1.5">
        <div class="min-w-0">
          <p>{{ t('intel.alerts.volume') }}</p>
          <small class="block text-xs text-slate-500">{{ t('intel.alerts.volumeHint') }}</small>
        </div>
        <input
          type="range"
          min="0"
          max="100"
          step="5"
          class="w-28 accent-cyan-500"
          :value="volumePercent"
          :aria-label="t('intel.alerts.volume')"
          data-testid="intel-alerts-volume"
          @input="onVolumeInput"
        />
        <span class="w-10 text-right font-mono text-xs text-slate-400">{{ volumePercent }} %</span>
        <button type="button" :class="[BUTTON_DEFAULT_CLASS, BUTTON_SMALL_CLASS]" data-testid="intel-alerts-test-sound" @click="playTestSound">{{ t('intel.alerts.testSound') }}</button>
      </div>
      <div class="flex items-center justify-between gap-3 py-1.5">
        <div class="min-w-0">
          <p>{{ t('intel.alerts.notification') }}</p>
          <small class="block text-xs text-slate-500">{{ t('intel.alerts.notificationHint') }}</small>
          <small v-if="notificationsUnsupported" class="block text-xs text-amber-300">{{ t('intel.alerts.notificationUnsupported') }}</small>
          <small v-else-if="notificationsBlocked" class="block text-xs text-amber-300">{{ t('intel.alerts.notificationBlocked') }}</small>
        </div>
        <select :aria-label="t('intel.alerts.notificationThreshold')" :value="alertSettings.notificationThresholdJumps" :class="FIELD_CLASS" @change="onThresholdChange('notificationThresholdJumps', $event)">
          <option v-for="jumps in ALERT_THRESHOLD_OPTIONS" :key="jumps" :value="jumps">{{ t('intel.alerts.withinJumps', { count: jumps }, jumps) }}</option>
        </select>
        <IntelSwitch :model-value="alertSettings.notificationEnabled" :label="t('intel.alerts.notification')" :disabled="notificationsUnsupported" @update:model-value="toggleNotifications" />
      </div>
      <div class="flex items-center justify-between gap-3 py-1.5">
        <div class="min-w-0">
          <p>{{ t('intel.alerts.countBridges') }}</p>
          <small class="block text-xs text-slate-500">{{ t('intel.alerts.countBridgesHint') }}</small>
        </div>
        <IntelSwitch v-model="alertSettings.countBridges" :label="t('intel.alerts.countBridges')" />
      </div>
    </div>
  </IntelCard>
</template>
