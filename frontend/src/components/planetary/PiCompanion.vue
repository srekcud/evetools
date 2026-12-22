<script setup lang="ts">
export type PiCompanionSize = 'bar' | 'column'

defineProps<{ size: PiCompanionSize }>()
defineEmits<{ 'toggle-size': [] }>()
</script>

<template>
  <div data-testid="pi-companion"></div>
</template>
