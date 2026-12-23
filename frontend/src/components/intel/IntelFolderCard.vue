<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelCard from '@/components/intel/IntelCard.vue'
import IntelChannelList from '@/components/intel/IntelChannelList.vue'
import IntelPreviewLines from '@/components/intel/IntelPreviewLines.vue'
import { BUTTON_ACCENT_CLASS, BUTTON_DEFAULT_CLASS, LABEL_CLASS } from '@/components/intel/intelStyles'
import { useIntelReader } from '@/composables/useIntelReader'
import { useNow } from '@/composables/useNow'

const { t } = useI18n()
const now = useNow()
const reader = useIntelReader()
const { supported, state, errorCause, folderName, channels, chosenChannels, preview } = reader

const hasFolder = computed(() => folderName.value !== null)
const canStop = computed(() => state.value === 'reading')
</script>

<template>
  <IntelCard :title="t('intel.sources.folder.title')">
    <template #actions>
      <span v-if="state === 'reading'" class="flex items-center gap-2 text-[13px] text-emerald-400">
        <i class="h-2 w-2 rounded-full bg-emerald-400 shadow-[0_0_6px_theme(colors.emerald.400)]"></i>{{ t('intel.chatLogs.reading') }}
      </span>
      <span v-else-if="state === 'stopped'" class="text-[13px] text-slate-400">{{ t('intel.chatLogs.stopped') }}</span>
    </template>
    <div class="flex flex-col gap-3 p-3.5">
      <p v-if="!supported" role="status" class="rounded-md border border-amber-400/25 bg-amber-400/5 px-3 py-2.5 text-[12.5px] leading-snug text-amber-200">{{ t('intel.chatLogs.unsupported') }}</p>
      <template v-else>
        <div>
          <p :class="[LABEL_CLASS, 'mb-1.5']">{{ t('intel.sources.folder.label') }}</p>
          <p class="break-all rounded-md border border-slate-800 bg-slate-950 px-2.5 py-2 font-mono text-xs" :class="hasFolder ? 'text-slate-300' : 'text-slate-500'">
            {{ hasFolder ? folderName : t('intel.sources.folder.none') }}
          </p>
          <div class="mt-2 flex flex-wrap gap-2">
            <button type="button" :class="BUTTON_ACCENT_CLASS" @click="reader.chooseFolder">{{ hasFolder ? t('intel.sources.folder.change') : t('intel.chatLogs.chooseFolder') }}</button>
            <button v-if="state === 'needs-permission'" type="button" :class="BUTTON_DEFAULT_CLASS" @click="reader.resume">{{ t('intel.chatLogs.resume') }}</button>
            <button v-if="canStop" type="button" :class="BUTTON_DEFAULT_CLASS" @click="reader.stop">{{ t('intel.chatLogs.stop') }}</button>
          </div>
          <p v-if="state === 'needs-permission'" role="status" class="mt-2 text-[12.5px] text-amber-300">{{ t('intel.chatLogs.permissionNeeded') }}</p>
          <p v-if="state === 'error'" role="alert" class="mt-2 text-[12.5px] text-red-400">{{ t('intel.chatLogs.error', { cause: errorCause === null ? t('intel.unknown') : errorCause }) }}</p>
        </div>
        <IntelChannelList :channels="channels" :chosen-channels="chosenChannels" :now-ms="now" @toggle="reader.setChannelChosen" />
        <IntelPreviewLines :lines="preview" />
        <p class="rounded-md border border-amber-400/25 bg-amber-400/5 px-3 py-2.5 text-[12.5px] leading-snug text-amber-200">{{ t('intel.sources.folder.privacy') }}</p>
      </template>
    </div>
  </IntelCard>
</template>
