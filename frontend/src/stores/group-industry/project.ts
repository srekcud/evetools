import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { apiRequest } from '@/services/api'
import { useKeptAnswer } from '@/composables/useKeptAnswer'
import {
  INDUSTRY_MY_PROJECTS_ENDPOINT,
  INDUSTRY_PROJECTS_AVAILABLE_ENDPOINT,
  INDUSTRY_PROJECTS_OVERVIEW_ENDPOINT,
} from '@/services/keptEndpoints'
import { createSharedInFlightReads, type SharedReadOptions } from './sharedInFlightReads'
import type {
  AllocateAllUnclaimedStockInput,
  AllocateAllUnclaimedStockResult,
  AllocateUnclaimedStockInput,
  GroupMember,
  GroupProject,
  ProjectOverview,
  BomItem,
  ContainerVerification,
  CorporationAssetsRefresh,
  CreateGroupProjectInput,
  MatchJobsFailures,
  MatchJobsResult,
  AvailableJob,
  PurchaseSuggestions,
  CreatePurchaseInput,
  ProjectCockpit,
  UpdateGroupProjectInput,
  WalletRefreshResult,
} from './types'

function createLatestRequest(): { begin: () => number, isLatest: (request: number) => boolean } {
  let latest = 0
  return { begin: () => ++latest, isLatest: request => request === latest }
}

