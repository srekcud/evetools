<script setup lang="ts">
import { ref, computed, onMounted, nextTick, useTemplateRef } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupInventionStore } from '@/stores/group-industry/invention'
import { useGroupActivityStore } from '@/stores/group-industry/activity'
import { useGroupCompanionStore } from '@/stores/group-industry/companion'
import { useGroupChainStore } from '@/stores/group-industry/chain'
import { useGroupTransportLegsStore } from '@/stores/group-industry/transportLegs'
import { useGroupT2BlueprintCopyProposalStore } from '@/stores/group-industry/t2BlueprintCopyProposal'
import { useSyncStore } from '@/stores/sync'
import { useBulkMarketChoice } from '@/composables/useBulkMarketChoice'
import { useToast } from '@/composables/useToast'
import { useOngoingProjectChoices } from '@/composables/useOngoingProjectChoices'
import { useGroupIndustryDetailRoles } from '@/composables/useGroupIndustryDetailRoles'
import { useGroupIndustryDetailMembers } from '@/composables/useGroupIndustryDetailMembers'
import { useGroupIndustryDetailTabs } from '@/composables/useGroupIndustryDetailTabs'
import { useGroupIndustryDetailFlowData } from '@/composables/useGroupIndustryDetailFlowData'
import { useGroupIndustryDetailIskBand } from '@/composables/useGroupIndustryDetailIskBand'
import { useGroupIndustryDetailRefresh } from '@/composables/useGroupIndustryDetailRefresh'
import { useGroupIndustryDetailContribute } from '@/composables/useGroupIndustryDetailContribute'
import { useGroupIndustryDetailEdit } from '@/composables/useGroupIndustryDetailEdit'
import { useGroupIndustryDetailStatus } from '@/composables/useGroupIndustryDetailStatus'
import ContributeModal from '@/components/group-industry/ContributeModal.vue'
import { projectDisplayNameOf } from '@/components/group-industry/projectDisplayName'
import ProjectIskBand from '@/components/group-industry/ProjectIskBand.vue'
import ProjectInventionView from '@/components/group-industry/ProjectInventionView.vue'
import ProjectSettlementBlock from '@/components/group-industry/ProjectSettlementBlock.vue'
import ProjectTransportSection from '@/components/group-industry/ProjectTransportSection.vue'
import ProjectPlanBanner from '@/components/group-industry/ProjectPlanBanner.vue'
import ProjectPriceAlertBanner from '@/components/group-industry/ProjectPriceAlertBanner.vue'
import ProjectQuickSwitch from '@/components/group-industry/ProjectQuickSwitch.vue'
import SaveProjectTemplateModal from '@/components/group-industry/SaveProjectTemplateModal.vue'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import ProjectDetailHeader from '@/components/group-industry/detail/ProjectDetailHeader.vue'
import ProjectFlowSection from '@/components/group-industry/detail/ProjectFlowSection.vue'
import ProjectSourcingSection from '@/components/group-industry/detail/ProjectSourcingSection.vue'
import ProjectContributionsSection from '@/components/group-industry/detail/ProjectContributionsSection.vue'
import ProjectFinancesSection from '@/components/group-industry/detail/ProjectFinancesSection.vue'
import ProjectSalesSection from '@/components/group-industry/detail/ProjectSalesSection.vue'
import ProjectChainSection from '@/components/group-industry/detail/ProjectChainSection.vue'
import ProjectInventionSection from '@/components/group-industry/detail/ProjectInventionSection.vue'
import ProjectJournalSection from '@/components/group-industry/detail/ProjectJournalSection.vue'
import ProjectTeamSection from '@/components/group-industry/detail/ProjectTeamSection.vue'
import ProjectEditModal from '@/components/group-industry/detail/ProjectEditModal.vue'
import ProjectStatusConfirmModals from '@/components/group-industry/detail/ProjectStatusConfirmModals.vue'
import { reservedLineIdsOfMine } from '@/components/group-industry/reservedLineIds'
import { projectRefusalMessage } from '@/utils/projectRefusal'
import { PROJECTS_HOME } from './projectsHome'

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const projectStore = useGroupProjectStore()
const chainStore = useGroupChainStore()
const t2ProposalStore = useGroupT2BlueprintCopyProposalStore()
const transportLegsStore = useGroupTransportLegsStore()
const inventionStore = useGroupInventionStore()
const activityStore = useGroupActivityStore()
const companionStore = useGroupCompanionStore()
const syncStore = useSyncStore()
const { showToast } = useToast()

