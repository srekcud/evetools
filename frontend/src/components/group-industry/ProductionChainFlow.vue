<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import type { ChainNode, ChainStage, ChainStatus } from '@/stores/group-industry/types'
import { groupChainNodes } from './chainNodeGrouping'
import { filterChainNodes } from './chainStatusFilter'
import ProductionChainFlowGroup from './ProductionChainFlowGroup.vue'
import ProductionChainFlowNode from './ProductionChainFlowNode.vue'
import ProductionChainMaterialsSummary from './ProductionChainMaterialsSummary.vue'

type FlowColumnKey = 'inventionMaterials' | 'components' | 'product' | 'sale'

const FLOW_COLUMNS: readonly { key: FlowColumnKey; stages: readonly ChainStage[]; foldsDone: boolean }[] = [
  { key: 'inventionMaterials', stages: ['blueprint'], foldsDone: true },
  { key: 'components', stages: ['component'], foldsDone: true },
  { key: 'product', stages: ['product'], foldsDone: true },
  { key: 'sale', stages: ['sale'], foldsDone: false },
]

const props = defineProps<{
  nodes: ChainNode[]
  statusFilter?: readonly ChainStatus[]
}>()

const emit = defineEmits<{
  select: [nodeId: string]
  'open-sourcing': []
}>()

const { t } = useI18n()

const materialNodes = computed(() => props.nodes.filter(node => node.stage === 'material'))

const columns = computed(() => FLOW_COLUMNS.map((column) => {
  const nodes = filterChainNodes(props.nodes, props.statusFilter ?? []).filter(node => column.stages.includes(node.stage))
  const isFolded = (node: ChainNode): boolean => column.foldsDone && node.status === 'done'
  return {
    key: column.key,
    openGroups: groupChainNodes(nodes.filter(node => !isFolded(node))),
    doneNodes: nodes.filter(isFolded),
    doneGroups: groupChainNodes(nodes.filter(isFolded)),
  }
}))
</script>

<template>
  <div data-testid="chain-flow" class="p-4 overflow-x-auto">
    <div class="flex items-stretch gap-2 min-w-max">
      <template v-for="(column, index) in columns" :key="column.key">
        <span v-if="index > 0" class="self-center text-slate-600 text-xl" aria-hidden="true">›</span>
        <div :data-testid="`chain-column-${column.key}`" class="w-64 flex flex-col gap-2">
          <span class="text-xs uppercase tracking-widest text-slate-500 px-1">
            {{ t(`groupIndustry.chain.flow.${column.key}`) }}
          </span>
          <ProductionChainMaterialsSummary
            v-if="column.key === 'inventionMaterials' && materialNodes.length > 0"
            :materials="materialNodes"
            @open-sourcing="emit('open-sourcing')"
          />
          <template v-for="group in column.openGroups" :key="group.id">
            <ProductionChainFlowGroup
              v-if="group.nodes.length > 1"
              :group="group"
              @select="emit('select', $event)"
            />
            <ProductionChainFlowNode
              v-else
              :node="group.nodes[0]"
              @select="emit('select', $event)"
            />
          </template>
          <details
            v-if="column.doneNodes.length > 0"
            :data-testid="`chain-done-${column.key}`"
            class="flex flex-col gap-2"
          >
            <summary class="cursor-pointer select-none text-xs uppercase tracking-widest text-slate-500 px-1 py-1">
              {{ t('groupIndustry.chain.flow.doneCount', { count: column.doneNodes.length }) }}
            </summary>
            <div class="flex flex-col gap-2 mt-2">
              <template v-for="group in column.doneGroups" :key="group.id">
                <ProductionChainFlowGroup
                  v-if="group.nodes.length > 1"
                  :group="group"
                  @select="emit('select', $event)"
                />
                <ProductionChainFlowNode
                  v-else
                  :node="group.nodes[0]"
                  @select="emit('select', $event)"
                />
              </template>
            </div>
          </details>
        </div>
      </template>
    </div>
  </div>
</template>
