<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelSwitch from '@/components/intel/IntelSwitch.vue'
import { useIntelReader } from '@/composables/useIntelReader'
import { RELAYED_REPORT_LIFETIME_MS } from '@/intel/relay'
import { useIntelRelayStore } from '@/stores/intelRelay'

const MS_PER_MINUTE = 60_000

const { t } = useI18n()
const relay = useIntelRelayStore()
const { supported } = useIntelReader()

const canShare = computed(() => supported && 'showDirectoryPicker' in window)
const lifetimeMinutes = RELAYED_REPORT_LIFETIME_MS / MS_PER_MINUTE
</script>

<template>
  <IntelCard :title="t('intel.relay.title')">
    <div class="flex flex-col gap-1 p-3.5 text-[13.5px] text-slate-300">
      <div class="flex items-center justify-between gap-3 py-1.5">
        <div class="min-w-0">
          <p>{{ t('intel.relay.share') }}</p>
          <small class="block text-xs text-slate-500">{{ t('intel.relay.shareHint') }}</small>
          <small v-if="!canShare" class="block text-xs text-amber-300">{{ t('intel.relay.unsupported') }}</small>
        </div>
        <IntelSwitch v-model="relay.settings.share" :label="t('intel.relay.share')" :disabled="!canShare" />
      </div>
      <p v-if="relay.shareState === 'error' && relay.sendError !== null" role="alert" class="text-xs text-red-400">{{ t('intel.relay.sendError', { cause: relay.sendError }) }}</p>
      <div class="flex items-center justify-between gap-3 py-1.5">
        <div class="min-w-0">
          <p>{{ t('intel.relay.receive') }}</p>
          <small class="block text-xs text-slate-500">{{ t('intel.relay.receiveHint') }}</small>
        </div>
        <IntelSwitch v-model="relay.settings.receive" :label="t('intel.relay.receive')" />
      </div>
      <p v-if="relay.loadError !== null" role="alert" class="text-xs text-red-400">{{ t('intel.relay.loadError', { cause: relay.loadError }) }}</p>
      <p class="py-1.5 text-xs text-slate-400">{{ t('intel.relay.lifetime', { minutes: lifetimeMinutes }) }}</p>
      <p class="rounded-md border border-amber-400/25 bg-amber-400/5 px-3 py-2.5 text-[12.5px] leading-snug text-amber-200">{{ t('intel.relay.privacy') }}</p>
    </div>
  </IntelCard>
</template>
