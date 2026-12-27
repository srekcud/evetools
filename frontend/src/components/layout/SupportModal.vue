<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseModal from '@/components/common/BaseModal.vue'
import GitHubMark from '@/components/common/GitHubMark.vue'
import { useCopyFeedback } from '@/composables/useCopyFeedback'
import { useOpenAuthorInfo } from '@/composables/useOpenAuthorInfo'
import { NEW_ISSUE_URL, REPOSITORY_URL, SUPPORT_CHARACTER_NAME } from '@/constants/projectLinks'

defineProps<{ show: boolean }>()
const emit = defineEmits<{ close: [] }>()

const { t } = useI18n()
const { copied, failed, copy } = useCopyFeedback()
const { outcome, isOpening, openAuthorInfo } = useOpenAuthorInfo()

const ACTION_CLASS = 'text-sm px-3 py-1.5 rounded-md border border-slate-700 text-slate-300 hover:border-cyan-500/50 hover:text-slate-50 transition-colors disabled:opacity-50'

const status = computed((): { text: string, class: string } | null => {
  if (failed.value) return { text: t('common.clipboard.copyFailed'), class: 'text-red-300' }
  if (copied.value) return { text: t('support.nameCopied'), class: 'text-emerald-300' }
  if (outcome.value === 'error') return { text: t('openWindow.error'), class: 'text-red-300' }
  if (outcome.value === 'success') return { text: t('openWindow.success'), class: 'text-emerald-300' }
  return null
})
</script>

<template>
  <BaseModal
    :show="show"
    :title="t('support.button')"
    panel-class="border-cyan-500/30 shadow-cyan-500/10 max-w-xl max-h-[80vh] flex flex-col"
    @close="emit('close')"
  >
    <template #title="{ titleId }">
      <div class="flex items-center justify-between px-6 py-4 border-b border-slate-800">
        <h3 :id="titleId" class="text-lg font-semibold text-slate-100">{{ t('support.button') }}</h3>
        <button
          type="button"
          data-modal-close
          class="p-1 hover:bg-slate-800 rounded-lg transition-colors"
          :aria-label="t('common.actions.close')"
          @click="emit('close')"
        >
          <svg aria-hidden="true" class="w-5 h-5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
          </svg>
        </button>
      </div>
    </template>

    <div class="flex-1 overflow-y-auto p-6 space-y-4">
      <p class="text-sm text-slate-300">{{ t('support.intro') }}</p>

      <div class="rounded-lg border border-slate-700 bg-slate-950/60 p-4 flex items-start gap-3">
        <div class="hud-hex w-10 h-10 shrink-0 bg-linear-to-br from-cyan-300 to-blue-600 grid place-items-center text-slate-950 font-display font-bold" aria-hidden="true">ISK</div>
        <div class="min-w-0 flex-1">
          <h4 class="font-display font-bold text-lg text-slate-100 leading-tight">{{ t('support.iskTitle') }}</h4>
          <p class="text-sm text-slate-400 mt-0.5">{{ t('support.iskText') }}</p>
          <div class="mt-3 flex flex-wrap items-center gap-2">
            <span class="font-mono text-sm text-slate-100 bg-slate-800 border border-slate-700 rounded-sm px-2 py-1">{{ SUPPORT_CHARACTER_NAME }}</span>
            <button type="button" :class="ACTION_CLASS" @click="copy(SUPPORT_CHARACTER_NAME)">{{ t('support.copyName') }}</button>
            <button type="button" :class="ACTION_CLASS" :disabled="isOpening" @click="openAuthorInfo">{{ t('support.openInGame') }}</button>
          </div>
          <p role="status" class="empty:hidden mt-2 text-sm" :class="status?.class">{{ status?.text }}</p>
        </div>
      </div>

      <div class="rounded-lg border border-slate-700 bg-slate-950/60 p-4 flex items-start gap-3">
        <div class="hud-hex w-10 h-10 shrink-0 bg-slate-800 grid place-items-center text-slate-200" aria-hidden="true">
          <GitHubMark class="w-5 h-5" />
        </div>
        <div class="min-w-0 flex-1">
          <h4 class="font-display font-bold text-lg text-slate-100 leading-tight">{{ t('support.githubTitle') }}</h4>
          <p class="text-sm text-slate-400 mt-0.5">{{ t('support.githubText') }}</p>
          <div class="mt-3 flex flex-wrap gap-2">
            <a :href="NEW_ISSUE_URL" target="_blank" rel="noopener noreferrer" :class="ACTION_CLASS">{{ t('support.reportIssue') }}</a>
            <a :href="REPOSITORY_URL" target="_blank" rel="noopener noreferrer" :class="ACTION_CLASS">{{ t('support.viewSource') }}</a>
          </div>
        </div>
      </div>
    </div>

    <template #footer>
      <button type="button" class="px-4 py-2 btn-primary text-sm transition-colors" @click="emit('close')">
        {{ t('common.actions.close') }}
      </button>
    </template>
  </BaseModal>
</template>
