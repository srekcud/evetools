<script setup lang="ts">
import { computed, onMounted, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useStructuresStore } from '@/stores/industry/structures'

const MINIMUM_DAYS = 0.5
const MAXIMUM_DAYS = 3650

const days = defineModel<number | null>({ required: true })

withDefaults(defineProps<{ disabled?: boolean }>(), { disabled: false })

const { t } = useI18n()
const fieldId = useId()
const structuresStore = useStructuresStore()

const shownDays = computed(() => days.value ?? structuresStore.userSettings?.maxJobDurationDays ?? '')

onMounted(() => structuresStore.fetchUserSettings())

function onChange(event: Event): void {
  const input = event.target as HTMLInputElement
  const typed = parseFloat(input.value)
  days.value = Number.isNaN(typed) ? null : Math.min(Math.max(typed, MINIMUM_DAYS), MAXIMUM_DAYS)
  input.value = String(shownDays.value)
}
</script>

<template>
  <div>
    <label :for="fieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('industry.config.maxJobDuration') }}</label>
    <div class="flex items-center gap-3">
      <input
        :id="fieldId"
        data-testid="project-max-job-duration"
        :value="shownDays"
        :disabled="disabled"
        type="number"
        :min="MINIMUM_DAYS"
        :max="MAXIMUM_DAYS"
        step="0.1"
        class="w-32 bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none disabled:opacity-50"
        @change="onChange"
      />
      <button
        v-if="days !== null && !disabled"
        type="button"
        data-testid="project-max-job-duration-reset"
        class="text-xs text-slate-400 underline hover:text-slate-200"
        @click="days = null"
      >
        {{ t('groupIndustry.maxJobDuration.useDefault') }}
      </button>
    </div>
    <p class="text-xs text-slate-500 mt-1.5">
      {{ days === null ? t('groupIndustry.maxJobDuration.defaultHint') : t('groupIndustry.maxJobDuration.projectHint') }}
    </p>
  </div>
</template>
