<script setup lang="ts">
import type { MiningFigureCell } from './miningFigureBand'

defineProps<{
  cells: MiningFigureCell[]
  label: string
  testIdPrefix?: string
}>()
</script>

<template>
  <div></div>
</template>
