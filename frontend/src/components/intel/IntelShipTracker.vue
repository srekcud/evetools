<script setup lang="ts">
import type { TrackedShip } from '@/intel/shipSightings'

defineProps<{
  tracked: TrackedShip[]
  selectedShip: string | null
  nowMs: number
}>()

defineEmits<{
  select: [ship: string | null]
}>()
</script>

<template>
  <section data-testid="intel-ship-tracker"></section>
</template>
