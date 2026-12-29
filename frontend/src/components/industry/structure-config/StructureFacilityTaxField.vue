<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useStructureLabels } from '@/composables/useStructureLabels'
import {
  MAX_FACILITY_TAX_RATE,
  MIN_FACILITY_TAX_RATE,
  NPC_STATION_FACILITY_TAX_RATE,
} from '@/composables/useStructureFacilityTax'

defineProps<{
  isNpcStation: boolean
  isOutOfRange: boolean
}>()

const rate = defineModel<number | ''>({ required: true })

const { t } = useI18n()
const { formatFacilityTaxRate } = useStructureLabels()
</script>

<template>
  <div>
    <label for="structure-facility-tax" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.facilityTaxLabel') }}</label>
    <p v-if="isNpcStation" class="text-sm text-slate-300">
      {{ t('industry.structures.facilityTaxNpcFixed', { rate: formatFacilityTaxRate(NPC_STATION_FACILITY_TAX_RATE) }) }}
    </p>
    <div v-else>
      <input
        id="structure-facility-tax"
        v-model="rate"
        type="number"
        :min="MIN_FACILITY_TAX_RATE"
        :max="MAX_FACILITY_TAX_RATE"
        step="0.01"
        inputmode="decimal"
        :placeholder="t('industry.structures.facilityTaxNotSet')"
        :aria-invalid="isOutOfRange"
        class="w-full sm:w-48 px-3 py-2 bg-slate-900 border rounded-lg text-slate-200 text-sm focus:outline-hidden"
        :class="isOutOfRange ? 'border-red-500 focus:border-red-400' : 'border-slate-600 focus:border-cyan-500'"
      />
      <p
        v-if="rate === ''"
        data-testid="facility-tax-unknown-help"
        class="mt-1 text-body text-amber-400"
      >
        {{ t('industry.structures.facilityTaxUnknownHelp') }}
      </p>
      <p v-if="isOutOfRange" class="mt-1 text-body text-red-400">
        {{ t('industry.structures.facilityTaxOutOfRange', { min: MIN_FACILITY_TAX_RATE, max: MAX_FACILITY_TAX_RATE }) }}
      </p>
    </div>
  </div>
</template>
