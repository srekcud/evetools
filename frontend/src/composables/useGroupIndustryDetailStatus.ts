import { computed, ref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupSettlementStore } from '@/stores/group-industry/settlement'
import type { GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'
import { useSyncStore } from '@/stores/sync'
import { useAnnouncer } from '@/composables/useAnnouncer'
import { headerStatuses } from '@/views/GroupIndustry/nextProjectStatus'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'
import { PROJECTS_HOME } from '@/views/GroupIndustry/projectsHome'

interface DetailStatusOptions {
  projectId: Readonly<Ref<string>>
  project: Readonly<Ref<GroupProject | null>>
  activeTab: Ref<ProjectDetailTab | null>
  loadCockpit: (id: string) => Promise<void>
}

export function useGroupIndustryDetailStatus({ projectId, project, activeTab, loadCockpit }: DetailStatusOptions) {
  const { t } = useI18n()
  const router = useRouter()
  const projectStore = useGroupProjectStore()
  const settlementStore = useGroupSettlementStore()
  const syncStore = useSyncStore()
  const { announce } = useAnnouncer()

  // Delete confirm state
  const showDeleteConfirm = ref(false)
  const isDeleting = ref(false)

  const showCompleteConfirm = ref(false)
  const showSellingConfirm = ref(false)
  const showStartConfirm = ref(false)
  const isAdvancingStatus = ref(false)
  const statusError = ref<string | null>(null)
  const pendingStatus = ref<GroupProjectStatus | null>(null)

  const headerStatusError = computed(() => (
    statusError.value && !showCompleteConfirm.value && !showSellingConfirm.value && !showStartConfirm.value ? statusError.value : null
  ))
  const nextStatuses = computed(() => (project.value
    ? headerStatuses(project.value.status, project.value.private, null, project.value.personalUse)
    : []))

  function requestNextStatus(target: GroupProjectStatus): void {
    statusError.value = null
    pendingStatus.value = target
    if (target === 'completed') {
      settlementStore.fetchForProject(projectId.value)
      showCompleteConfirm.value = true
      return
    }
    if (target === 'selling') {
      showSellingConfirm.value = true
      return
    }
    if (target === 'in_progress' && project.value?.status === 'draft') {
      showStartConfirm.value = true
      return
    }
    advanceStatus()
  }

  function openTabFromClosingChecks(tab: ProjectDetailTab): void {
    showCompleteConfirm.value = false
    activeTab.value = tab
  }

  async function advanceStatus(): Promise<void> {
    if (!pendingStatus.value) return
    isAdvancingStatus.value = true
    statusError.value = null
    try {
      await projectStore.updateProject(projectId.value, { status: pendingStatus.value })
      showCompleteConfirm.value = false
      showSellingConfirm.value = false
      showStartConfirm.value = false
      if (pendingStatus.value === 'completed') activeTab.value = 'distribution'
      if (!syncStore.isConnected) await loadCockpit(projectId.value)
    } catch (e) {
      statusError.value = e instanceof Error ? e.message : t('groupIndustry.detail.editError')
    }
    isAdvancingStatus.value = false
  }

  async function handleDeleteProject(): Promise<void> {
    isDeleting.value = true
    await projectStore.deleteProject(projectId.value)
    if (projectStore.error) {
      announce(projectStore.error, 'assertive')
    } else {
      announce(t('groupIndustry.toasts.projectDeleted'))
      router.push(PROJECTS_HOME)
    }
    isDeleting.value = false
  }

  return {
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
  }
}
