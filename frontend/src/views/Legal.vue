<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { ARTICLE_CLASS } from '@/help/articleClass'
import { renderHelpMarkdown } from '@/help/renderHelpMarkdown'
import { LEGAL_SECTIONS, legalCatalog, type LegalLanguage, type LegalSection } from '@/legal/legalCatalog'
import InfoPageShell from '@/components/layout/InfoPageShell.vue'
import { useAuthStore } from '@/stores/auth'
import { APP_VERSION } from '@/version'

const SECTION_LABEL_KEYS: Record<LegalSection, string> = {
  'legal-notice': 'legal.sections.legalNotice',
  'privacy-policy': 'legal.sections.privacyPolicy',
  'ccp-disclaimer': 'legal.sections.ccpDisclaimer',
}

const { t, locale } = useI18n()
const authStore = useAuthStore()

const signedIn = computed(() => authStore.isAuthenticated)

const renderedSections = computed(() => LEGAL_SECTIONS.map(section => ({
  id: section,
  html: renderHelpMarkdown(legalCatalog[locale.value as LegalLanguage][section]),
})))
</script>

<template>
  <InfoPageShell back-to="/login" :back-label="t('legal.backToApp')">
    <template #header>
      <nav :aria-label="t('legal.sectionsLabel')" class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
        <template v-for="(section, position) in LEGAL_SECTIONS" :key="section">
          <span v-if="position > 0" class="text-slate-500" aria-hidden="true">|</span>
          <a :href="`#${section}`" class="text-slate-400 hover:text-slate-200 transition-colors">{{ t(SECTION_LABEL_KEYS[section]) }}</a>
        </template>
      </nav>
    </template>

    <h1 v-if="!signedIn" class="sr-only">{{ t('legal.title') }}</h1>
    <p class="text-sm text-slate-400 mb-8">{{ t('legal.prevailingVersion') }}</p>

    <section v-for="section in renderedSections" :id="section.id" :key="section.id" class="mb-16 scroll-mt-20">
      <article :class="ARTICLE_CLASS" v-html="section.html" />
    </section>

    <footer class="border-t border-slate-800 py-6 text-center text-xs text-slate-500">
      <p>{{ t('legal.footerVersion', { version: APP_VERSION }) }}</p>
    </footer>
  </InfoPageShell>
</template>
