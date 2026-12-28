<script setup lang="ts">
import { computed, onUnmounted, ref, watch } from 'vue'
import { useNavigationPending } from '@/composables/useNavigationPending'
import { useReadActivity } from '@/composables/useReadActivity'

const SHOW_DELAY_MS = 150

const { isPending } = useNavigationPending()
const { pendingReadCount } = useReadActivity()

const isBusy = computed(() => isPending.value || pendingReadCount.value > 0)
const isShown = ref(false)
let showTimer: ReturnType<typeof setTimeout> | undefined

watch(isBusy, (busy) => {
  clearTimeout(showTimer)
  if (!busy) {
    isShown.value = false
    return
  }
  showTimer = setTimeout(() => {
    isShown.value = true
  }, SHOW_DELAY_MS)
}, { immediate: true })

onUnmounted(() => clearTimeout(showTimer))
</script>

<template>
  <div v-if="isShown" data-testid="top-progress-bar" aria-hidden="true" class="pointer-events-none fixed inset-x-0 top-0 z-50 h-0.5 overflow-hidden bg-cyan-500/20">
    <div class="top-progress-runner h-full w-1/3 bg-cyan-400 motion-reduce:w-full motion-reduce:animate-none"></div>
  </div>
</template>

<style scoped>
.top-progress-runner {
  animation: top-progress-run 1.2s linear infinite;
}

@keyframes top-progress-run {
  from { transform: translateX(-100%); }
  to { transform: translateX(300%); }
}

@media (prefers-reduced-motion: reduce) {
  .top-progress-runner {
    animation: none;
  }
}
</style>
