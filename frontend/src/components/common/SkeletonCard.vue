<script setup lang="ts">
import { computed } from 'vue'
import SkeletonBlock from '@/components/common/SkeletonBlock.vue'
import { provideSkeletonReveal } from '@/composables/useSkeletonReveal'
import { SKELETON_DEFAULT_CARDS, skeletonCount } from '@/utils/skeleton'

const MAX_BODY_ROWS = 3

const props = withDefaults(defineProps<{
  label: string
  count?: number
  bodyRows?: number
}>(), {
  count: undefined,
  bodyRows: 2,
})

provideSkeletonReveal()

const cards = computed(() => skeletonCount(props.count, SKELETON_DEFAULT_CARDS))
const bodyRowCount = computed(() => Math.min(Math.max(Math.trunc(props.bodyRows), 0), MAX_BODY_ROWS))
</script>

<template>
  <div role="status">
    <span class="sr-only">{{ label }}</span>
    <div aria-hidden="true" class="space-y-4">
      <div v-for="card in cards" :key="card" data-testid="skeleton-card" class="overflow-hidden rounded-lg border border-slate-800 bg-slate-900">
        <div data-testid="skeleton-card-header" class="flex h-[72px] items-center justify-between gap-3 bg-slate-800/50 px-5" :class="{ 'border-b border-slate-800': bodyRowCount > 0 }">
          <div class="flex min-w-0 flex-1 items-center gap-3">
            <SkeletonBlock width="16px" :height="16" fixed />
            <SkeletonBlock width="40px" :height="40" fixed />
            <div class="min-w-0 flex-1">
              <SkeletonBlock width="260px" :height="14" :line="24" />
              <SkeletonBlock width="150px" :height="10" :line="16" />
            </div>
          </div>
          <SkeletonBlock width="84px" :height="12" :line="20" end fixed />
        </div>
        <div
          v-for="bodyRow in bodyRowCount"
          :key="bodyRow"
          data-testid="skeleton-card-row"
          class="flex items-center gap-3 border-slate-800 px-5 py-2"
          :class="{ 'border-t': bodyRow > 1 }"
        >
          <SkeletonBlock width="28px" :height="28" fixed />
          <div class="min-w-0 flex-1">
            <SkeletonBlock width="46%" :height="14" :line="28" />
          </div>
          <SkeletonBlock width="44px" :height="14" :line="28" fixed />
        </div>
      </div>
    </div>
  </div>
</template>
