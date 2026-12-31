<script setup lang="ts">
import { computed, nextTick, reactive, ref, toRef } from 'vue'
import { useI18n } from 'vue-i18n'
import BomTable from '@/components/group-industry/BomTable.vue'
import CollapsibleSourcing from '@/components/group-industry/CollapsibleSourcing.vue'
import ContainerBanner from '@/components/group-industry/ContainerBanner.vue'
import IntermediateStockProposal from '@/components/group-industry/IntermediateStockProposal.vue'
import MaterialSourcing from '@/components/group-industry/MaterialSourcing.vue'
import MineralPlanPanel from '@/components/group-industry/MineralPlanPanel.vue'
import ProjectBlacklistEditor from '@/components/group-industry/ProjectBlacklistEditor.vue'
import ProjectCourier from '@/components/group-industry/ProjectCourier.vue'
import ProjectInventionExclusionToggle from '@/components/group-industry/ProjectInventionExclusionToggle.vue'
import ProjectPrepareBlock from '@/components/group-industry/ProjectPrepareBlock.vue'
import ProjectPurchasesToDeliver from '@/components/group-industry/ProjectPurchasesToDeliver.vue'
import ProjectStartupChoices from '@/components/group-industry/ProjectStartupChoices.vue'
import ProjectSurplus from '@/components/group-industry/ProjectSurplus.vue'
import SourcingAnchors from '@/components/group-industry/SourcingAnchors.vue'
import SourcingFoldPanel from '@/components/group-industry/SourcingFoldPanel.vue'
import SourcingToActBlock from '@/components/group-industry/SourcingToActBlock.vue'
import { type MaterialFilter, type SourcingAnchor } from '@/components/group-industry/sourcingToAct'
import T2BlueprintCopyProposal from '@/components/group-industry/T2BlueprintCopyProposal.vue'
import { useActiveAnchor } from '@/composables/useActiveAnchor'
import { useGroupIndustryDetailSourcing } from '@/composables/useGroupIndustryDetailSourcing'
import { sourcingPanelAnchorId, useSourcingPanels, type SourcingPanelId } from '@/composables/useSourcingPanels'
import { useGroupMaterialSourcingStore } from '@/stores/group-industry/materialSourcing'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, GroupProject } from '@/stores/group-industry/types'

const props = defineProps<{
  project: GroupProject
  projectId: string
  updated: boolean
  isOwner: boolean
  isOwnerOrAdmin: boolean
  isAcceptedMember: boolean
  isCompleted: boolean
  showSettlementBlock: boolean
  purchasesToDeliverCount: number | null
  purchasesToDeliverUnknownCount: number | null
  cockpitAnswered: boolean
  startupChoicesRevision: number
}>()

const emit = defineEmits<{
  contribute: [bomItem?: BomItem]
  'open-chain': []
  'edit-containers': []
  'blacklist-saved': []
  'invention-exclusion-saved': []
  'contribution-submitted': []
}>()

const { t } = useI18n()
const projectStore = useGroupProjectStore()
const sourcingStore = useGroupMaterialSourcingStore()
const { sourcingComplete, sourcingCollapsed, toggleSourcing } = useGroupIndustryDetailSourcing(
  toRef(props, 'projectId'),
  toRef(props, 'purchasesToDeliverCount'),
  toRef(props, 'purchasesToDeliverUnknownCount'),
)

const MATERIALS_ANCHOR_ID = 'sourcing-materials'
const materialFilter = ref<MaterialFilter>('toAct')
const panelOverrides = reactive<Partial<Record<SourcingPanelId, boolean>>>({})
const { panels, materialsCount } = useSourcingPanels(computed(() => props.project.containerNames))
const panelsShown = computed(() => props.cockpitAnswered && !sourcingCollapsed.value)

const anchors = computed<SourcingAnchor[]>(() => [
  { id: MATERIALS_ANCHOR_ID, label: t('groupIndustry.bom.materialsToSource'), count: materialsCount.value, warn: false },
  ...(panelsShown.value
    ? panels.value.filter(panel => panel.visible).map(panel => ({ id: panel.anchorId, label: panel.title, count: panel.count, warn: panel.warn }))
    : []),
])
const anchorIds = computed(() => anchors.value.map(anchor => anchor.id))
const { activeId, activate } = useActiveAnchor(anchorIds)

function isPanelOpen(id: SourcingPanelId, defaultOpen: boolean): boolean {
  return panelOverrides[id] ?? defaultOpen
}

function togglePanel(id: SourcingPanelId, defaultOpen: boolean): void {
  panelOverrides[id] = !isPanelOpen(id, defaultOpen)
}

async function jumpTo(anchorId: string): Promise<void> {
  const panel = panels.value.find(candidate => candidate.anchorId === anchorId)
  if (panel !== undefined) panelOverrides[panel.id] = true
  activate(anchorId)
  await nextTick()
  document.getElementById(anchorId)?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}

