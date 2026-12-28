<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue'

const SHOW_DELAY_MS = 150
const BLOCK_CLASSES = {
  rows: 'h-10 rounded-md bg-slate-800/60',
  cards: 'h-24 rounded-lg border border-slate-800 bg-slate-900',
}

defineProps<{
  shape: keyof typeof BLOCK_CLASSES
  count: number
  label: string
}>()

const isShown = ref(false)
let showTimer: ReturnType<typeof setTimeout> | undefined

onMounted(() => {
  showTimer = setTimeout(() => {
    isShown.value = true
  }, SHOW_DELAY_MS)
})

onUnmounted(() => clearTimeout(showTimer))
</script>

<template>
  <div role="status">
    <span class="sr-only">{{ label }}</span>
    <div v-if="isShown" class="space-y-3" aria-hidden="true">
      <div v-for="block in count" :key="block" data-testid="skeleton-block" class="animate-pulse motion-reduce:animate-none" :class="BLOCK_CLASSES[shape]"></div>
    </div>
  </div>
</template>
