<script setup lang="ts">
import { computed } from 'vue'
import { injectSkeletonReveal } from '@/composables/useSkeletonReveal'

const props = withDefaults(defineProps<{
  width: string
  height: number
  line?: number
  end?: boolean
  round?: boolean
  fixed?: boolean
}>(), {
  line: undefined,
  end: false,
  round: false,
  fixed: false,
})

const isRevealed = injectSkeletonReveal()
const lineHeight = computed(() => props.line ?? props.height)
</script>

<template>
  <div
    class="flex min-w-0 items-center"
    :class="{ 'justify-end': end, 'shrink-0': fixed }"
    :style="{ height: `${lineHeight}px`, width: fixed ? width : undefined }"
  >
    <span
      data-testid="skeleton-block"
      class="block bg-slate-700/70 animate-skeleton-pulse motion-reduce:animate-none"
      :class="[round ? 'rounded-full' : 'rounded-md', { invisible: !isRevealed }]"
      :style="{ width: fixed ? '100%' : width, height: `${height}px` }"
    ></span>
  </div>
</template>
