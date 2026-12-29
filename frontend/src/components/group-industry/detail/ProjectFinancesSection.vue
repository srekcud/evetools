<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import DistributionTable from '@/components/group-industry/DistributionTable.vue'
import FinancialCascade from '@/components/group-industry/FinancialCascade.vue'
import FinancialSummary from '@/components/group-industry/FinancialSummary.vue'
import ProjectDiscordRecap from '@/components/group-industry/ProjectDiscordRecap.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import ProjectTransfers from '@/components/group-industry/ProjectTransfers.vue'
import SellForecastCard from '@/components/group-industry/SellForecastCard.vue'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import type { GroupProject } from '@/stores/group-industry/types'

defineProps<{
  project: GroupProject
  projectId: string
  open: boolean
  updated: boolean
  showSettlementBlock: boolean
  isWorkedOnAlone: boolean
}>()

defineEmits<{ toggle: [] }>()

const { t } = useI18n()
const distributionStore = useGroupDistributionStore()
</script>

<template>
  <ProjectSection
    section-key="distribution"
    :open="open"
    @toggle="$emit('toggle')"
  >
    <template #title>{{ t('groupIndustry.tabs.finances') }}</template>
    <div class="relative rounded-xl" :class="{ 'hud-updated': updated }">
      <div v-if="distributionStore.loadingDistribution && !distributionStore.distribution" data-testid="distribution-loading" class="flex items-center gap-3 text-sm text-slate-400 mb-8">
        <LoadingSpinner size="sm" />
        <span>{{ t('common.status.loading') }}</span>
      </div>
      <template v-else>
        <FinancialCascade v-if="!showSettlementBlock" />
        <FinancialSummary v-if="!project.personalUse" />
        <SellForecastCard v-if="!project.personalUse" :project-id="projectId" />
        <DistributionTable v-if="!showSettlementBlock && !isWorkedOnAlone && !project.personalUse" />
        <ProjectTransfers v-if="!showSettlementBlock && !isWorkedOnAlone && !project.personalUse" :project-id="projectId" />
        <ProjectDiscordRecap v-if="!showSettlementBlock" class="mt-8" />
      </template>
    </div>
  </ProjectSection>
</template>
