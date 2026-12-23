<script setup lang="ts" generic="T extends object">
defineProps<{
  search: (query: string) => Promise<readonly T[]>
  itemKey: (item: T) => string | number
  itemLabel: (item: T) => string
  label: string
  placeholder?: string
  minLength: number
  inputClass?: string
  listClass?: string
  optionClass?: string
}>()
</script>

<template>
  <div class="relative"></div>
</template>
