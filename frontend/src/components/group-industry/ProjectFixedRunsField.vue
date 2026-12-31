<script setup lang="ts">
import { useId } from 'vue'
import { useI18n } from 'vue-i18n'

const fixedRuns = defineModel<boolean>({ required: true })

withDefaults(defineProps<{ disabled?: boolean }>(), { disabled: false })

const { t } = useI18n()
const hintId = useId()
</script>

<template>
  <div>
    <label class="flex items-center gap-2.5" :class="disabled ? 'cursor-default' : 'cursor-pointer'">
      <input
        v-model="fixedRuns"
        type="checkbox"
        data-testid="project-fixed-runs"
        :disabled="disabled"
        :aria-describedby="hintId"
        class="w-3.5 h-3.5 rounded border-slate-600 bg-slate-800 accent-cyan-500 cursor-pointer disabled:opacity-50"
      />
      <span class="text-sm font-medium text-slate-400">{{ t('groupIndustry.fixedRuns.label') }}</span>
    </label>
    <p :id="hintId" class="text-xs text-slate-500 mt-1.5">{{ t('groupIndustry.fixedRuns.hint') }}</p>
  </div>
</template>
