<script setup lang="ts">
import { computed } from 'vue'

const MIN_PROGRESS = 0
const MAX_PROGRESS = 100

const props = defineProps<{
  progress: number | null
  label: string
}>()

const fillWidthPercent = computed(() => Math.min(MAX_PROGRESS, Math.max(MIN_PROGRESS, props.progress ?? MIN_PROGRESS)))
</script>

<template>
  <div
    role="progressbar"
    :aria-label="label"
    :aria-valuemin="MIN_PROGRESS"
    :aria-valuemax="MAX_PROGRESS"
    :aria-valuenow="progress ?? undefined"
    class="h-2 bg-slate-800 rounded-full overflow-hidden"
  >
    <div
      data-testid="sync-progress-fill"
      class="h-full bg-linear-to-r from-cyan-500 to-cyan-400 transition-all duration-300"
      :style="{ width: fillWidthPercent + '%' }"
    ></div>
  </div>
</template>
