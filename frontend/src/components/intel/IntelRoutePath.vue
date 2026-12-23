<script setup lang="ts">
import type { IntelRouteSystem } from '@/types/intel'

defineProps<{
  systems: IntelRouteSystem[]
  warnedIds: number[]
}>()
</script>

<template>
  <ol class="flex flex-wrap items-center gap-1 font-mono text-xs text-slate-300">
    <template v-for="(system, index) in systems" :key="system.solarSystemId">
      <li v-if="index > 0" aria-hidden="true" :class="system.viaAnsiblexFromPrevious ? 'text-violet-400' : ''">{{ system.viaAnsiblexFromPrevious ? '⇄' : '→' }}</li>
      <li
        class="rounded border px-1.5 py-px"
        :class="warnedIds.includes(system.solarSystemId) ? 'border-amber-400/50 text-amber-300' : system.viaAnsiblexFromPrevious ? 'border-violet-400/50 text-violet-300' : 'border-slate-600'"
      >
        {{ system.solarSystemName }}
      </li>
    </template>
  </ol>
</template>
