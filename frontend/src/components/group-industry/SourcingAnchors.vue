<script setup lang="ts">
import type { SourcingAnchor } from './sourcingToAct'

defineProps<{
  navLabel: string
  anchors: SourcingAnchor[]
  activeId: string | null
}>()

defineEmits<{ jump: [id: string] }>()
</script>

<template>
  <nav
    data-testid="sourcing-anchors"
    :aria-label="navLabel"
    class="sticky top-0 z-10 mb-3 flex flex-wrap gap-1 border-b border-slate-800 bg-slate-900/95 pb-2 pt-1.5"
  >
    <a
      v-for="anchor in anchors"
      :key="anchor.id"
      :href="`#${anchor.id}`"
      :data-testid="`sourcing-anchor-${anchor.id}`"
      :aria-current="activeId === anchor.id ? 'location' : undefined"
      class="whitespace-nowrap rounded-md px-2 py-1 text-xs transition-colors"
      :class="activeId === anchor.id ? 'bg-cyan-500/15 text-cyan-300' : 'bg-slate-800 text-slate-300 hover:text-cyan-300'"
      @click.prevent="$emit('jump', anchor.id)"
    >
      {{ anchor.label }}<span
        v-if="anchor.count !== null"
        class="ml-1.5 tabular-nums"
        :class="anchor.warn ? 'text-amber-300' : 'text-slate-500'"
      >{{ anchor.count }}</span>
    </a>
  </nav>
</template>
