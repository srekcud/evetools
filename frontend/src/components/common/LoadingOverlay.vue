<template>
  <div>
    <slot />
  </div>
</template>

<script setup lang="ts">
defineProps<{
  loading: boolean
  label?: string
}>()
</script>
