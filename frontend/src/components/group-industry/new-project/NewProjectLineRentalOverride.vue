<script setup lang="ts">
import DataTable from '@/components/common/DataTable.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { computed, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { isValidLineRentalRate } from '@/composables/useNewProjectLineRental'
import type { SkeletonColumn } from '@/utils/skeleton'
import { defaultLineRentalRates, lineRentalRateLabelKey, lineRentalRateUnitKey, type LineRentalRate } from '@/components/group-industry/lineRentalRates'

defineProps<{
  expanded: boolean
  edited: boolean
  loading: boolean
  unavailable: boolean
}>()

defineEmits<{
  toggle: []
  edit: []
}>()

const rates = defineModel<LineRentalRate[]>('rates', { required: true })

const { t } = useI18n()
const lineRentalRateErrorIdPrefix = useId()

const skeletonHeaders = computed<SkeletonColumn[]>(() => [
  { label: t('groupIndustry.modals.lineRental.category'), width: '75%' },
  { label: t('groupIndustry.modals.lineRental.rate'), align: 'end', width: '112px' },
  { label: t('groupIndustry.modals.lineRental.unit'), width: '48px' },
])

const skeletonRowCount = defaultLineRentalRates().length

function lineRentalRateErrorId(rateKey: string): string {
  return `${lineRentalRateErrorIdPrefix}-${rateKey}`
}
</script>

<template>
  <div>
    <div class="flex items-center justify-between">
      <div class="flex items-center gap-2">
        <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </svg>
        <span class="text-sm text-slate-400">
          {{ t('groupIndustry.modals.newProject.lineRentalInfo') }}
          <span v-if="!edited" class="text-cyan-400">{{ t('groupIndustry.modals.newProject.lineRentalDefault') }}</span>
          <span v-else class="text-amber-400">{{ t('groupIndustry.modals.newProject.lineRentalCustom') }}</span>
        </span>
      </div>
      <button
        type="button"
        class="text-xs text-cyan-400 hover:text-cyan-300 transition-colors flex items-center gap-1"
        @click="$emit('toggle')"
      >
        <svg
          class="w-3.5 h-3.5 transition-transform duration-200"
          :class="{ 'rotate-180': expanded }"
          fill="none" stroke="currentColor" viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7" />
        </svg>
        {{ expanded ? t('groupIndustry.modals.newProject.collapse') : t('groupIndustry.modals.newProject.overrideForProject') }}
      </button>
    </div>

    <!-- Collapsible override table -->
    <div
      v-if="expanded"
      class="mt-3 bg-slate-800/50 rounded-xl border border-slate-700/50 overflow-hidden"
    >
      <SkeletonRows v-if="loading" :headers="skeletonHeaders" :count="skeletonRowCount" compact :label="t('common.status.loading')" />
      <p v-else-if="unavailable" class="px-4 py-3 text-xs text-amber-400">
        {{ t('groupIndustry.modals.newProject.lineRentalUnavailable') }}
      </p>
      <DataTable v-else>
        <table class="w-full text-sm">
          <thead>
            <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-700">
              <th class="text-left py-2.5 px-4">{{ t('groupIndustry.modals.lineRental.category') }}</th>
              <th class="text-right py-2.5 px-4">{{ t('groupIndustry.modals.lineRental.rate') }}</th>
              <th class="text-left py-2.5 px-4">{{ t('groupIndustry.modals.lineRental.unit') }}</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-700/50">
            <tr
              v-for="rate in rates"
              :key="rate.key"
              class="hover:bg-slate-800/30"
              :class="{ 'border-t-2 border-slate-600': rate.key === 'location_factor' }"
            >
              <td class="py-2 px-4 text-slate-300">{{ t(lineRentalRateLabelKey(rate.key)) }}</td>
              <td class="py-2 px-4 text-right">
                <input
                  v-model.number="rate.value"
                  :aria-label="t(lineRentalRateLabelKey(rate.key))"
                  :aria-invalid="isValidLineRentalRate(rate.value) ? undefined : 'true'"
                  :aria-describedby="isValidLineRentalRate(rate.value) ? undefined : lineRentalRateErrorId(rate.key)"
                  type="number"
                  min="0"
                  step="1"
                  class="w-28 bg-slate-900 border border-slate-700 rounded px-2.5 py-1 text-sm text-slate-200 font-mono text-right focus:border-cyan-500 focus:outline-none"
                  style="font-variant-numeric: tabular-nums;"
                  @input="$emit('edit')"
                />
                <p
                  v-if="!isValidLineRentalRate(rate.value)"
                  :id="lineRentalRateErrorId(rate.key)"
                  role="alert"
                  :data-testid="`line-rental-rate-error-${rate.key}`"
                  class="mt-1 text-xs text-red-400"
                >{{ t('groupIndustry.modals.newProject.lineRentalRateInvalid') }}</p>
              </td>
              <td class="py-2 px-4 text-xs text-slate-500">{{ t(lineRentalRateUnitKey(rate.unit)) }}</td>
            </tr>
          </tbody>
        </table>
      </DataTable>
      <div class="px-4 py-2 border-t border-slate-700/50">
        <p class="text-xs text-slate-500">{{ t('groupIndustry.modals.newProject.lineRentalOverrideHint') }}</p>
      </div>
    </div>
  </div>
</template>
