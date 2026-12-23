<script setup lang="ts">
import { CHECKBOX_CLASS } from '@/components/intel/intelStyles'

defineProps<{
  label: string
}>()

const model = defineModel<boolean>({ required: true })
</script>

<template>
  <label class="inline-flex cursor-pointer items-center gap-1.5 text-[12.5px] text-slate-300">
    <input v-model="model" type="checkbox" :class="CHECKBOX_CLASS" />
    <span>{{ label }}</span>
  </label>
</template>
