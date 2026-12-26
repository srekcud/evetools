<script setup lang="ts">
import { RouterLink } from 'vue-router'
import { useI18n } from 'vue-i18n'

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
  </footer>
</template>
