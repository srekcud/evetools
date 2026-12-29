<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import ProductionChain from '@/components/group-industry/ProductionChain.vue'
import ProjectResearch from '@/components/group-industry/ProjectResearch.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import ProjectStructureHealth from '@/components/group-industry/ProjectStructureHealth.vue'
import type { BomItem } from '@/stores/group-industry/types'

defineProps<{
  projectId: string
  open: boolean
  excludesInvention: boolean
  canMark: boolean
  canMatchJobs: boolean
  canLinkJobs: boolean
  markableNodeIds: string[]
}>()

const emit = defineEmits<{
  toggle: []
  marked: []
  contribute: [bomItem?: BomItem]
  'open-sourcing': []
}>()

const { t } = useI18n()
</script>

<template>
  <ProjectSection
    section-key="chain"
    :open="open"
    @toggle="emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.chain') }}</template>
    <div class="relative rounded-xl space-y-6">
      <div data-testid="project-jobs-section">
        <ProductionChain
          :project-id="projectId"
          :excludes-invention="excludesInvention"
          :can-mark="canMark"
          :markable-node-ids="markableNodeIds"
          :can-match-jobs="canMatchJobs"
          :can-link-jobs="canLinkJobs"
          @marked="emit('marked')"
          @contribute="emit('contribute', $event)"
          @open-sourcing="emit('open-sourcing')"
        />
      </div>
      <ProjectResearch :project-id="projectId" />
      <ProjectStructureHealth :project-id="projectId" />
    </div>
  </ProjectSection>
</template>
