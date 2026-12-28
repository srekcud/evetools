<script setup lang="ts">
import { useI18n } from 'vue-i18n'

defineProps<{ status: 'ready' | 'computing' | 'failed' | undefined; error: string | null; canReview: boolean }>()
defineEmits<{ review: [] }>()

const { t } = useI18n()
</script>

<template>
  <div
    v-if="status === 'computing'"
    data-testid="project-plan-banner"
    role="status"
    class="mb-3 rounded-lg border border-cyan-500/40 bg-cyan-500/10 px-4 py-3 text-sm"
  >
    <strong class="text-cyan-300">{{ t('groupIndustry.planBanner.computing') }}</strong>
    <span class="text-slate-300"> {{ t('groupIndustry.planBanner.readOnly') }}</span>
  </div>
  <div
    v-else-if="status === 'failed'"
    data-testid="project-plan-banner"
    role="alert"
    class="mb-3 flex items-center justify-between gap-4 rounded-lg border border-red-500/40 bg-red-500/10 px-4 py-3 text-sm"
  >
    <div>
      <strong class="text-red-300">{{ t('groupIndustry.planBanner.failed') }}</strong>
      <span class="text-slate-300"> {{ t('groupIndustry.planBanner.nothingApplied') }} {{ error }}</span>
    </div>
    <button
      v-if="canReview"
      type="button"
      data-testid="project-plan-review"
      class="whitespace-nowrap rounded-lg bg-slate-700 px-3 py-1.5 text-slate-200 hover:bg-slate-600 cursor-pointer"
      @click="$emit('review')"
    >
      {{ t('groupIndustry.planBanner.review') }}
    </button>
  </div>
</template>
