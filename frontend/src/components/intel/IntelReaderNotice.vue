<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BUTTON_ACCENT_CLASS } from '@/components/intel/intelStyles'
import { useIntelReader } from '@/composables/useIntelReader'

const { t } = useI18n()
const { supported, state, errorCause, resume } = useIntelReader()

const message = computed(() => {
  if (!supported) return t('intel.chatLogs.unsupported')
  if (state.value === 'needs-permission') return t('intel.chatLogs.permissionNeeded')
  if (state.value === 'error') return t('intel.chatLogs.error', { cause: errorCause.value === null ? t('intel.unknown') : errorCause.value })
  return null
})
</script>

<template>
  <div v-if="message !== null" role="status" class="mb-3.5 flex flex-wrap items-center gap-3 rounded-lg border border-amber-400/25 bg-amber-400/5 px-3.5 py-2.5 text-[12.5px] leading-snug text-amber-200">
    <p class="min-w-0 flex-1">{{ message }}</p>
    <button v-if="state === 'needs-permission'" type="button" :class="BUTTON_ACCENT_CLASS" @click="resume">{{ t('intel.chatLogs.resume') }}</button>
  </div>
</template>
