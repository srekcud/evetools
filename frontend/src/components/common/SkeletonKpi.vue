<script setup lang="ts">
import { provideSkeletonReveal } from '@/composables/useSkeletonReveal'
import SkeletonBlock from '@/components/common/SkeletonBlock.vue'

withDefaults(defineProps<{
  label: string
  metaLines?: number
}>(), {
  metaLines: 2,
})

provideSkeletonReveal()

const META_WIDTHS = ['88%', '56%', '72%']
</script>

<template>
  <div class="min-w-0 rounded-xl border border-slate-800 bg-slate-900 p-4" aria-busy="true">
    <p class="truncate text-xs uppercase leading-4 tracking-wider text-slate-500" :title="label">{{ label }}</p>
    <div class="mt-1" aria-hidden="true">
      <SkeletonBlock width="96px" :height="26" :line="36" />
      <div class="mt-1">
        <SkeletonBlock v-for="line in metaLines" :key="line" :width="META_WIDTHS[(line - 1) % META_WIDTHS.length]!" :height="10" :line="16" />
      </div>
    </div>
  </div>
</template>