function showMaterialsToAct(): void {
  materialFilter.value = 'toAct'
  void jumpTo(MATERIALS_ANCHOR_ID)
}

function showContainers(): void {
  void jumpTo(sourcingPanelAnchorId('containers'))
}

const mineralPlanWanted = computed(() => {
  const sourcing = sourcingStore.sourcing
  if (sourcing === null || sourcing.id !== props.projectId) return sourcingStore.error !== null
  return sourcing.hasMinerals
})
</script>

<template>
  <div class="relative rounded-xl" :class="{ 'hud-updated': updated }">
    <SourcingToActBlock
      :project-id="projectId"
      :can-place="isOwnerOrAdmin"
      @show-materials="showMaterialsToAct"
      @show-containers="showContainers"
    />

    <!-- BOM description -->
    <p class="text-xs text-slate-500 mb-4">
      {{ t('groupIndustry.detail.leafMaterials', { count: project.items.length }) }}
      (<template v-for="(item, idx) in project.items" :key="item.typeId">
        <span class="text-slate-400">{{ item.typeName }}</span> x{{ item.runs }}<template v-if="idx < project.items.length - 1">, </template>
      </template>)
      <template v-if="project.blacklistGroupIds.length > 0">
        &middot; <span class="text-amber-400/60">{{ t('groupIndustry.detail.blacklistedCategories', project.blacklistGroupIds.length) }}</span>
      </template>
      &middot; <span class="text-slate-400">{{ t('groupIndustry.bom.jobsOnProduction') }}</span>
    </p>

    <ProjectPrepareBlock v-slot="{ folded, foldable, expand, fold }" :status="project.status">
      <ProjectStartupChoices
        :key="startupChoicesRevision"
        :project-id="projectId"
        :status="project.status"
        :can-edit="isOwnerOrAdmin"
        :folded="folded"
        :foldable="foldable"
        @expand="expand"
        @fold="fold"
      />

      <template v-if="!folded">
        <ProjectBlacklistEditor
          :project-id="projectId"
          :status="project.status"
          :can-edit="isOwnerOrAdmin"
          :blacklist-group-ids="project.blacklistGroupIds"
          :blacklist-type-ids="project.blacklistTypeIds"
          @saved="emit('blacklist-saved')"
        />

        <ProjectInventionExclusionToggle
          :project-id="projectId"
          :status="project.status"
          :can-edit="isOwnerOrAdmin"
          :excludes-invention="project.excludesInvention"
          @saved="emit('invention-exclusion-saved')"
        />
      </template>
    </ProjectPrepareBlock>

    <IntermediateStockProposal
      v-if="(isOwner || isAcceptedMember) && !isCompleted"
      :project-id="projectId"
      :project-status="project.status"
      @validated="emit('contribution-submitted')"
    />

    <T2BlueprintCopyProposal
      v-if="isOwner && !isCompleted"
      :project-id="projectId"
      :project-status="project.status"
      @declared="emit('contribution-submitted')"
    />

    <SourcingAnchors :nav-label="t('groupIndustry.sourcingAnchors.label')" :anchors="anchors" :active-id="activeId" @jump="jumpTo" />

    <!-- Materials Table -->
    <BomTable v-model:filter="materialFilter" @contribute="emit('contribute', $event)" />

    <CollapsibleSourcing
      v-if="cockpitAnswered"
      :complete="sourcingComplete"
      :collapsed="sourcingCollapsed"
      :material-count="projectStore.materials.length"
      @toggle="toggleSourcing"
      @open-chain="emit('open-chain')"
    >
      <template v-for="panel in panels" :key="panel.id">
        <SourcingFoldPanel
          v-show="panel.visible"
          :anchor-id="panel.anchorId"
          :title="panel.title"
          :summary="panel.summary"
          :open="isPanelOpen(panel.id, panel.defaultOpen)"
          :warn="panel.warn"
          @toggle="togglePanel(panel.id, panel.defaultOpen)"
        >
          <MaterialSourcing v-if="panel.id === 'where-to-buy'" :project-id="projectId" />
          <ProjectPurchasesToDeliver
            v-else-if="panel.id === 'purchases'"
            :project-id="projectId"
            :can-edit="isOwnerOrAdmin"
            @edit-containers="emit('edit-containers')"
          />
          <ProjectCourier v-else-if="panel.id === 'courier'" :project-id="projectId" />
          <ContainerBanner
            v-else-if="project.containerNames.length > 0"
            :container-names="project.containerNames"
            :project-id="projectId"
            :can-verify="isOwnerOrAdmin"
          />
        </SourcingFoldPanel>
        <MineralPlanPanel v-if="panel.id === 'where-to-buy' && mineralPlanWanted" :project-id="projectId" :can-choose="isOwnerOrAdmin" />
      </template>
    </CollapsibleSourcing>

    <ProjectSurplus v-if="isCompleted && !showSettlementBlock" :project-id="projectId" class="mt-6" />
  </div>
</template>
