<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { IntelSystemStat } from '@/types/intel'

defineProps<{
  systemName: string
  stat: IntelSystemStat | null
  error: string | null
}>()

const { t } = useI18n()
</script>

<template>
  <div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 rounded-lg border border-slate-800 bg-slate-900/80 px-3 py-2 text-xs text-slate-400">
    <p v-if="error !== null" role="alert" class="text-red-400">{{ t('intel.map.stats.failed', { cause: error }) }}</p>
    <p v-else-if="stat === null">{{ t('intel.map.stats.unknown', { system: systemName }) }}</p>
    <p v-else>
      {{ t('intel.map.stats.lastHour', { system: systemName }) }}
      <b class="font-mono font-medium text-slate-200">{{ t('intel.map.stats.jumps', { count: stat.jumps }, stat.jumps) }}</b> ·
      <b class="font-mono font-medium text-red-400">{{ t('intel.map.stats.ships', { count: stat.shipKills }, stat.shipKills) }}</b> ·
      <b class="font-mono font-medium text-slate-200">{{ t('intel.map.stats.pods', { count: stat.podKills }, stat.podKills) }}</b> ·
      <b class="font-mono font-medium text-slate-200">{{ t('intel.map.stats.npcs', { count: stat.npcKills }, stat.npcKills) }}</b>
    </p>
    <p class="ml-auto">{{ t('intel.map.stats.source') }}</p>
  </div>
</template>
