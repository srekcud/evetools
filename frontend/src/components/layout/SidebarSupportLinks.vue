<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import GitHubMark from '@/components/common/GitHubMark.vue'
import SupportModal from '@/components/layout/SupportModal.vue'
import { NEW_ISSUE_URL, REPOSITORY_URL } from '@/constants/projectLinks'

const { t } = useI18n()
const isSupportOpen = ref(false)

const LINK_CLASS = 'flex items-center gap-1.5 hover:text-cyan-300 transition-colors'
</script>

<template>
  <div class="px-3 pt-4 pb-1 space-y-2.5 border-t border-slate-800 shrink-0">
    <button
      type="button"
      class="w-full flex items-center justify-center gap-2 h-9 rounded-md border border-cyan-500/40 bg-cyan-500/10 text-cyan-300 hover:bg-cyan-500/20 hover:text-cyan-200 font-display font-semibold tracking-wide transition-colors"
      @click="isSupportOpen = true"
    >
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M21 8.25c0-2.485-2.099-4.5-4.688-4.5-1.935 0-3.597 1.126-4.312 2.733-.715-1.607-2.377-2.733-4.313-2.733C5.1 3.75 3 5.765 3 8.25c0 7.22 9 12 9 12s9-4.78 9-12z"/>
      </svg>
      {{ t('support.button') }}
    </button>
    <div class="flex flex-col gap-1.5 px-1 py-1 text-xs font-mono text-slate-400">
      <a :href="REPOSITORY_URL" target="_blank" rel="noopener noreferrer" :class="LINK_CLASS">
        <GitHubMark class="w-3.5 h-3.5 shrink-0" />
        {{ t('support.sourceCode') }}
        <svg class="w-3 h-3 shrink-0 opacity-70" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.5 6H18m0 0v4.5M18 6l-7.5 7.5"/>
        </svg>
      </a>
      <a :href="NEW_ISSUE_URL" target="_blank" rel="noopener noreferrer" :class="LINK_CLASS">
        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3.75m9-.75a9 9 0 11-18 0 9 9 0 0118 0zm-9 3.75h.008v.008H12v-.008z"/>
        </svg>
        {{ t('support.reportIssue') }}
        <svg class="w-3 h-3 shrink-0 opacity-70" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.5 6H18m0 0v4.5M18 6l-7.5 7.5"/>
        </svg>
      </a>
    </div>
    <SupportModal :show="isSupportOpen" @close="isSupportOpen = false" />
  </div>
</template>
