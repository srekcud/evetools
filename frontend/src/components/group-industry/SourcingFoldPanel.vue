<script setup lang="ts">
defineProps<{
  anchorId: string
  title: string
  summary: string
  open: boolean
  warn: boolean
}>()

defineEmits<{ toggle: [] }>()
</script>

<template>
  <div :id="anchorId" :data-testid="`sourcing-panel-${anchorId}`" class="mb-3 rounded-xl border border-slate-800 scroll-mt-16">
    <button
      type="button"
      :data-testid="`sourcing-panel-toggle-${anchorId}`"
      :aria-expanded="open"
      :aria-controls="`${anchorId}-body`"
      class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left"
      @click="$emit('toggle')"
    >
      <span class="flex min-w-0 items-center gap-2">
        <svg class="h-3 w-3 flex-none text-slate-500 transition-transform" :class="{ 'rotate-90': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
        </svg>
        <span class="flex-none text-xs font-semibold uppercase tracking-wider text-slate-300">{{ title }}</span>
      </span>
      <span
        :data-testid="`sourcing-panel-summary-${anchorId}`"
        class="min-w-0 truncate text-xs"
        :class="warn ? 'text-amber-300' : 'text-slate-500'"
        :title="summary"
      >{{ summary }}</span>
    </button>
    <div v-show="open" :id="`${anchorId}-body`" class="px-3 pt-2">
      <slot />
    </div>
  </div>
</template>
