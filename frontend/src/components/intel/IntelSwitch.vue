<script setup lang="ts">
defineProps<{
  label: string
  disabled?: boolean
}>()

const model = defineModel<boolean>({ required: true })
</script>

<template>
  <button
    type="button"
    role="switch"
    :aria-checked="model"
    :aria-label="label"
    :disabled="disabled"
    class="relative h-[18px] w-8 shrink-0 rounded-full transition-colors disabled:cursor-not-allowed disabled:opacity-50"
    :class="model ? 'bg-cyan-600' : 'bg-slate-600'"
    @click="model = !model"
  >
    <span
      class="absolute top-0.5 h-3.5 w-3.5 rounded-full transition-all"
      :class="model ? 'right-0.5 bg-white' : 'left-0.5 bg-slate-300'"
    ></span>
  </button>
</template>