export const useGroupProjectStore = defineStore('group-project', () => {
  const shareRead = createSharedInFlightReads()
  const latestProjectDetailRequest = createLatestRequest()
  const latestBomRequest = createLatestRequest()
  const latestCockpitRequest = createLatestRequest()
  const latestContainerVerificationRequest = createLatestRequest()
  let containerVerificationProjectId: string | null = null
  const myProjects = ref<GroupProject[]>([])
  const availableProjects = ref<GroupProject[]>([])
  const projectOverviews = ref<ProjectOverview[]>([])
  const projectOverviewsError = ref<string | null>(null)
  const currentProject = ref<GroupProject | null>(null)
  const bomItems = ref<BomItem[]>([])
  const containerVerification = ref<ContainerVerification[]>([])
  const containerVerificationFailed = ref(false)
  const loading = ref(false)
  const bomLoading = ref(false)
  const error = ref<string | null>(null)
  const cockpit = ref<ProjectCockpit | null>(null)
  const cockpitError = ref<string | null>(null)

  // BOM computed filters
  const materials = computed(() => bomItems.value.filter(i => !i.isJob))
  const jobs = computed(() => bomItems.value.filter(i => i.isJob))
  const blueprintJobs = computed(() => jobs.value.filter(j => j.jobGroup === 'blueprint'))
  const componentJobs = computed(() => jobs.value.filter(j => j.jobGroup === 'component'))
  const finalJobs = computed(() => jobs.value.filter(j => j.jobGroup === 'final'))

  const keptMyProjects = useKeptAnswer<GroupProject[]>(
    answer => {
      myProjects.value = answer
    },
    () => {
      myProjects.value = []
    },
  )

  const keptOverviews = useKeptAnswer<ProjectOverview[]>(
    answer => {
      projectOverviews.value = answer
    },
    () => {
      projectOverviews.value = []
    },
  )

  const keptAvailable = useKeptAnswer<GroupProject[]>(
    answer => {
      availableProjects.value = answer
    },
    () => {
      availableProjects.value = []
    },
  )

  const isShowingKeptGroupList = computed(() =>
    keptMyProjects.isShowingKept.value || keptOverviews.isShowingKept.value || keptAvailable.isShowingKept.value
  )

  function showKeptAnswer(): void {
    if (myProjects.value.length === 0) keptMyProjects.showKept(INDUSTRY_MY_PROJECTS_ENDPOINT)
  }

  function showKeptOverviews(): void {
    if (projectOverviews.value.length === 0) keptOverviews.showKept(INDUSTRY_PROJECTS_OVERVIEW_ENDPOINT)
  }

  function showKeptAvailable(): void {
    if (availableProjects.value.length === 0) keptAvailable.showKept(INDUSTRY_PROJECTS_AVAILABLE_ENDPOINT)
  }

  function dropKeptGroupList(): void {
    if (keptMyProjects.isShowingKept.value) {
      myProjects.value = []
      keptMyProjects.dismiss()
    }
    if (keptOverviews.isShowingKept.value) {
      projectOverviews.value = []
      keptOverviews.dismiss()
    }
    if (keptAvailable.isShowingKept.value) {
      availableProjects.value = []
      keptAvailable.dismiss()
    }
  }

  async function fetchMyProjects(): Promise<string | null> {
    loading.value = true
    error.value = null
    let failure: string | null = null
    try {
      await keptMyProjects.reread(INDUSTRY_MY_PROJECTS_ENDPOINT)
    } catch (e) {
      failure = e instanceof Error ? e.message : 'Failed to fetch projects'
      error.value = failure
    } finally {
      loading.value = false
    }
    return failure
  }

  async function fetchProjectOverviews(): Promise<void> {
    projectOverviewsError.value = null
    try {
      await keptOverviews.reread(INDUSTRY_PROJECTS_OVERVIEW_ENDPOINT)
    } catch (e) {
      projectOverviews.value = []
      projectOverviewsError.value = e instanceof Error ? e.message : 'Failed to fetch the projects overview'
    }
  }

  async function fetchAvailableProjects(): Promise<string | null> {
    loading.value = true
    error.value = null
    let failure: string | null = null
    try {
      await keptAvailable.reread(INDUSTRY_PROJECTS_AVAILABLE_ENDPOINT)
    } catch (e) {
      failure = e instanceof Error ? e.message : 'Failed to fetch available projects'
      error.value = failure
    } finally {
      loading.value = false
    }
    return failure
  }

  function fetchProjectDetail(id: string, options?: SharedReadOptions): Promise<void> {
    return shareRead('fetchProjectDetail:' + id, () => readProjectDetail(id), options)
  }

  async function readProjectDetail(id: string): Promise<void> {
    const request = latestProjectDetailRequest.begin()
    loading.value = true
    error.value = null
    try {
      const detail = await apiRequest<GroupProject>(`/industry/projects/${id}`)
      if (latestProjectDetailRequest.isLatest(request)) currentProject.value = detail
    } catch (e) {
      if (latestProjectDetailRequest.isLatest(request)) error.value = e instanceof Error ? e.message : 'Failed to fetch project'
    } finally {
      if (latestProjectDetailRequest.isLatest(request)) loading.value = false
    }
  }

  function fetchBom(projectId: string, options?: SharedReadOptions): Promise<void> {
    return shareRead('fetchBom:' + projectId, () => readBom(projectId), options)
  }

  async function readBom(projectId: string): Promise<void> {
    const request = latestBomRequest.begin()
    bomLoading.value = true
    try {
      const lines = await apiRequest<BomItem[]>(`/industry/projects/${projectId}/bom`)
      if (latestBomRequest.isLatest(request)) bomItems.value = lines
    } catch (e) {
      if (latestBomRequest.isLatest(request)) error.value = e instanceof Error ? e.message : 'Failed to fetch BOM'
    } finally {
      if (latestBomRequest.isLatest(request)) bomLoading.value = false
    }
  }

  function fetchCockpit(projectId: string, options?: SharedReadOptions): Promise<void> {
    return shareRead('fetchCockpit:' + projectId, () => readCockpit(projectId), options)
  }

  async function readCockpit(projectId: string): Promise<void> {
    const request = latestCockpitRequest.begin()
    cockpitError.value = null
    try {
      const read = await apiRequest<ProjectCockpit>(`/industry/projects/${projectId}/cockpit`)
      if (latestCockpitRequest.isLatest(request)) cockpit.value = read
    } catch (e) {
      if (latestCockpitRequest.isLatest(request)) {
        cockpit.value = null
        cockpitError.value = e instanceof Error ? e.message : 'Failed to fetch cockpit'
      }
    }
  }

  async function fetchContainerVerification(projectId: string): Promise<void> {
    const request = latestContainerVerificationRequest.begin()
    if (containerVerificationProjectId !== projectId) {
      containerVerificationProjectId = projectId
      containerVerification.value = []
    }
    containerVerificationFailed.value = false
    try {
      const verification = await apiRequest<ContainerVerification[]>(
        `/industry/projects/${projectId}/container-verification`,
      )
      if (latestContainerVerificationRequest.isLatest(request)) containerVerification.value = verification
    } catch (e) {
      if (latestContainerVerificationRequest.isLatest(request)) {
        containerVerificationFailed.value = true
        error.value = e instanceof Error ? e.message : 'Failed to verify container'
      }
    }
  }

  async function refreshCorporationAssets(): Promise<CorporationAssetsRefresh> {
    trackEvent('manual_sync_requested', { sync_type: 'corporation-assets' })
    return apiRequest<CorporationAssetsRefresh>('/me/corporation/assets/refresh', {
      method: 'POST',
      body: JSON.stringify({}),
    })
  }

  async function createProject(input: CreateGroupProjectInput): Promise<GroupProject> {
    error.value = null
    try {
      const project = await apiRequest<GroupProject>('/industry/projects', {
        method: 'POST',
        body: JSON.stringify(input),
      })
      myProjects.value.unshift(project)
      trackEvent('industry_project_created', {})
      return project
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to create project'
      throw e
    }
  }

  async function updateProject(id: string, data: UpdateGroupProjectInput): Promise<GroupProject | null> {
    error.value = null
    try {
      const updated = await apiRequest<GroupProject>(`/industry/projects/${id}`, {
        method: 'PATCH',
        body: JSON.stringify(data),
      })
      const idx = myProjects.value.findIndex(p => p.id === id)
      if (idx !== -1) {
        myProjects.value[idx] = { ...myProjects.value[idx], ...updated }
      }
      if (currentProject.value?.id === id) {
        currentProject.value = { ...currentProject.value, ...updated }
      }
      return updated
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to update project'
      throw e
    }
  }

  async function deleteProject(id: string): Promise<void> {
    error.value = null
    try {
      await apiRequest(`/industry/projects/${id}`, { method: 'DELETE' })
      myProjects.value = myProjects.value.filter(p => p.id !== id)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to delete project'
    }
  }

  async function joinProject(shortLinkCode: string): Promise<GroupProject | null> {
    error.value = null
    try {
      const project = await apiRequest<GroupProject>(
        `/industry/projects/join/${shortLinkCode}`,
        { method: 'POST', body: '{}' },
      )
      return project
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to join project'
      throw e
    }
  }

  async function matchJobs(projectId: string): Promise<MatchJobsFailures> {
    error.value = null
    try {
      const result = await apiRequest<MatchJobsResult>(
        `/industry/projects/${projectId}/match-jobs`,
        { method: 'POST', body: '{}' },
      )
      await fetchBom(projectId)
      return { failedCharacters: result.failedCharacters, failedLines: result.failedLines }
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to match jobs'
      throw e
    }
  }

  async function recalculatePlan(projectId: string): Promise<void> {
    error.value = null
    try {
      await apiRequest(`/industry/projects/${projectId}/recalculate-plan`, { method: 'POST', body: '{}' })
      await fetchBom(projectId)
    } catch (e) {
      error.value = e instanceof Error ? e.message : 'Failed to recalculate the plan'
      throw e
    }
  }

  async function fetchAvailableJobs(projectId: string): Promise<AvailableJob[]> {
    return apiRequest<AvailableJob[]>(`/industry/projects/${projectId}/available-jobs`)
  }

  async function linkJob(projectId: string, lineId: string, esiJobId: number, runs?: number): Promise<void> {
    await apiRequest(`/industry/projects/${projectId}/bom/${lineId}/link-job`, {
      method: 'POST',
      body: JSON.stringify(runs === undefined ? { esiJobId } : { esiJobId, runs }),
    })
    await fetchBom(projectId)
  }

  async function unlinkJob(projectId: string, matchId: string): Promise<void> {
    await apiRequest(`/industry/projects/${projectId}/job-matches/${matchId}`, { method: 'DELETE' })
    await fetchBom(projectId)
  }

  async function fetchPurchaseSuggestions(projectId: string): Promise<PurchaseSuggestions> {
    return apiRequest<PurchaseSuggestions>(`/industry/projects/${projectId}/purchase-suggestions`)
  }

  async function createPurchase(projectId: string, lineId: string, input: CreatePurchaseInput): Promise<void> {
    await apiRequest(`/industry/projects/${projectId}/bom/${lineId}/purchases`, {
      method: 'POST',
      body: JSON.stringify(input),
    })
    trackEvent('industry_purchase_recorded', {})
    await fetchBom(projectId)
  }

  async function refreshWallet(projectId: string): Promise<WalletRefreshResult> {
    trackEvent('manual_sync_requested', { sync_type: 'wallet-transactions' })
    return apiRequest<WalletRefreshResult>(`/industry/projects/${projectId}/wallet-refresh`, {
      method: 'POST',
      body: JSON.stringify({}),
    })
  }

  async function reserveLine(projectId: string, lineId: string, quantity: number): Promise<void> {
    await apiRequest(`/industry/projects/${projectId}/bom/${lineId}/reservation`, {
      method: 'POST',
      body: JSON.stringify({ quantity }),
    })
    await fetchBom(projectId)
  }

  async function releaseLine(projectId: string, lineId: string): Promise<void> {
    await apiRequest(`/industry/projects/${projectId}/bom/${lineId}/reservation`, { method: 'DELETE' })
    await fetchBom(projectId)
  }

  async function fetchMembers(projectId: string): Promise<GroupMember[]> {
    return apiRequest<GroupMember[]>(`/industry/projects/${projectId}/members`)
  }

  async function allocateUnclaimedStock(projectId: string, input: AllocateUnclaimedStockInput): Promise<void> {
    await apiRequest(`/industry/projects/${projectId}/contributions/unclaimed-stock`, {
      method: 'POST',
      body: JSON.stringify(input),
    })
    await fetchBom(projectId)
  }

  async function allocateAllUnclaimedStock(projectId: string, input: AllocateAllUnclaimedStockInput): Promise<AllocateAllUnclaimedStockResult> {
    const result = await apiRequest<AllocateAllUnclaimedStockResult>(`/industry/projects/${projectId}/unclaimed-stock/allocations`, {
      method: 'POST',
      body: JSON.stringify(input),
    })
    await fetchBom(projectId)
    return result
  }

  async function deletePurchase(projectId: string, purchaseId: string): Promise<void> {
    await apiRequest(`/industry/projects/${projectId}/purchases/${purchaseId}`, { method: 'DELETE' })
    await fetchBom(projectId)
  }

  function clearError(): void {
    error.value = null
  }

  return {
    myProjects,
    projectOverviews,
    projectOverviewsError,
    fetchProjectOverviews,
    availableProjects,
    currentProject,
    bomItems,
    containerVerification,
    containerVerificationFailed,
    loading,
    bomLoading,
    error,
    cockpit,
    cockpitError,
    materials,
    jobs,
    blueprintJobs,
    componentJobs,
    finalJobs,
    showKeptMyProjects: showKeptAnswer,
    showKeptOverviews,
    showKeptAvailable,
    dropKeptGroupList,
    isShowingKeptGroupList,
    isShowingKeptOverviews: keptOverviews.isShowingKept,
    isShowingKeptAvailable: keptAvailable.isShowingKept,
    fetchMyProjects,
    isShowingKeptProjects: keptMyProjects.isShowingKept,
    fetchAvailableProjects,
    fetchProjectDetail,
    fetchBom,
    fetchCockpit,
    fetchContainerVerification,
    refreshCorporationAssets,
    createProject,
    updateProject,
    deleteProject,
    joinProject,
    matchJobs,
    recalculatePlan,
    fetchAvailableJobs,
    linkJob,
    unlinkJob,
    fetchPurchaseSuggestions,
    createPurchase,
    refreshWallet,
    deletePurchase,
    reserveLine,
    releaseLine,
    fetchMembers,
    allocateUnclaimedStock,
    allocateAllUnclaimedStock,
    clearError,
  }
})
