<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { BUTTON_ACCENT_CLASS } from '@/components/intel/intelStyles'

export type IntelCompanionFolderReason = 'unsupported' | 'none' | 'permission' | 'error'

const props = defineProps<{
  reason: IntelCompanionFolderReason
  cause: string | null
}>()

const emit = defineEmits<{ 'open-sources': [] }>()

const { t } = useI18n()

const message = computed(() => {
  if (props.reason === 'unsupported') return t('intel.chatLogs.unsupported')
  if (props.reason === 'permission') return t('intel.chatLogs.permissionNeeded')
  if (props.reason === 'error') return t('intel.chatLogs.error', { cause: props.cause === null ? t('intel.unknown') : props.cause })
  return t('intelCompanion.folder.none')
})
</script>

<template>
  <div role="status" class="mx-3 mt-2 flex-shrink-0 border-l-2 border-amber-400 bg-amber-400/5 px-2 py-1.5 text-xs leading-snug text-amber-200" data-testid="intel-companion-folder">
    <p>{{ message }}</p>
    <template v-if="reason !== 'unsupported'">
      <p class="mt-1 text-slate-400">{{ t('intelCompanion.folder.mainWindow') }}</p>
      <button type="button" :class="[BUTTON_ACCENT_CLASS, 'mt-1.5 !px-2 !py-0.5 !text-[11.5px]']" data-testid="intel-companion-open-sources" @click="emit('open-sources')">{{ t('intelCompanion.folder.choose') }}</button>
    </template>
  </div>
</template>