const projectId = computed(() => route.params.id as string)
const project = computed(() => projectStore.currentProject)

const { isOwnerOrAdmin, isOwner, isAcceptedMember, isCompleted, canRecordSales, showSettlementBlock } = useGroupIndustryDetailRoles(project)
const markableNodeIds = computed(() => (isCompleted.value ? [] : reservedLineIdsOfMine(projectStore.bomItems)))
const planErrorMessage = computed(() => (project.value?.planError ? projectRefusalMessage(project.value.planError, t) : null))
const projectDisplayName = computed(() => {
  return project.value ? projectDisplayNameOf(project.value) : ''
})

const { loadMembers, isWorkedOnAlone, isTeamUnknownOnSoloProject } = useGroupIndustryDetailMembers(project)
const { openTab, activeTab, orderedTabs, sectionsRoot, toggleSection } = useGroupIndustryDetailTabs({ project, isWorkedOnAlone, isTeamUnknownOnSoloProject })

const financesOpenAtMount = openTab.value === 'distribution'
const flowSection = useTemplateRef<InstanceType<typeof ProjectFlowSection>>('flowSection')
const { flowLoaded, flowNow, transportShown, transportCollapsed, toggleTransport, refreshFlow, startSecondaryReads } = useGroupIndustryDetailFlowData({
  projectId,
  project,
  refreshCardDetail: () => flowSection.value?.refreshCardDetail() ?? [],
  financesOpenAtMount,
})
const { iskBand } = useGroupIndustryDetailIskBand({ projectId, project, flowLoaded })
const bulkMarketChoice = useBulkMarketChoice(() => projectId.value, id => Promise.all(refreshFlow(id)))

const containerCount = computed(() => projectStore.currentProject?.containerNames.length ?? 0)
const { cockpit, cockpitAnswered, loadCockpit, projectUpdated, refreshGroupProject } = useGroupIndustryDetailRefresh({
  projectId,
  activeTab,
  canRecordSales,
  showSettlementBlock,
  containerCount,
  loadMembers,
  refreshFlow,
  financesOpenAtMount,
})
const purchasesToDeliverCount = computed(() => cockpit.value?.purchasesToDeliverCount ?? null)
const purchasesToDeliverUnknownCount = computed(() => cockpit.value?.purchasesToDeliverUnknownCount ?? null)

const { showContributeModal, prefilledBomItem, openContributeModal, openContributionOfQuery, onContributionSubmitted } = useGroupIndustryDetailContribute({ projectId, activeTab, loadCockpit })
const { showEditModal, editForm, isEditSaving, editError, editFeesUnknown, currentSellStructure, openEditModal, handleEditSave } = useGroupIndustryDetailEdit(projectId, project, () => {
  void refreshGroupProject.bom(projectId.value)
  void refreshGroupProject.cockpit(projectId.value)
})
const {
  showDeleteConfirm,
  isDeleting,
  showCompleteConfirm,
  showSellingConfirm,
  showStartConfirm,
  isAdvancingStatus,
  statusError,
  headerStatusError,
  nextStatuses,
  requestNextStatus,
  openTabFromClosingChecks,
  advanceStatus,
  handleDeleteProject,
} = useGroupIndustryDetailStatus({ projectId, project, activeTab, loadCockpit })

const showSaveTemplateModal = ref(false)
const editModal = useTemplateRef<InstanceType<typeof ProjectEditModal>>('editModal')
const startupChoicesRevision = ref(0)
const { choices: ongoingProjects, load: loadOngoingProjects } = useOngoingProjectChoices()

