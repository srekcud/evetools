<script setup lang="ts">
import { computed, toRef } from 'vue'
import { useI18n } from 'vue-i18n'
import BomTable from '@/components/group-industry/BomTable.vue'
import CollapsibleSourcing from '@/components/group-industry/CollapsibleSourcing.vue'
import ContainerBanner from '@/components/group-industry/ContainerBanner.vue'
import IntermediateStockProposal from '@/components/group-industry/IntermediateStockProposal.vue'
import MaterialSourcing from '@/components/group-industry/MaterialSourcing.vue'
import MineralPlanPanel from '@/components/group-industry/MineralPlanPanel.vue'
import MissingContainerStations from '@/components/group-industry/MissingContainerStations.vue'
import ProjectBlacklistEditor from '@/components/group-industry/ProjectBlacklistEditor.vue'
import ProjectCourier from '@/components/group-industry/ProjectCourier.vue'
import ProjectInventionExclusionToggle from '@/components/group-industry/ProjectInventionExclusionToggle.vue'
import ProjectPrepareBlock from '@/components/group-industry/ProjectPrepareBlock.vue'
import ProjectPurchasesToDeliver from '@/components/group-industry/ProjectPurchasesToDeliver.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import ProjectStartupChoices from '@/components/group-industry/ProjectStartupChoices.vue'
import ProjectSurplus from '@/components/group-industry/ProjectSurplus.vue'
import T2BlueprintCopyProposal from '@/components/group-industry/T2BlueprintCopyProposal.vue'
import { useGroupIndustryDetailSourcing } from '@/composables/useGroupIndustryDetailSourcing'
import { useGroupMaterialSourcingStore } from '@/stores/group-industry/materialSourcing'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, GroupProject } from '@/stores/group-industry/types'

const props = defineProps<{
  project: GroupProject
  projectId: string
  open: boolean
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
  toggle: []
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

const mineralPlanWanted = computed(() => {
  const sourcing = sourcingStore.sourcing
  if (sourcing === null || sourcing.id !== props.projectId) return sourcingStore.error !== null
  return sourcing.hasMinerals
})
const materialsCount = computed(() => t('groupIndustry.detail.itemsCount', projectStore.materials.length))
</script>

<template>
  <ProjectSection
    section-key="bom"
    :open="open"
    @toggle="emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.sourcing') }}</template>
    <template #badge>
      <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-slate-700 text-slate-400">{{ materialsCount }}</span>
    </template>
    <div class="relative rounded-xl" :class="{ 'hud-updated': updated }">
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

      <ProjectPrepareBlock :status="project.status">
        <ProjectStartupChoices
          :key="startupChoicesRevision"
          :project-id="projectId"
          :status="project.status"
          :can-edit="isOwnerOrAdmin"
        />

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

      <!-- Materials Table -->
      <BomTable @contribute="emit('contribute', $event)" />

      <CollapsibleSourcing
        v-if="cockpitAnswered"
        :complete="sourcingComplete"
        :collapsed="sourcingCollapsed"
        :material-count="projectStore.materials.length"
        @toggle="toggleSourcing"
        @open-chain="emit('open-chain')"
      >
        <MaterialSourcing :project-id="projectId" />

        <MineralPlanPanel v-if="mineralPlanWanted" :project-id="projectId" :can-choose="isOwnerOrAdmin" />

        <ProjectPurchasesToDeliver
          :project-id="projectId"
          :can-edit="isOwnerOrAdmin"
          @edit-containers="emit('edit-containers')"
        />

        <ProjectCourier :project-id="projectId" />

        <MissingContainerStations
          :project-id="projectId"
          :container-names="project.containerNames"
          :can-place="isOwnerOrAdmin"
        />

        <ContainerBanner
          v-if="project.containerNames.length > 0"
          :container-names="project.containerNames"
          :project-id="projectId"
          :can-verify="isOwnerOrAdmin"
        />
      </CollapsibleSourcing>

      <ProjectSurplus v-if="isCompleted && !showSettlementBlock" :project-id="projectId" class="mt-6" />
    </div>
  </ProjectSection>
</template>
