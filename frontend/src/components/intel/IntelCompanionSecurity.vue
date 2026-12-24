<script setup lang="ts">
import { computed } from 'vue'

const HIGH_SEC_MIN = 0.45
const LOW_SEC_MIN = 0.05

const props = defineProps<{ security: number }>()

const toneClass = computed(() => {
  if (props.security >= HIGH_SEC_MIN) return 'text-emerald-400'
  return props.security >= LOW_SEC_MIN ? 'text-amber-400' : 'text-red-400'
})
</script>

<template>
  <span class="flex-shrink-0 font-mono text-xs" :class="toneClass">{{ security.toFixed(1) }}</span>
</template>