onMounted(async () => {
  const mountedProjectId = projectId.value
  void loadOngoingProjects()
  void syncStore.ensureGroupProjectSubscribed(mountedProjectId)
  const projectRead = projectStore.fetchProjectDetail(mountedProjectId)
  const bomRead = projectStore.fetchBom(mountedProjectId)
  const cockpitRead = loadCockpit(mountedProjectId)
  void Promise.allSettled([projectRead]).then(() => startSecondaryReads(mountedProjectId))
  await Promise.all([
    projectRead,
    bomRead,
    cockpitRead,
    loadMembers(mountedProjectId),
    inventionStore.fetchInvention(mountedProjectId, null),
  ])
  if (activeTab.value === 'journal') {
    await activityStore.fetchActivity(mountedProjectId)
  }
  openContributionOfQuery()
})

function reviewSetup(): void {
  const query = project.value?.status === 'draft' ? {} : { edit: 'stations' }
  void router.push({ name: 'industry-project-setup', params: { id: projectId.value }, query })
}

function goBack(): void {
  router.push(PROJECTS_HOME)
}

function openProject(id: string): void {
  router.push({ name: 'industry-project', params: { id } })
}

function openCompanion(): void {
  companionStore.open(projectId.value)
}

async function openEditModalOnContainers(): Promise<void> {
  openEditModal()
  await nextTick()
  editModal.value?.focusContainerNames()
}

function handleLeaveProject(): void {
  showToast(t('groupIndustry.members.leaveSuccess'), 'success')
  router.push(PROJECTS_HOME)
}

function onBlacklistSaved(): void {
  startupChoicesRevision.value++
  if (syncStore.isConnected) return
  projectStore.fetchBom(projectId.value)
  loadCockpit(projectId.value)
}

function onMarked(): void {
  if (syncStore.isConnected) return
  void refreshGroupProject.cockpit(projectId.value)
}

function onInventionExclusionSaved(): void {
  onBlacklistSaved()
  t2ProposalStore.fetchProposal(projectId.value)
}

function onBuyOrBuildSwitched(): void {
  onBlacklistSaved()
  chainStore.fetchChain(projectId.value)
}
</script>

