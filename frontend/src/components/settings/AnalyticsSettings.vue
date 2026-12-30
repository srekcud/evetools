<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useAnalyticsStore } from '@/stores/analytics'

const { t } = useI18n()
const analyticsStore = useAnalyticsStore()

function changeConsent(event: Event): void {
  if ((event.target as HTMLInputElement).checked) analyticsStore.accept()
  else analyticsStore.refuse()
}
</script>

<template>
  <section v-if="analyticsStore.isAvailable" data-testid="analytics-settings" class="border border-slate-700 bg-slate-900/60 p-4">
    <h3 class="font-display text-base font-bold uppercase tracking-wider text-slate-100">{{ t('analytics.settings.title') }}</h3>
    <p class="mb-3 mt-1 text-xs text-slate-400">{{ t('analytics.settings.description') }}</p>
    <label class="flex cursor-pointer items-start gap-3 border border-slate-700 px-3 py-2 hover:border-slate-500">
      <input
        type="checkbox"
        class="mt-1 accent-cyan-400"
        data-testid="analytics-consent-toggle"
        :checked="analyticsStore.consent === 'granted'"
        @change="changeConsent"
      />
      <span class="min-w-0">
        <span class="block text-sm text-slate-100">{{ t('analytics.settings.allow') }}</span>
        <span class="block text-xs text-slate-400">{{ t('analytics.settings.allowHint') }}</span>
      </span>
    </label>
  </section>
</template>
