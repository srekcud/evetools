<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useFormatters } from '@/composables/useFormatters'
import UnknownValue from '@/components/common/UnknownValue.vue'
import { formatExpiryThreshold } from '@/composables/usePlanetaryTimers'

const { t } = useI18n()
const { formatIsk } = useFormatters()

defineProps<{
  activeExtractors: number | null
  expiredExtractors: number | null
  totalExtractors: number | null
  expiringExtractors: number | null
  thresholdMinutes: number | null
  estimatedDailyIsk: number
}>()
</script>

<template>
  <div
    data-testid="pi-stats-line"
    role="group"
    :aria-label="t('pi.stats.label')"
    class="flex flex-wrap items-baseline gap-x-8 gap-y-2 border-y border-slate-800 py-2"
  >
    <div data-testid="pi-stat-active-extractors" class="flex items-baseline gap-2">
      <span class="font-display text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ t('pi.kpi.activeExtractors') }}</span>
      <span class="font-mono-tech text-lg text-emerald-400">
        <UnknownValue v-if="activeExtractors === null" />
        <template v-else>{{ activeExtractors }}</template>
      </span>
      <span class="text-xs text-slate-400">
        <UnknownValue v-if="totalExtractors === null" />
        <template v-else>{{ t('pi.kpi.totalExtractors', { count: totalExtractors }) }}</template>
      </span>
    </div>

    <div data-testid="pi-stat-expired-extractors" class="flex items-baseline gap-2">
      <span class="font-display text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ t('pi.stats.expired') }}</span>
      <span class="font-mono-tech text-lg" :class="expiredExtractors !== null && expiredExtractors > 0 ? 'text-red-400' : 'text-slate-100'">
        <UnknownValue v-if="expiredExtractors === null" />
        <template v-else>{{ expiredExtractors }}</template>
      </span>
    </div>

    <div data-testid="pi-stat-expiring" class="flex items-baseline gap-2">
      <span class="font-display text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ t('pi.kpi.expiringSoon') }}</span>
      <span class="font-mono-tech text-lg text-amber-400">
        <UnknownValue v-if="expiringExtractors === null" />
        <template v-else>{{ expiringExtractors }}</template>
      </span>
      <span class="text-xs text-slate-400">
        <UnknownValue v-if="thresholdMinutes === null" />
        <template v-else>{{ t('pi.kpi.inNextWindow', { window: formatExpiryThreshold(thresholdMinutes) }) }}</template>
      </span>
    </div>

    <div data-testid="pi-stat-daily-isk" class="flex items-baseline gap-2">
      <span class="font-display text-xs font-bold uppercase tracking-[0.12em] text-slate-400">{{ t('pi.kpi.theoreticalProduction') }}</span>
      <span class="font-mono-tech text-lg text-cyan-400">{{ formatIsk(estimatedDailyIsk) }}</span>
      <span class="text-xs text-slate-400">
        {{ t('pi.kpi.iskPerDay') }}
        <span class="cursor-help border-b border-dotted border-slate-600" :title="t('pi.production.jitaSellPriceTooltip')">{{ t('pi.kpi.sellPriceJita') }}</span>
      </span>
    </div>
  </div>
</template>