<template>
  <MainLayout>
    <!-- Loading -->
    <div v-if="projectStore.loading && !project" class="flex items-center justify-center py-20">
      <svg class="w-8 h-8 animate-spin text-cyan-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
      </svg>
    </div>

    <div v-else-if="project">
      <IndustryModuleTabs active="projects" />

      <!-- Breadcrumb -->
      <div class="mb-4">
        <div class="flex items-center gap-2 text-sm">
          <button @click="goBack" class="text-slate-500 hover:text-slate-300 transition-colors flex items-center gap-1" :aria-label="t('common.actions.back')">
            <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7" /></svg>
          </button>
          <button @click="goBack" class="text-slate-500 hover:text-slate-300 transition-colors cursor-pointer">
            {{ t('groupIndustry.title') }}
          </button>
          <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" /></svg>
          <span class="text-slate-300">{{ projectDisplayName }}</span>
          <ProjectQuickSwitch :projects="ongoingProjects" :current-project-id="projectId" @select="openProject" />
        </div>
      </div>

      <ProjectPlanBanner
        :status="project.planStatus"
        :error="planErrorMessage"
        :can-review="isOwnerOrAdmin && !isCompleted"
        @review="reviewSetup"
      />

      <div data-testid="project-content" :inert="project.planStatus === 'computing'">
      <ProjectDetailHeader
        :project="project"
        :display-name="projectDisplayName"
        :active-tab="activeTab"
        :is-owner-or-admin="isOwnerOrAdmin"
        :is-accepted-member="isAcceptedMember"
        :is-completed="isCompleted"
        :is-worked-on-alone="isWorkedOnAlone"
        :next-statuses="nextStatuses"
        :is-advancing-status="isAdvancingStatus"
        :status-error="headerStatusError"
        @request-status="requestNextStatus"
        @open-companion="openCompanion"
        @save-template="showSaveTemplateModal = true"
        @edit="openEditModal"
        @delete="showDeleteConfirm = true"
      />

      <ProjectPriceAlertBanner v-if="cockpit !== null && cockpit.priceAlert !== null" :price-alert="cockpit.priceAlert" @view-sales="activeTab = 'sales'" />
      <p v-if="cockpit === null && projectStore.cockpitError" class="mb-6 text-xs text-slate-500">
        {{ t('groupIndustry.cockpit.unavailable') }}
      </p>

      <ProjectIskBand v-if="flowLoaded" :band="iskBand" />

      <ProjectFlowSection
        ref="flowSection"
        :project-id="projectId"
        :project="project"
        :flow-loaded="flowLoaded"
        :flow-now="flowNow"
        :is-owner-or-admin="isOwnerOrAdmin"
        :is-accepted-member="isAcceptedMember"
        :is-completed="isCompleted"
        :can-record-sales="canRecordSales"
        :choosing-markets="bulkMarketChoice.saving.value"
        :market-choice-error="bulkMarketChoice.error.value"
        @open-tab="activeTab = $event"
        @choose-market="bulkMarketChoice.choose"
        @switched="onBuyOrBuildSwitched"
      />

      <ProjectInventionView :project-id="projectId" :bom-items="projectStore.bomItems" :now="flowNow" />

      <ProjectTransportSection
        v-if="transportShown"
        :legs="transportLegsStore.legs"
        :loading="transportLegsStore.loading"
        :now="flowNow"
        :collapsed="transportCollapsed"
        class="mb-6"
        @toggle="toggleTransport"
      />

      <ProjectSettlementBlock
        v-if="showSettlementBlock"
        :project-id="projectId"
        :can-manage="isOwnerOrAdmin"
        :can-close="isOwnerOrAdmin && project?.status === 'selling'"
        :show-transfers="!isWorkedOnAlone"
        class="mb-6"
        @close="requestNextStatus('completed')"
      />

      <div ref="sectionsRoot" class="space-y-2">
        <template v-for="tab in orderedTabs" :key="tab">
          <ProjectSourcingSection
            v-if="tab === 'bom'"
            :project="project"
            :project-id="projectId"
            :open="activeTab === 'bom'"
            :updated="projectUpdated"
            :is-owner="isOwner"
            :is-owner-or-admin="isOwnerOrAdmin"
            :is-accepted-member="isAcceptedMember"
            :is-completed="isCompleted"
            :show-settlement-block="showSettlementBlock"
            :purchases-to-deliver-count="purchasesToDeliverCount"
            :purchases-to-deliver-unknown-count="purchasesToDeliverUnknownCount"
            :cockpit-answered="cockpitAnswered"
            :startup-choices-revision="startupChoicesRevision"
            @toggle="toggleSection('bom')"
            @contribute="openContributeModal"
            @open-chain="activeTab = 'chain'"
            @edit-containers="openEditModalOnContainers"
            @blacklist-saved="onBlacklistSaved"
            @invention-exclusion-saved="onInventionExclusionSaved"
            @contribution-submitted="onContributionSubmitted"
          />

          <ProjectContributionsSection
            v-else-if="tab === 'contributions'"
            :project-id="projectId"
            :open="activeTab === 'contributions'"
            :updated="projectUpdated"
            :is-owner-or-admin="isOwnerOrAdmin"
            :is-completed="isCompleted"
            :pending-contribution-count="project.pendingContributionCount ?? null"
            @toggle="toggleSection('contributions')"
            @contribute="openContributeModal()"
          />

          <ProjectFinancesSection
            v-else-if="tab === 'distribution'"
            :project="project"
            :project-id="projectId"
            :open="activeTab === 'distribution'"
            :updated="projectUpdated"
            :show-settlement-block="showSettlementBlock"
            :is-worked-on-alone="isWorkedOnAlone"
            @toggle="toggleSection('distribution')"
          />

          <ProjectSalesSection
            v-else-if="tab === 'sales'"
            :project-id="projectId"
            :open="activeTab === 'sales'"
            :updated="projectUpdated"
            :is-owner-or-admin="isOwnerOrAdmin"
            :can-record-sales="canRecordSales"
            :is-completed="isCompleted"
            @toggle="toggleSection('sales')"
          />

          <ProjectChainSection
            v-else-if="tab === 'chain'"
            :project-id="projectId"
            :open="activeTab === 'chain'"
            :excludes-invention="project.excludesInvention"
            :can-mark="isOwnerOrAdmin && !isCompleted"
            :markable-node-ids="markableNodeIds"
            :can-match-jobs="isOwner"
            :can-recalculate-plan="isOwner && !isCompleted"
            :can-link-jobs="isAcceptedMember"
            @toggle="toggleSection('chain')"
            @marked="onMarked"
            @contribute="openContributeModal"
            @open-sourcing="activeTab = 'bom'"
          />

          <ProjectInventionSection
            v-else-if="tab === 'invention'"
            :project-id="projectId"
            :open="activeTab === 'invention'"
            :can-edit="isOwnerOrAdmin && !isCompleted"
            @toggle="toggleSection('invention')"
            @applied="onBlacklistSaved"
          />

          <ProjectJournalSection
            v-else-if="tab === 'journal'"
            :open="activeTab === 'journal'"
            @toggle="toggleSection('journal')"
          />

          <ProjectTeamSection
            v-else-if="tab === 'members'"
            :project="project"
            :project-id="projectId"
            :open="activeTab === 'members'"
            :updated="projectUpdated"
            :is-owner-or-admin="isOwnerOrAdmin"
            :is-owner="isOwner"
            @toggle="toggleSection('members')"
            @left="handleLeaveProject"
          />
        </template>
      </div>
      </div>
    </div>

    <!-- Error -->
    <div v-else-if="projectStore.error" class="text-center py-20">
      <p class="text-red-400 text-sm">{{ projectStore.error }}</p>
      <button @click="goBack" class="mt-4 text-sm text-slate-400 hover:text-cyan-400 transition-colors">
        &larr; {{ t('groupIndustry.detail.backToList') }}
      </button>
    </div>

    <!-- Contribute Modal -->
    <ContributeModal
      :show="showContributeModal"
      :project-id="projectId"
      :prefilled-bom-item="prefilledBomItem"
      @close="showContributeModal = false"
      @submitted="onContributionSubmitted"
    />

    <SaveProjectTemplateModal
      v-if="project"
      :show="showSaveTemplateModal"
      :project-id="projectId"
      :default-name="projectDisplayName"
      @close="showSaveTemplateModal = false"
      @saved="showSaveTemplateModal = false"
    />

    <ProjectEditModal
      ref="editModal"
      v-model:form="editForm"
      :show="showEditModal"
      :is-saving="isEditSaving"
      :error="editError"
      :fees-unknown="editFeesUnknown"
      :is-completed="isCompleted"
      :current-sell-structure="currentSellStructure"
      @close="showEditModal = false"
      @save="handleEditSave"
    />

    <ConfirmModal
      :show="showDeleteConfirm"
      :title="t('groupIndustry.detail.deleteConfirm.title')"
      :message="t('groupIndustry.detail.deleteConfirm.message', { name: project?.name })"
      :confirm-label="t('common.actions.delete')"
      :is-loading="isDeleting"
      @confirm="handleDeleteProject"
      @cancel="showDeleteConfirm = false"
    >
      <p v-if="projectStore.error" class="mt-3 text-sm text-red-400">{{ projectStore.error }}</p>
    </ConfirmModal>

    <ProjectStatusConfirmModals
      v-model:complete="showCompleteConfirm"
      v-model:selling="showSellingConfirm"
      v-model:start="showStartConfirm"
      :project="project"
      :is-advancing="isAdvancingStatus"
      :status-error="statusError"
      @confirm="advanceStatus"
      @open-tab="openTabFromClosingChecks"
    />
  </MainLayout>
</template>
