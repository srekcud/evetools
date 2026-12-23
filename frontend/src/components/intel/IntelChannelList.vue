<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import IntelSwitch from '@/components/intel/IntelSwitch.vue'
import { LABEL_CLASS } from '@/components/intel/intelStyles'
import type { ChatChannel } from '@/intel/chatLogWatcher'
import { LOCAL_CHANNEL_NAME } from '@/intel/chatLogWatcher'
import { formatReportAge, reportAgeSeconds } from '@/intel/reportAge'

const props = defineProps<{
  channels: ChatChannel[]
  chosenChannels: string[]
  nowMs: number
}>()

const emit = defineEmits<{
  toggle: [name: string, chosen: boolean]
}>()

const { t } = useI18n()

function isChosen(name: string): boolean {
  return name !== LOCAL_CHANNEL_NAME && props.chosenChannels.includes(name)
}

function lastLineOf(channel: ChatChannel): string {
  const age = formatReportAge(reportAgeSeconds(channel.lastModified, props.nowMs))
  return age === null ? t('intel.unknown') : t('intel.sources.lastLine', { age })
}
</script>

<template>
  <div>
    <p :class="[LABEL_CLASS, 'mb-1.5']">{{ t('intel.sources.channels') }}</p>
    <p v-if="channels.length === 0" class="text-[13px] text-slate-400">{{ t('intel.sources.noChannels') }}</p>
    <ul v-else>
      <li v-for="channel in channels" :key="channel.name" class="grid grid-cols-[auto_1fr_auto_auto] items-center gap-3 border-b border-slate-800/50 py-2">
        <IntelSwitch
          :model-value="isChosen(channel.name)"
          :label="t('intel.sources.readChannel', { name: channel.name })"
          :disabled="channel.name === LOCAL_CHANNEL_NAME"
          @update:model-value="emit('toggle', channel.name, $event)"
        />
        <div class="min-w-0">
          <p class="truncate font-display text-sm font-semibold text-slate-100" :title="channel.name">{{ channel.name }}</p>
          <p class="truncate font-mono text-[11.5px] text-slate-400">{{ lastLineOf(channel) }}</p>
        </div>
        <span class="font-mono text-xs text-slate-400">{{ t('intel.sources.lines', { count: channel.linesRead }, channel.linesRead) }}</span>
        <span class="text-xs text-slate-400">{{ isChosen(channel.name) ? t('intel.sources.intel') : t('intel.sources.ignored') }}</span>
      </li>
    </ul>
  </div>
</template>
