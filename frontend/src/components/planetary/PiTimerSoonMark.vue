<script setup lang="ts">
defineProps<{
  label: string | null
}>()
</script>

<template>
  <template v-if="label !== null">
    <svg
      data-testid="timer-soon-icon"
      class="w-3.5 h-3.5 shrink-0 text-amber-400"
      fill="none"
      stroke="currentColor"
      viewBox="0 0 24 24"
      aria-hidden="true"
    >
      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
    </svg>
    <span data-testid="timer-soon-label" class="sr-only">{{ label }}</span>
  </template>
</template>
