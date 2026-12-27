<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'
import GitHubMark from '@/components/common/GitHubMark.vue'
import { REPOSITORY_URL } from '@/constants/projectLinks'

const { t } = useI18n()
</script>

<template>
  <footer class="text-center text-xs text-slate-500 py-4">
    <span>{{ t('legal.footerNotice') }}</span>
    <span class="mx-1">|</span>
    <RouterLink to="/legal#legal-notice" class="hover:text-slate-400 transition-colors">{{ t('legal.sections.legalNotice') }}</RouterLink>
    <span class="mx-1">&middot;</span>
    <RouterLink to="/legal#privacy-policy" class="hover:text-slate-400 transition-colors">{{ t('legal.sections.privacyPolicy') }}</RouterLink>
    <span class="mx-1">&middot;</span>
    <RouterLink to="/legal#ccp-disclaimer" class="hover:text-slate-400 transition-colors">{{ t('legal.sections.ccpDisclaimer') }}</RouterLink>
    <span class="mx-1">&middot;</span>
    <a :href="REPOSITORY_URL" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1 hover:text-slate-400 transition-colors"><GitHubMark class="w-3 h-3" />{{ t('legal.openSource') }}</a>
  </footer>
</template>
