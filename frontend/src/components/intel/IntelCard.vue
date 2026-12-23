<script setup lang="ts">
defineProps<{
  title: string
  count?: string | number
}>()
</script>

<template>
  <section class="rounded-lg border border-slate-800 bg-slate-900/80">
    <header class="flex items-center gap-2.5 border-b border-slate-800 px-3.5 py-2.5">
      <h2 class="font-display text-[13px] font-bold uppercase tracking-[0.14em] text-cyan-400">{{ title }}</h2>
      <span v-if="count !== undefined" class="font-mono text-xs text-slate-400">{{ count }}</span>
      <div class="ml-auto flex items-center gap-1.5">
        <slot name="actions" />
      </div>
    </header>
    <slot />
  </section>
</template>
