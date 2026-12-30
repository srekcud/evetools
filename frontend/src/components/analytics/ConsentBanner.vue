<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { useAnalyticsStore } from '@/stores/analytics'

const { t } = useI18n()
const analyticsStore = useAnalyticsStore()
</script>

<template>
  <section
    v-if="analyticsStore.needsChoice"
    data-testid="analytics-consent-banner"
    aria-labelledby="analytics-consent-title"
    class="fixed inset-x-3 bottom-3 z-40 mx-auto flex max-w-3xl flex-col gap-3 border border-slate-700 bg-slate-900/95 p-4 shadow-lg shadow-black/50 sm:flex-row sm:items-center"
  >
    <div class="min-w-0 flex-1">
      <h2 id="analytics-consent-title" class="font-display text-base font-bold uppercase tracking-wider text-slate-100">{{ t('analytics.consent.title') }}</h2>
      <p class="mt-1 text-xs text-slate-400">
        {{ t('analytics.consent.description') }}
        <RouterLink to="/legal" class="text-cyan-400 underline hover:text-cyan-300">{{ t('analytics.consent.privacyLink') }}</RouterLink>
      </p>
    </div>
    <div class="flex shrink-0 gap-2">
      <button type="button" data-testid="analytics-consent-refuse" class="btn-secondary px-4 py-2 text-sm" @click="analyticsStore.refuse()">{{ t('analytics.consent.refuse') }}</button>
      <button type="button" data-testid="analytics-consent-accept" class="btn-secondary px-4 py-2 text-sm" @click="analyticsStore.accept()">{{ t('analytics.consent.accept') }}</button>
    </div>
  </section>
</template>
