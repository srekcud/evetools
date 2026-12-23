<script setup lang="ts" generic="Value extends string | number">
export type SegmentOption<OptionValue extends string | number> = { value: OptionValue; label: string }

defineProps<{
  options: SegmentOption<Value>[]
  ariaLabel: string
}>()

const model = defineModel<Value>({ required: true })
</script>

<template>
  <div role="radiogroup" :aria-label="ariaLabel" class="inline-flex overflow-hidden rounded border border-slate-600">
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      role="radio"
      :aria-checked="option.value === model"
      class="border-r border-slate-600 px-2.5 py-1 font-display text-xs font-semibold tracking-wider transition-colors last:border-r-0"
      :class="option.value === model ? 'bg-cyan-400/15 text-cyan-400' : 'text-slate-400 hover:text-slate-200'"
      @click="model = option.value"
    >
      {{ option.label }}
    </button>
  </div>
</template>
