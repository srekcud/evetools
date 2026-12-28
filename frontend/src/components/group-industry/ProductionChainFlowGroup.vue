<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import { chainStatusChipClass, chainStatusEdgeClass } from './chainStatus'
import type { ChainNodeGroup } from './chainNodeGrouping'

const props = defineProps<{
  group: ChainNodeGroup
}>()

const emit = defineEmits<{
  select: [nodeId: string]
}>()

const { t } = useI18n()
const { getTypeIconUrl, onImageError } = useEveImages()

const firstNode = computed(() => props.group.nodes[0])
const dominantStatus = computed(() => props.group.statusCounts[0].status)
const countLabel = computed(() => {
  const jobs = t('groupIndustry.chain.flow.groupJobs', { count: props.group.nodes.length })
  const runs = firstNode.value.runs
  if (runs === null) return jobs
  return `${jobs} × ${t('groupIndustry.chain.flow.groupRuns', { n: runs }, runs)}`
})
</script>

<template>
  <button
    type="button"
    :data-testid="`chain-group-${group.id}`"
    :title="`${t('groupIndustry.chain.flow.openInTree')} (${countLabel})`"
    class="text-left w-full rounded border border-slate-700 border-l-4 bg-slate-800/50 px-3 py-2 hover:bg-slate-800 transition-colors"
    :class="chainStatusEdgeClass(dominantStatus)"
    @click="emit('select', firstNode.id)"
  >
    <span class="flex items-center gap-2 min-w-0">
      <img
        loading="lazy"
        decoding="async"
        width="24"
        height="24"
        v-if="firstNode.typeId !== null"
        :src="getTypeIconUrl(firstNode.typeId, 32)"
        alt=""
        class="w-6 h-6 rounded border border-slate-700 shrink-0"
        @error="onImageError"
      />
      <span v-else data-testid="chain-icon-placeholder" class="w-6 h-6 shrink-0" aria-hidden="true"></span>
      <span class="block truncate min-w-0 text-sm font-semibold text-slate-200" :title="firstNode.typeName ?? undefined">{{ firstNode.typeName }}</span>
    </span>
    <span class="mt-1.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-xs text-slate-400">
      <span v-if="firstNode.activity !== null">{{ t(`groupIndustry.chain.activity.${firstNode.activity}`) }}</span>
      <span class="font-mono text-slate-200">{{ countLabel }}</span>
    </span>
    <span class="mt-1.5 flex flex-wrap items-center gap-1">
      <span
        v-for="entry in group.statusCounts"
        :key="entry.status"
        class="px-1.5 py-0.5 rounded-sm border text-xs"
        :class="chainStatusChipClass(entry.status)"
      >{{ t(`groupIndustry.chain.status.${entry.status}`) }} {{ entry.count }}</span>
    </span>
  </button>
</template>
