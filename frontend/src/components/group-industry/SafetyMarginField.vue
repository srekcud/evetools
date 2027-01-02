<script setup lang="ts">
import { computed, onMounted, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useStructuresStore } from '@/stores/industry/structures'
import { boundedSafetyMarginPercent, MAXIMUM_SAFETY_MARGIN_PERCENT, MINIMUM_SAFETY_MARGIN_PERCENT } from '@/utils/rawMaterialSafetyMargin'

const percent = defineModel<number | null>({ required: true })

withDefaults(defineProps<{ disabled?: boolean }>(), { disabled: false })

const { t } = useI18n()
const fieldId = useId()
const structuresStore = useStructuresStore()

const accountDefault = computed(() => structuresStore.userSettings?.rawMaterialSafetyMarginPercent ?? null)
const shownPercent = computed(() => percent.value ?? accountDefault.value ?? '')

onMounted(() => structuresStore.fetchUserSettings())

function onChange(event: Event): void {
  const input = event.target as HTMLInputElement
  percent.value = boundedSafetyMarginPercent(input.value)
  input.value = String(shownPercent.value)
}
</script>

<template>
  <div>
    <label :for="fieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('industry.config.safetyMargin') }}</label>
    <div class="flex items-center gap-3">
      <input
        :id="fieldId"
        data-testid="project-safety-margin"
        :value="shownPercent"
        :disabled="disabled"
        type="number"
        :min="MINIMUM_SAFETY_MARGIN_PERCENT"
        :max="MAXIMUM_SAFETY_MARGIN_PERCENT"
        step="1"
        class="w-32 bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none disabled:opacity-50"
        :class="{ 'text-slate-500': percent === null }"
        @change="onChange"
      />
      <button
        v-if="percent !== null && !disabled"
        type="button"
        data-testid="project-safety-margin-reset"
        class="text-xs text-slate-400 underline hover:text-slate-200"
        @click="percent = null"
      >
        {{ t('groupIndustry.maxJobDuration.useDefault') }}
      </button>
    </div>
    <p data-testid="project-safety-margin-hint" class="text-xs text-slate-500 mt-1.5">
      {{ percent === null || accountDefault === null ? t('groupIndustry.safetyMargin.defaultHint') : t('groupIndustry.safetyMargin.projectHint', { percent: accountDefault }) }}
    </p>
  </div>
</template>
