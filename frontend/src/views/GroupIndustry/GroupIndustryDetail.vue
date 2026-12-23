<script setup lang="ts">
import { ref, computed, onMounted, watch, useId, nextTick, useTemplateRef } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import BaseModal from '@/components/common/BaseModal.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupContributionStore } from '@/stores/group-industry/contribution'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupInventionStore } from '@/stores/group-industry/invention'
import { useGroupContractSalesStore } from '@/stores/group-industry/contractSales'
import { useGroupSettlementStore } from '@/stores/group-industry/settlement'
import { useGroupSurplusStore } from '@/stores/group-industry/surplus'
import { useGroupActivityStore } from '@/stores/group-industry/activity'
import { useGroupCompanionStore } from '@/stores/group-industry/companion'
import { useGroupPlaceActionsStore } from '@/stores/group-industry/placeActions'
import { useGroupTransportLegsStore } from '@/stores/group-industry/transportLegs'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'
import { useGroupSellForecastStore } from '@/stores/group-industry/sellForecast'
import { useSyncStore } from '@/stores/sync'
import { useEveImages } from '@/composables/useEveImages'
import { useToast } from '@/composables/useToast'
import { useFormatters } from '@/composables/useFormatters'
import { useNow } from '@/composables/useNow'
import { useOptionalTabQuery } from '@/composables/useOptionalTabQuery'
import BomTable from '@/components/group-industry/BomTable.vue'
import MaterialSourcing from '@/components/group-industry/MaterialSourcing.vue'
import CollapsibleSourcing from '@/components/group-industry/CollapsibleSourcing.vue'
import ContainerBanner from '@/components/group-industry/ContainerBanner.vue'
import ContributeModal from '@/components/group-industry/ContributeModal.vue'
import { projectDisplayNameOf } from '@/components/group-industry/projectDisplayName'
import ContributionTable from '@/components/group-industry/ContributionTable.vue'
import ProjectSellOrdersSection from '@/components/group-industry/ProjectSellOrdersSection.vue'
import SalesTable from '@/components/group-industry/SalesTable.vue'
import { containerNamesFromText, containerNamesToText } from '@/utils/containerNames'
import SaleSuggestionsPanel from '@/components/group-industry/SaleSuggestionsPanel.vue'
import ContractSaleSuggestions from '@/components/group-industry/ContractSaleSuggestions.vue'
import FinancialCascade from '@/components/group-industry/FinancialCascade.vue'
import FinancialSummary from '@/components/group-industry/FinancialSummary.vue'
import SellForecastCard from '@/components/group-industry/SellForecastCard.vue'
import DistributionTable from '@/components/group-industry/DistributionTable.vue'
import ProjectDiscordRecap from '@/components/group-industry/ProjectDiscordRecap.vue'
import ProjectTransfers from '@/components/group-industry/ProjectTransfers.vue'
import ClosingChecksList from '@/components/group-industry/ClosingChecksList.vue'
import MemberTable from '@/components/group-industry/MemberTable.vue'
import PendingRequestsTable from '@/components/group-industry/PendingRequestsTable.vue'
import ShareLinkCard from '@/components/group-industry/ShareLinkCard.vue'
import ProjectFlowActions from '@/components/group-industry/ProjectFlowActions.vue'
import ProjectFlowCardDetail from '@/components/group-industry/ProjectFlowCardDetail.vue'
import ProjectSettlementBlock from '@/components/group-industry/ProjectSettlementBlock.vue'
import ProjectFlowGrid from '@/components/group-industry/ProjectFlowGrid.vue'
import ProjectIskBand from '@/components/group-industry/ProjectIskBand.vue'
import { buildIskBand } from '@/components/group-industry/projectIskBand'
import ProjectFlowPlanning from '@/components/group-industry/ProjectFlowPlanning.vue'
import ProjectSection from '@/components/group-industry/ProjectSection.vue'
import ProjectTransportSection from '@/components/group-industry/ProjectTransportSection.vue'
import { buildFlowGrid, FLOW_COLUMNS } from '@/components/group-industry/projectFlow'
import { lineOfCard } from '@/components/group-industry/projectFlowCardDetail'
import ProjectPriceAlertBanner from '@/components/group-industry/ProjectPriceAlertBanner.vue'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import { useGroupChainStore } from '@/stores/group-industry/chain'
import { reservedLineIdsOfMine } from '@/components/group-industry/reservedLineIds'
import { useGroupT2BlueprintCopyProposalStore } from '@/stores/group-industry/t2BlueprintCopyProposal'
import ProductionChain from '@/components/group-industry/ProductionChain.vue'
import ProjectStartupChoices from '@/components/group-industry/ProjectStartupChoices.vue'
import ProjectResearch from '@/components/group-industry/ProjectResearch.vue'
import ProjectCourier from '@/components/group-industry/ProjectCourier.vue'
import ProjectPurchasesToDeliver from '@/components/group-industry/ProjectPurchasesToDeliver.vue'
import ProjectStructureHealth from '@/components/group-industry/ProjectStructureHealth.vue'
import ProjectBlacklistEditor from '@/components/group-industry/ProjectBlacklistEditor.vue'
import ProjectInventionExclusionToggle from '@/components/group-industry/ProjectInventionExclusionToggle.vue'
import ProjectSurplus from '@/components/group-industry/ProjectSurplus.vue'
import IntermediateStockProposal from '@/components/group-industry/IntermediateStockProposal.vue'
import T2BlueprintCopyProposal from '@/components/group-industry/T2BlueprintCopyProposal.vue'
import ProjectPrepareBlock from '@/components/group-industry/ProjectPrepareBlock.vue'
import ProjectInvention from '@/components/group-industry/ProjectInvention.vue'
import ProjectInventionView from '@/components/group-industry/ProjectInventionView.vue'
import ProjectJournal from '@/components/group-industry/ProjectJournal.vue'
import SaveProjectTemplateModal from '@/components/group-industry/SaveProjectTemplateModal.vue'
import ProducerCharactersSelect from '@/components/group-industry/ProducerCharactersSelect.vue'
import ProjectDedicatedCharacters from '@/components/group-industry/ProjectDedicatedCharacters.vue'
import SellStructureSelect from '@/components/group-industry/SellStructureSelect.vue'
import type { BomItem, GroupProject, GroupProjectStatus, PlacedAction, ProjectCockpit } from '@/stores/group-industry/types'
import { actionTargetOf } from '@/utils/todoPlaces'
import { headerStatuses } from './nextProjectStatus'
import { unfinishedLinesOf } from './sellingConfirmation'
import { groupJoinUrl } from './groupJoinUrl'
import { DETAIL_TABS, detailTabOfFlowColumn, sectionOrderOfStatus, type ProjectDetailTab } from './projectDetailTabs'
import { PROJECTS_HOME } from './projectsHome'
import { flowStateSummary, readFlowCollapsed, writeFlowCollapsed } from './flowCollapse'
import { isMultiStation, showsTransportSection } from './transportSection'
import { readTransportCollapsed, writeTransportCollapsed } from './transportCollapse'
import { isSourcingCollapsed, isSourcingComplete, readSourcingOverride, writeSourcingOverride, type SourcingOverride } from './sourcingCollapse'
import { refreshesWithSettlementBlock, type GroupProjectRefresh } from './groupProjectRefreshes'
import { useFlash } from '@/composables/useUpdateFlash'
import { useCoalescedGroupProjectEvents } from '@/composables/useCoalescedGroupProjectEvents'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'

const { t } = useI18n()
const { formatNumber } = useFormatters()
const editNameFieldId = useId()
const editContainerNameFieldId = useId()
const editContainerNamesField = ref<HTMLTextAreaElement | null>(null)
const editBrokerFeeFieldId = useId()
const editSalesTaxFieldId = useId()
const route = useRoute()
const router = useRouter()
const projectStore = useGroupProjectStore()
const chainStore = useGroupChainStore()
const t2ProposalStore = useGroupT2BlueprintCopyProposalStore()
const contributionStore = useGroupContributionStore()
const distributionStore = useGroupDistributionStore()
const inventionStore = useGroupInventionStore()
const contractSalesStore = useGroupContractSalesStore()
const settlementStore = useGroupSettlementStore()
const surplusStore = useGroupSurplusStore()
const stationQuantitiesStore = useGroupStationQuantitiesStore()
const sellForecastStore = useGroupSellForecastStore()
const placeActionsStore = useGroupPlaceActionsStore()
const transportLegsStore = useGroupTransportLegsStore()

type SalesTabSection = 'sellOrders' | 'sales' | 'transactionsToLink' | 'contractsToLink'

const salesTabSections = computed<SalesTabSection[]>(() => {
  const waitingToBeLinked: SalesTabSection[] = []
  if (distributionStore.saleSuggestions.length > 0) waitingToBeLinked.push('transactionsToLink')
  if (contractSalesStore.suggestions !== null && contractSalesStore.suggestions.candidates.length > 0) waitingToBeLinked.push('contractsToLink')
  const inDefaultOrder: SalesTabSection[] = ['sellOrders', 'sales', 'transactionsToLink', 'contractsToLink']
  return [
    ...waitingToBeLinked,
    ...inDefaultOrder.filter(section => !waitingToBeLinked.includes(section)),
  ]
})
const activityStore = useGroupActivityStore()
const companionStore = useGroupCompanionStore()
const syncStore = useSyncStore()
const { getTypeIconUrl, onImageError } = useEveImages()
const { showToast } = useToast()

const projectId = computed(() => route.params.id as string)

const MINIMUM_TEAM_SIZE = 2
const MS_PER_MINUTE = 60_000
const TEAM_ONLY_TABS: readonly ProjectDetailTab[] = ['contributions', 'members']
const INVENTION_TABS: readonly ProjectDetailTab[] = ['invention']
const PERSONAL_USE_HIDDEN_TABS: readonly ProjectDetailTab[] = ['sales']

const openTab = useOptionalTabQuery<ProjectDetailTab>(DETAIL_TABS)
const membersLoaded = ref(false)

async function loadMembers(id: string): Promise<void> {
  await distributionStore.fetchMembers(id)
  membersLoaded.value = distributionStore.membersError === null && Array.isArray(distributionStore.members)
}

// Contribute modal state
const showContributeModal = ref(false)
const prefilledBomItem = ref<BomItem | undefined>(undefined)

// Edit modal state
const showEditModal = ref(false)
const editForm = ref({
  name: '',
  containerNames: '',
  brokerFeePercent: null as number | null,
  salesTaxPercent: null as number | null,
  private: true,
  sellStructureId: null as number | null,
  producerCharacterIds: null as number[] | null,
})
const isEditSaving = ref(false)
const editError = ref<string | null>(null)

// Delete confirm state
const showSaveTemplateModal = ref(false)
const showDeleteConfirm = ref(false)
const isDeleting = ref(false)

const showCompleteConfirm = ref(false)
const showSellingConfirm = ref(false)
const showStartConfirm = ref(false)
const unfinishedLines = computed(() => unfinishedLinesOf(projectStore.bomItems))
const startLocks = computed(() => {
  const lockedProject = project.value
  if (!lockedProject) return null
  const blacklistedGroups = lockedProject.blacklistGroupIds.length
  const blacklistedItems = lockedProject.blacklistTypeIds.length
  return {
    blacklist: blacklistedGroups + blacklistedItems > 0
      ? t('groupIndustry.detail.startConfirm.blacklist', { groups: blacklistedGroups, items: blacklistedItems })
      : t('groupIndustry.detail.startConfirm.blacklistNone'),
    invention: lockedProject.excludesInvention
      ? t('groupIndustry.detail.startConfirm.inventionExcluded')
      : t('groupIndustry.detail.startConfirm.inventionIncluded'),
  }
})
const isAdvancingStatus = ref(false)
const statusError = ref<string | null>(null)

const project = computed(() => projectStore.currentProject)
const isOwnerOrAdmin = computed(() =>
  project.value?.myRole === 'owner' || project.value?.myRole === 'admin'
)
const isOwner = computed(() => project.value?.myRole === 'owner')
const isAcceptedMember = computed(() => project.value?.myStatus === 'accepted')
const isCompleted = computed(() => project.value?.status === 'completed')
const markableNodeIds = computed(() => (isCompleted.value ? [] : reservedLineIdsOfMine(projectStore.bomItems)))
const canRecordSales = computed(() => isOwnerOrAdmin.value || isAcceptedMember.value)
const showSettlementBlock = computed(() => (
  (project.value?.status === 'selling' || project.value?.status === 'completed') && project.value?.personalUse !== true
))
const isWorkedOnAlone = computed(() => {
  const current = project.value
  if (!membersLoaded.value || !current) return false
  const hasPendingMember = distributionStore.members.some(member => member.status === 'pending')
  const pendingContributions = current.pendingContributionCount
  const hasContributionToReview = typeof pendingContributions === 'number' && pendingContributions > 0
  return current.membersCount < MINIMUM_TEAM_SIZE && !hasPendingMember && !hasContributionToReview
})
const isTeamUnknownOnSoloProject = computed(() =>
  !membersLoaded.value && distributionStore.membersError === null && project.value?.solo === true
)
const hasNoInventedProduct = computed(() => {
  if (project.value?.excludesInvention === true) return true
  return inventionStore.knownToHaveNoProduct
})
const hiddenTabs = computed<ProjectDetailTab[]>(() => [
  ...(isWorkedOnAlone.value || isTeamUnknownOnSoloProject.value ? TEAM_ONLY_TABS : []),
  ...(hasNoInventedProduct.value ? INVENTION_TABS : []),
  ...(project.value?.personalUse ? PERSONAL_USE_HIDDEN_TABS : []),
])
const orderedTabs = computed<ProjectDetailTab[]>(() =>
  project.value === null
    ? []
    : sectionOrderOfStatus(project.value.status).filter(tab => !hiddenTabs.value.includes(tab))
)
const activeTab = computed<ProjectDetailTab | null>({
  get: () => (openTab.value !== null && !hiddenTabs.value.includes(openTab.value) ? openTab.value : null),
  set: (tab) => { openTab.value = tab },
})
const sectionsRoot = ref<HTMLElement | null>(null)
let sectionToggledByUser = false

function toggleSection(tab: ProjectDetailTab): void {
  const closing = activeTab.value === tab
  sectionToggledByUser = closing
  activeTab.value = closing ? null : tab
}

watch([activeTab, sectionsRoot], ([tab]) => {
  const toggledByUser = sectionToggledByUser
  sectionToggledByUser = false
  if (tab === null || toggledByUser) return
  sectionsRoot.value?.querySelector(`[data-section="${tab}"]`)?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
}, { flush: 'post', immediate: true })
const nextStatuses = computed(() => (project.value
  ? headerStatuses(project.value.status, project.value.private, null, project.value.personalUse)
  : []))
const pendingStatus = ref<GroupProjectStatus | null>(null)

const statusConfig: Record<GroupProjectStatus, { bg: string; text: string; border: string }> = {
  draft: { bg: 'bg-slate-700', text: 'text-slate-400', border: 'border-slate-600' },
  published: { bg: 'bg-violet-500/15', text: 'text-violet-400', border: 'border-violet-500/20' },
  in_progress: { bg: 'bg-cyan-500/15', text: 'text-cyan-400', border: 'border-cyan-500/20' },
  selling: { bg: 'bg-violet-500/15', text: 'text-violet-400', border: 'border-violet-500/20' },
  completed: { bg: 'bg-emerald-500/15', text: 'text-emerald-400', border: 'border-emerald-500/20' },
}

function statusLabel(status: GroupProjectStatus): string {
  return t(`groupIndustry.status.${status}`)
}

const cockpit = ref<ProjectCockpit | null>(null)

async function loadCockpit(id: string): Promise<void> {
  await projectStore.fetchCockpit(id)
  cockpit.value = projectStore.cockpit
}

function loadFinances(id: string): Promise<void> {
  return Promise.all([
    distributionStore.fetchDistribution(id),
    distributionStore.fetchSales(id),
    ...(showSettlementBlock.value ? [] : [settlementStore.fetchForProject(id)]),
  ]).then(() => undefined)
}

if (openTab.value === 'distribution') {
  void loadFinances(projectId.value)
}

const flowLoaded = ref(false)
const clock = useNow()
const flowNow = computed(() => Math.floor(clock.value / MS_PER_MINUTE) * MS_PER_MINUTE)

const CARD_QUERY_KEY = 'card'
const SELECTED_CARD_SELECTOR = '[data-selected="true"]'
const arrivalCardKey = typeof route.query[CARD_QUERY_KEY] === 'string' && route.query[CARD_QUERY_KEY] !== '' ? route.query[CARD_QUERY_KEY] : null
const selectedCardKey = ref<string | null>(arrivalCardKey)
const flowGridRoot = useTemplateRef<InstanceType<typeof ProjectFlowGrid>>('flowGridRoot')
let arrivalCardPending = arrivalCardKey !== null
const cardDetail = useTemplateRef<InstanceType<typeof ProjectFlowCardDetail>>('cardDetail')

const transportShown = computed(() => (
  project.value !== null
  && showsTransportSection(project.value.status)
  && stationQuantitiesStore.error === null
  && isMultiStation(stationQuantitiesStore.quantities)
))

function refreshFlow(id: string, alreadyRefreshed: { sales?: boolean; distribution?: boolean } = {}): Promise<void>[] {
  return [
    stationQuantitiesStore.fetchStationQuantities(id),
    ...(transportShown.value ? [transportLegsStore.fetchForProject(id)] : []),
    placeActionsStore.fetchOfProject(id),
    ...(alreadyRefreshed.sales === true ? [] : [distributionStore.fetchSales(id)]),
    ...(alreadyRefreshed.distribution === true ? [] : [distributionStore.fetchDistribution(id)]),
    ...(cardDetail.value === null ? [] : [cardDetail.value.refresh()]),
  ]
}

type FlowView = 'flux' | 'planning'
const FLOW_VIEWS: FlowView[] = ['flux', 'planning']
const flowView = ref<FlowView>('flux')

const flowGrid = computed(() => {
  const current = project.value
  if (current === null) return null
  return buildFlowGrid({
    quantities: stationQuantitiesStore.quantities,
    actions: placeActionsStore.actions,
    sales: distributionStore.sales,
    project: current,
    bomItems: projectStore.bomItems,
    now: flowNow.value,
  })
})

const flowCollapsed = ref(false)
const flowSummary = computed(() => (flowGrid.value === null ? [] : flowStateSummary(flowGrid.value)))

watch(projectId, id => {
  flowCollapsed.value = readFlowCollapsed(localStorage, id)
}, { immediate: true })

function toggleFlow(): void {
  flowCollapsed.value = !flowCollapsed.value
  writeFlowCollapsed(localStorage, projectId.value, flowCollapsed.value)
}

const transportCollapsed = ref(false)

watch(projectId, id => {
  transportCollapsed.value = readTransportCollapsed(localStorage, id)
}, { immediate: true })

watch(transportShown, (shown) => {
  if (shown) void transportLegsStore.fetchForProject(projectId.value)
})

function toggleTransport(): void {
  transportCollapsed.value = !transportCollapsed.value
  writeTransportCollapsed(localStorage, projectId.value, transportCollapsed.value)
}

const iskBand = computed(() => buildIskBand({
  distribution: distributionStore.distribution,
  quantities: stationQuantitiesStore.error === null ? stationQuantitiesStore.quantities : null,
  bomItems: projectStore.bomItems,
  forecast: sellForecastStore.forecast?.projectId === projectId.value ? sellForecastStore.forecast : null,
  personalUse: project.value?.personalUse === true,
}))

watch(
  [projectId, () => project.value?.id, () => distributionStore.distribution, () => project.value?.sellStructureId, () => project.value?.personalUse],
  () => {
    if (project.value === null || project.value.personalUse === true) return
    void sellForecastStore.fetchForProject(projectId.value)
  },
  { immediate: true },
)

const selectedCard = computed(() => {
  const key = selectedCardKey.value
  if (key === null || flowGrid.value === null) return null
  return flowGrid.value.rows
    .flatMap(row => FLOW_COLUMNS.flatMap(column => row.cells[column]))
    .find(card => card.key === key) ?? null
})

watch(selectedCard, (card) => {
  if (card === null) selectedCardKey.value = null
})

function openActionTarget(action: PlacedAction): void {
  const target = actionTargetOf(action)
  if (target.kind === 'card') {
    selectedCardKey.value = target.key
    return
  }
  const tab = DETAIL_TABS.find(candidate => candidate === target.tab)
  if (tab !== undefined) activeTab.value = tab
}

const CARD_DETAIL_BESIDE_GRID_QUERY = '(min-width: 1280px)'

watch(selectedCardKey, (key) => {
  if (key === null) return
  if (window.matchMedia?.(CARD_DETAIL_BESIDE_GRID_QUERY).matches === true) return
  const detailElement = cardDetail.value?.$el as HTMLElement | undefined
  detailElement?.scrollIntoView?.({ behavior: 'smooth', block: 'start' })
}, { flush: 'post' })

watch([selectedCard, flowGridRoot], ([card, grid]) => {
  if (card === null || grid === null || !arrivalCardPending) return
  arrivalCardPending = false
  grid.$el.querySelector(SELECTED_CARD_SELECTOR)?.scrollIntoView?.({ block: 'center' })
}, { flush: 'post' })

onMounted(async () => {
  void syncStore.ensureGroupProjectSubscribed(projectId.value)
  void Promise.all(refreshFlow(projectId.value, { distribution: openTab.value === 'distribution' })).then(() => { flowLoaded.value = true })
  await Promise.all([
    projectStore.fetchProjectDetail(projectId.value),
    projectStore.fetchBom(projectId.value),
    loadCockpit(projectId.value),
    loadMembers(projectId.value),
    inventionStore.fetchInvention(projectId.value, null),
  ])
  if (projectStore.currentProject && projectStore.currentProject.containerNames.length > 0) {
    await projectStore.fetchContainerVerification(projectId.value)
  }
  if (activeTab.value === 'journal') {
    await activityStore.fetchActivity(projectId.value)
  }
  openContributionOfQuery()
})

const refreshGroupProject: Record<GroupProjectRefresh, (id: string) => Promise<void>> = {
  bom: projectStore.fetchBom,
  contributions: contributionStore.fetchContributions,
  members: loadMembers,
  projectDetail: projectStore.fetchProjectDetail,
  sales: distributionStore.fetchSales,
  saleSuggestions: id => (canRecordSales.value ? distributionStore.fetchSaleSuggestions(id) : Promise.resolve()),
  distribution: id => Promise.all([distributionStore.fetchDistribution(id), settlementStore.fetchForProject(id)]).then(() => undefined),
  settlement: settlementStore.fetchForProject,
  surplus: surplusStore.fetchSurplus,
  cockpit: loadCockpit,
  activity: activityStore.fetchActivity,
}

const { isFlashing: projectUpdated, flash: flashProject } = useFlash()

useCoalescedGroupProjectEvents(
  () => projectId.value,
  (actions) => {
    const refreshes = refreshesWithSettlementBlock(actions, activeTab.value, showSettlementBlock.value)
    const reads = refreshes.map(refresh => refreshGroupProject[refresh](projectId.value))
    return Promise.all([...reads, ...refreshFlow(projectId.value, { sales: refreshes.includes('sales'), distribution: refreshes.includes('distribution') })]).then(flashProject)
  },
)

watch(
  () => syncStore.getSyncProgress('industry-project'),
  (progress) => {
    if (progress?.data?.projectId !== projectId.value) return
    Promise.all([
      refreshGroupProject.bom(projectId.value),
      refreshGroupProject.projectDetail(projectId.value),
      refreshGroupProject.cockpit(projectId.value),
      ...refreshFlow(projectId.value),
    ]).then(flashProject)
  },
)

useRefetchOnReconnect(() => Promise.all([
  refreshGroupProject.bom(projectId.value),
  refreshGroupProject.projectDetail(projectId.value),
  refreshGroupProject.cockpit(projectId.value),
  ...refreshFlow(projectId.value),
]).then(flashProject))

// Tab switching triggers lazy data loading
watch(activeTab, (tab) => {
  if (tab === 'contributions') {
    contributionStore.fetchContributions(projectId.value)
  } else if (tab === 'distribution') {
    loadFinances(projectId.value)
  } else if (tab === 'members') {
    loadMembers(projectId.value)
  } else if (tab === 'journal') {
    activityStore.fetchActivity(projectId.value)
  }
})

function goBack(): void {
  router.push(PROJECTS_HOME)
}

async function copyShareLink(): Promise<void> {
  if (!project.value) return
  const link = groupJoinUrl(window.location.origin, project.value.shortLinkCode)
  try {
    await navigator.clipboard.writeText(link)
    showToast(t('groupIndustry.detail.linkCopied'), 'success')
  } catch {
    showToast(t('groupIndustry.detail.linkCopyFailed'), 'error')
  }
}

function openContributeModal(bomItem?: BomItem): void {
  prefilledBomItem.value = bomItem
  showContributeModal.value = true
}

function openContributionOfQuery(): void {
  const lineId = route.query.contribute
  if (typeof lineId !== 'string') return
  const line = projectStore.bomItems.find(item => item.id === lineId)
  if (line !== undefined) openContributeModal(line)
  const { contribute: _consumed, ...remainingQuery } = route.query
  router.replace({ query: remainingQuery })
}

watch(() => route.query.contribute, openContributionOfQuery)

function openCompanion(): void {
  companionStore.open(projectId.value)
}

function feeOrNull(percent: number | string | null): number | null {
  return typeof percent === 'number' ? percent : null
}

const editFeesUnknown = computed(() => feeOrNull(editForm.value.brokerFeePercent) === null || feeOrNull(editForm.value.salesTaxPercent) === null)

const sellStructureChanged = computed(() => editForm.value.sellStructureId !== null && editForm.value.sellStructureId !== project.value?.sellStructureId)

const producerCharactersChanged = computed(() => {
  const chosen = editForm.value.producerCharacterIds
  if (chosen === null) return false
  const stored = project.value?.producerCharacterIds ?? null
  return stored === null || chosen.length !== stored.length || chosen.some(eveCharacterId => !stored.includes(eveCharacterId))
})

const currentSellStructure = computed(() => {
  const current = project.value
  if (!current || current.sellStructureId === null) return null
  return { id: current.sellStructureId, name: current.sellStructureName ?? `Structure ${current.sellStructureId}` }
})

function openEditModal(): void {
  if (!project.value) return
  editForm.value = {
    name: project.value.name ?? '',
    containerNames: containerNamesToText(project.value.containerNames),
    brokerFeePercent: project.value.brokerFeePercent,
    salesTaxPercent: project.value.salesTaxPercent,
    private: project.value.private,
    sellStructureId: project.value.sellStructureId,
    producerCharacterIds: project.value.producerCharacterIds ?? null,
  }
  editError.value = null
  isEditSaving.value = false
  showEditModal.value = true
}

async function openEditModalOnContainers(): Promise<void> {
  openEditModal()
  await nextTick()
  editContainerNamesField.value?.focus()
}

async function handleEditSave(): Promise<void> {
  isEditSaving.value = true
  editError.value = null
  try {
    await projectStore.updateProject(projectId.value, {
      name: editForm.value.name || null,
      containerNames: containerNamesFromText(editForm.value.containerNames),
      brokerFeePercent: feeOrNull(editForm.value.brokerFeePercent),
      salesTaxPercent: feeOrNull(editForm.value.salesTaxPercent),
      private: editForm.value.private,
      ...(sellStructureChanged.value ? { sellStructureId: editForm.value.sellStructureId } : {}),
      ...(producerCharactersChanged.value ? { producerCharacterIds: editForm.value.producerCharacterIds } : {}),
    } as Partial<GroupProject>)
    showEditModal.value = false
  } catch (e) {
    editError.value = e instanceof Error ? e.message : t('groupIndustry.detail.editError')
    isEditSaving.value = false
  }
}

function nextStatusLabel(target: GroupProjectStatus): string {
  return t(`groupIndustry.detail.statusActions.${target}`)
}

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
    await loadCockpit(projectId.value)
  } catch (e) {
    statusError.value = e instanceof Error ? e.message : t('groupIndustry.detail.editError')
  }
  isAdvancingStatus.value = false
}

async function handleDeleteProject(): Promise<void> {
  isDeleting.value = true
  await projectStore.deleteProject(projectId.value)
  if (!projectStore.error) {
    router.push(PROJECTS_HOME)
  }
  isDeleting.value = false
}

function handleLeaveProject(): void {
  showToast(t('groupIndustry.members.leaveSuccess'), 'success')
  router.push(PROJECTS_HOME)
}

const startupChoicesRevision = ref(0)

function onBlacklistSaved(): void {
  startupChoicesRevision.value++
  projectStore.fetchBom(projectId.value)
  loadCockpit(projectId.value)
}

function onInventionExclusionSaved(): void {
  onBlacklistSaved()
  t2ProposalStore.fetchProposal(projectId.value)
}

function onBuyOrBuildSwitched(): void {
  onBlacklistSaved()
  chainStore.fetchChain(projectId.value)
}

function onContributionSubmitted(): void {
  showContributeModal.value = false
  projectStore.fetchBom(projectId.value)
  projectStore.fetchProjectDetail(projectId.value)
  loadCockpit(projectId.value)
  if (activeTab.value === 'contributions') {
    contributionStore.fetchContributions(projectId.value)
  }
}

const projectDisplayName = computed(() => {
  return project.value ? projectDisplayNameOf(project.value) : ''
})

const sourcingOverride = ref<SourcingOverride | null>(null)
const sourcingComplete = computed(() => isSourcingComplete(projectStore.materials, cockpit.value?.purchasesToDeliverCount ?? null))
const sourcingCollapsed = computed(() => isSourcingCollapsed(sourcingComplete.value, sourcingOverride.value))

watch(projectId, id => {
  sourcingOverride.value = readSourcingOverride(localStorage, id)
}, { immediate: true })

function toggleSourcing(): void {
  const next: SourcingOverride = sourcingCollapsed.value ? 'open' : 'closed'
  sourcingOverride.value = next
  writeSourcingOverride(localStorage, projectId.value, next)
}

const HEADER_VISIBLE_PRODUCTS = 8

const headerProducts = computed(() => project.value?.items.slice(0, HEADER_VISIBLE_PRODUCTS) ?? [])
const hiddenHeaderProducts = computed(() => project.value?.items.slice(HEADER_VISIBLE_PRODUCTS) ?? [])
const hiddenHeaderProductNames = computed(() => hiddenHeaderProducts.value.map(item => item.typeName).join(', '))

const totalRuns = computed(() =>
  project.value?.items.reduce((sum, i) => sum + i.runs, 0) ?? 0
)

const bomItemCount = computed(() => projectStore.materials.length)
const materialsCount = computed(() => t('groupIndustry.detail.itemsCount', bomItemCount.value))
const pendingContributionCount = computed(() => project.value?.pendingContributionCount ?? null)
const shareLinkLabel = computed(() => t(isWorkedOnAlone.value ? 'groupIndustry.detail.invite' : 'groupIndustry.detail.shareLink'))
const memberCount = computed(() => project.value?.membersCount ?? 0)
const shareLinkBlockedReason = computed<'private' | 'draft' | null>(() => {
  if (!project.value) return null
  if (project.value.private) return 'private'
  return project.value.status === 'draft' ? 'draft' : null
})

function applyShareLinkShortcut(): void {
  if (shareLinkBlockedReason.value === 'private') {
    openEditModal()
    return
  }
  requestNextStatus('published')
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
        </div>
      </div>

      <!-- Project Header (compact) -->
      <div class="bg-slate-900/80 rounded-xl border border-slate-800 p-5 mb-6">
        <div data-testid="project-header" class="flex flex-wrap items-center gap-x-5 gap-y-3">
          <!-- Item icons row -->
          <div data-testid="project-header-products" class="flex flex-row flex-wrap items-center gap-1 flex-shrink-0 max-w-full">
            <div
              v-for="item in headerProducts"
              :key="item.typeId"
              data-testid="project-header-product"
              class="w-8 h-8 rounded bg-slate-800 border border-slate-700 overflow-hidden"
            >
              <img
                :src="getTypeIconUrl(item.typeId, 32)"
                :alt="item.typeName"
                :title="item.typeName"
                class="w-full h-full object-cover"
                @error="onImageError"
              />
            </div>
            <span
              v-if="hiddenHeaderProducts.length > 0"
              data-testid="project-header-products-more"
              class="h-8 px-2 rounded bg-slate-800 border border-slate-700 text-xs font-medium text-slate-300 inline-flex items-center"
              :title="hiddenHeaderProductNames"
            >+{{ hiddenHeaderProducts.length }}</span>
          </div>

          <!-- Project info -->
          <div class="flex-1 min-w-[16rem]">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 mb-1">
              <h1 data-testid="project-header-title" class="text-xl font-bold text-slate-100 break-words min-w-0">{{ projectDisplayName }}</h1>
              <span
                class="text-xs px-2.5 py-1 rounded-lg font-medium border"
                :class="[statusConfig[project.status].bg, statusConfig[project.status].text, statusConfig[project.status].border]"
              >
                {{ statusLabel(project.status) }}
              </span>
              <span
                v-if="project.private"
                class="text-xs px-2.5 py-1 rounded-lg font-medium border bg-amber-500/15 text-amber-400 border-amber-500/20"
              >{{ t('groupIndustry.private') }}</span>
              <span
                v-for="containerName in project.containerNames"
                :key="containerName"
                class="text-xs px-2 py-0.5 rounded-lg bg-violet-500/12 text-violet-400 border border-violet-500/25 font-medium inline-flex items-center gap-1.5"
              >
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" /></svg>
                {{ containerName }}
              </span>
            </div>
            <p class="text-sm text-slate-500">
              {{ t('groupIndustry.detail.itemsCount', project.items.length) }}
              &middot; {{ t('groupIndustry.detail.runsCount', totalRuns) }}
              &middot; {{ t('groupIndustry.detail.manager', { name: project.ownerCharacterName }) }}
              &middot; {{ t('groupIndustry.detail.contributorsCount', project.membersCount) }}
            </p>
          </div>

          <!-- Actions -->
          <div class="flex flex-wrap gap-2 max-w-full">
            <button
              v-if="activeTab !== 'members'"
              data-testid="share-link"
              @click="copyShareLink"
              class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm flex items-center gap-2 transition-all hover:-translate-y-px disabled:opacity-50 disabled:hover:translate-y-0 disabled:hover:bg-slate-700 disabled:cursor-not-allowed"
              :disabled="shareLinkBlockedReason !== null"
              :title="shareLinkBlockedReason === null ? shareLinkLabel : t(`groupIndustry.detail.shareLinkReason.${shareLinkBlockedReason}`)"
            >
              <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" /></svg>
              {{ shareLinkLabel }}
            </button>
            <button
              v-if="isAcceptedMember && !isCompleted"
              type="button"
              data-testid="open-companion"
              class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm transition-all hover:-translate-y-px"
              :title="t('groupIndustry.companion.openTitle')"
              @click="openCompanion"
            >
              {{ t('groupIndustry.companion.open') }}
            </button>
            <button
              v-if="isAcceptedMember"
              data-testid="save-as-template"
              class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm transition-all hover:-translate-y-px"
              @click="showSaveTemplateModal = true"
            >
              {{ t('groupIndustry.detail.saveAsTemplate') }}
            </button>
            <template v-if="isOwnerOrAdmin">
              <button
                v-for="target in nextStatuses"
                :key="target"
                class="px-3 py-2 btn-primary text-sm"
                :disabled="isAdvancingStatus"
                @click="requestNextStatus(target)"
              >
                {{ nextStatusLabel(target) }}
              </button>
            </template>
            <button
              v-if="isOwnerOrAdmin"
              class="px-3 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-200 text-sm transition-all hover:-translate-y-px"
              :title="t('groupIndustry.detail.edit')"
              @click="openEditModal"
              :aria-label="t('groupIndustry.detail.edit')"
            >
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" /></svg>
            </button>
            <button
              v-if="isOwnerOrAdmin && !isCompleted"
              class="px-3 py-2 bg-slate-700 hover:bg-red-600/80 rounded-lg text-slate-400 hover:text-white text-sm transition-all hover:-translate-y-px"
              :title="t('groupIndustry.detail.delete')"
              @click="showDeleteConfirm = true"
              :aria-label="t('groupIndustry.detail.delete')"
            >
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
            </button>
          </div>
        </div>
        <div v-if="shareLinkBlockedReason !== null" class="mt-3 flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-slate-400">
          <p data-testid="share-link-reason">{{ t(`groupIndustry.detail.shareLinkReason.${shareLinkBlockedReason}`) }}</p>
          <button
            v-if="isOwnerOrAdmin"
            type="button"
            data-testid="share-link-shortcut"
            class="px-2.5 py-1 bg-slate-700 hover:bg-slate-600 rounded-lg text-cyan-300 text-xs font-medium transition-all"
            :disabled="isAdvancingStatus"
            @click="applyShareLinkShortcut"
          >
            {{ t(shareLinkBlockedReason === 'private' ? 'groupIndustry.detail.shareLinkShortcut.makePublic' : 'groupIndustry.detail.shareLinkShortcut.publish') }}
          </button>
        </div>
        <p
          v-if="isOwnerOrAdmin && nextStatuses.includes('published')"
          data-testid="publish-help"
          class="mt-3 text-xs text-slate-500"
        >{{ t('groupIndustry.detail.publishHelp') }}</p>
        <p v-if="statusError && !showCompleteConfirm && !showSellingConfirm && !showStartConfirm" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
        <ProjectDedicatedCharacters v-if="isAcceptedMember" :project="project" class="mt-4 pt-4 border-t border-slate-800" />
      </div>

      <ProjectPriceAlertBanner v-if="cockpit !== null && cockpit.priceAlert !== null" :price-alert="cockpit.priceAlert" @view-sales="activeTab = 'sales'" />
      <p v-if="cockpit === null && projectStore.cockpitError" class="mb-6 text-xs text-slate-500">
        {{ t('groupIndustry.cockpit.unavailable') }}
      </p>

      <ProjectInventionView :project-id="projectId" :bom-items="projectStore.bomItems" :now="flowNow" />

      <ProjectIskBand v-if="flowLoaded" :band="iskBand" />

      <div data-testid="flow-section-header" class="flex flex-wrap items-center gap-x-4 gap-y-1" :class="flowCollapsed ? 'mb-6' : 'mb-3'">
        <button
          type="button"
          data-testid="flow-section-toggle"
          :aria-expanded="!flowCollapsed"
          :title="t(flowCollapsed ? 'groupIndustry.flow.expand' : 'groupIndustry.flow.collapse')"
          class="flex items-center gap-2 font-display text-sm font-semibold uppercase tracking-widest text-slate-300 hover:text-cyan-300"
          @click="toggleFlow"
        >
          <svg class="h-3 w-3 flex-none text-slate-500 transition-transform" :class="flowCollapsed ? '' : 'rotate-90'" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
          </svg>
          {{ t('groupIndustry.flow.sectionTitle') }}
        </button>
        <ul v-if="flowCollapsed && flowSummary.length > 0" :aria-label="t('groupIndustry.flow.summaryLabel')" class="flex flex-wrap gap-x-3 gap-y-1 text-xs text-slate-400">
          <li
            v-for="entry in flowSummary"
            :key="entry.state"
            data-testid="flow-summary-state"
            :data-state="entry.state"
            :data-count="entry.count"
          >
            <span class="font-mono text-slate-200">{{ entry.count }}</span> {{ t(`groupIndustry.flow.states.${entry.state}`) }}
          </li>
        </ul>
      </div>

      <div v-if="!flowCollapsed" class="mb-6 grid gap-4 xl:grid-cols-[1fr_320px]">
        <div class="min-w-0">
          <p v-if="stationQuantitiesStore.error !== null" data-testid="flow-quantities-error" role="alert" class="mb-3 border border-red-500/30 bg-red-500/10 px-3 py-2 text-sm text-red-300">
            {{ t('groupIndustry.flow.quantitiesError') }} {{ stationQuantitiesStore.error }}
          </p>
          <div v-if="!flowLoaded" data-testid="flow-loading" class="flex items-center gap-3 text-sm text-slate-400">
            <LoadingSpinner size="sm" />
            <span>{{ t('common.status.loading') }}</span>
          </div>
          <template v-else-if="flowGrid !== null">
            <div class="mb-2 flex justify-end">
              <div class="inline-flex border border-slate-700" role="group">
                <button
                  v-for="view in FLOW_VIEWS"
                  :key="view"
                  type="button"
                  :data-testid="`flow-view-${view}`"
                  :aria-pressed="flowView === view"
                  class="px-3 py-1 font-display text-[11.5px] font-bold uppercase tracking-[0.1em] transition-colors"
                  :class="flowView === view ? 'bg-cyan-400/15 text-cyan-300' : 'text-slate-500 hover:text-slate-300'"
                  @click="flowView = view"
                >{{ t(`groupIndustry.flowPlanning.views.${view}`) }}</button>
              </div>
            </div>
            <ProjectFlowGrid
              v-if="flowView === 'flux'"
              ref="flowGridRoot"
              :grid="flowGrid"
              :personal-use="project.personalUse === true"
              :selected-key="selectedCardKey"
              @select="selectedCardKey = $event"
              @open-column="activeTab = detailTabOfFlowColumn($event)"
            />
            <ProjectFlowPlanning v-else :project-id="projectId" :grid="flowGrid" :bom-items="projectStore.bomItems" />
          </template>
        </div>
        <div class="min-w-0 space-y-4">
          <ProjectFlowActions
            :actions="placeActionsStore.actions"
            :loading="placeActionsStore.loading"
            :error="placeActionsStore.error"
            @select-action="openActionTarget"
          />
          <ProjectFlowCardDetail
            v-if="selectedCard !== null"
            :key="selectedCard.key"
            ref="cardDetail"
            :project-id="projectId"
            :card="selectedCard"
            :line="lineOfCard(selectedCard, projectStore.bomItems)"
            :project="project"
            :can-link-jobs="isAcceptedMember"
            :can-record-sales="canRecordSales"
            :can-switch-sourcing="isOwnerOrAdmin && !isCompleted"
            @close="selectedCardKey = null"
            @switched="onBuyOrBuildSwitched"
          />
        </div>
      </div>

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
          <ProjectSection
            v-if="tab === 'bom'"
            section-key="bom"
            :open="activeTab === 'bom'"
            @toggle="toggleSection('bom')"
          >
            <template #title>{{ t('groupIndustry.tabs.sourcing') }}</template>
            <template #badge>
              <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-slate-700 text-slate-400">{{ materialsCount }}</span>
            </template>
            <div class="relative rounded-xl" :class="{ 'hud-updated': projectUpdated }">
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
                  @saved="onBlacklistSaved"
                />

                <ProjectInventionExclusionToggle
                  :project-id="projectId"
                  :status="project.status"
                  :can-edit="isOwnerOrAdmin"
                  :excludes-invention="project.excludesInvention"
                  @saved="onInventionExclusionSaved"
                />
              </ProjectPrepareBlock>

              <IntermediateStockProposal
                v-if="(isOwner || isAcceptedMember) && !isCompleted"
                :project-id="projectId"
                :project-status="project.status"
                @validated="onContributionSubmitted"
              />

              <T2BlueprintCopyProposal
                v-if="isOwner && !isCompleted"
                :project-id="projectId"
                :project-status="project.status"
                @declared="onContributionSubmitted"
              />

              <!-- Materials Table -->
              <BomTable @contribute="openContributeModal" />

              <CollapsibleSourcing
                :complete="sourcingComplete"
                :collapsed="sourcingCollapsed"
                :material-count="projectStore.materials.length"
                @toggle="toggleSourcing"
                @open-chain="activeTab = 'chain'"
              >
                <MaterialSourcing :project-id="projectId" />

                <ProjectPurchasesToDeliver
                  :project-id="projectId"
                  :can-edit="isOwnerOrAdmin"
                  @edit-containers="openEditModalOnContainers"
                />

                <ProjectCourier :project-id="projectId" />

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

          <ProjectSection
            v-else-if="tab === 'contributions'"
            section-key="contributions"
            :open="activeTab === 'contributions'"
            @toggle="toggleSection('contributions')"
          >
            <template #title>{{ t('groupIndustry.tabs.contributions') }}</template>
            <template v-if="pendingContributionCount !== null && pendingContributionCount > 0" #badge>
              <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-amber-500/15 text-amber-400">{{ pendingContributionCount }}</span>
            </template>
            <div class="relative rounded-xl" :class="{ 'hud-updated': projectUpdated }">
              <ContributionTable :project-id="projectId" :is-admin="isOwnerOrAdmin">
                <template #actions>
                  <button
                    v-if="!isCompleted"
                    @click="openContributeModal()"
                    class="px-4 py-2.5 btn-primary text-sm flex items-center gap-2"
                  >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    {{ t('groupIndustry.detail.addContribution') }}
                  </button>
                </template>
              </ContributionTable>
            </div>
          </ProjectSection>

          <ProjectSection
            v-else-if="tab === 'distribution'"
            section-key="distribution"
            :open="activeTab === 'distribution'"
            @toggle="toggleSection('distribution')"
          >
            <template #title>{{ t('groupIndustry.tabs.finances') }}</template>
            <div class="relative rounded-xl" :class="{ 'hud-updated': projectUpdated }">
              <div v-if="distributionStore.loadingDistribution && !distributionStore.distribution" data-testid="distribution-loading" class="flex items-center gap-3 text-sm text-slate-400 mb-8">
                <LoadingSpinner size="sm" />
                <span>{{ t('common.status.loading') }}</span>
              </div>
              <template v-else>
                <FinancialCascade v-if="!showSettlementBlock" />
                <FinancialSummary v-if="!project?.personalUse" />
                <SellForecastCard v-if="!project?.personalUse" :project-id="projectId" />
                <DistributionTable v-if="!showSettlementBlock && !isWorkedOnAlone && !project?.personalUse" />
                <ProjectTransfers v-if="!showSettlementBlock && !isWorkedOnAlone && !project?.personalUse" :project-id="projectId" />
                <ProjectDiscordRecap v-if="!showSettlementBlock" class="mt-8" />
              </template>
            </div>
          </ProjectSection>

          <ProjectSection
            v-else-if="tab === 'sales'"
            section-key="sales"
            :open="activeTab === 'sales'"
            @toggle="toggleSection('sales')"
          >
            <template #title>{{ t('groupIndustry.tabs.sales') }}</template>
            <div class="relative rounded-xl" :class="{ 'hud-updated': projectUpdated }">
              <template v-for="section in salesTabSections" :key="section">
                <ProjectSellOrdersSection v-if="section === 'sellOrders'" :project-id="projectId" />
                <SalesTable v-else-if="section === 'sales'" :project-id="projectId" :is-admin="isOwnerOrAdmin" :can-record="canRecordSales" :is-completed="isCompleted" />
                <SaleSuggestionsPanel v-else-if="section === 'transactionsToLink' && canRecordSales && !isCompleted" :project-id="projectId" />
                <ContractSaleSuggestions v-else-if="section === 'contractsToLink' && canRecordSales && !isCompleted" :project-id="projectId" />
              </template>
            </div>
          </ProjectSection>

          <ProjectSection
            v-else-if="tab === 'chain'"
            section-key="chain"
            :open="activeTab === 'chain'"
            @toggle="toggleSection('chain')"
          >
            <template #title>{{ t('groupIndustry.tabs.chain') }}</template>
            <div class="relative rounded-xl space-y-6">
              <div data-testid="project-jobs-section">
                <ProductionChain
                  :project-id="projectId"
                  :excludes-invention="project.excludesInvention"
                  :can-mark="isOwnerOrAdmin && !isCompleted"
                  :markable-node-ids="markableNodeIds"
                  :can-match-jobs="isOwner"
                      :can-link-jobs="isAcceptedMember"
                  @marked="refreshGroupProject.cockpit(projectId)"
                  @contribute="openContributeModal"
                  @open-sourcing="activeTab = 'bom'"
                />
              </div>
              <ProjectResearch :project-id="projectId" />
              <ProjectStructureHealth :project-id="projectId" />
            </div>
          </ProjectSection>

          <ProjectSection
            v-else-if="tab === 'invention'"
            section-key="invention"
            :open="activeTab === 'invention'"
            @toggle="toggleSection('invention')"
          >
            <template #title>{{ t('groupIndustry.tabs.invention') }}</template>
            <div class="relative rounded-xl">
              <ProjectInvention
                :project-id="projectId"
                :can-edit="isOwnerOrAdmin && !isCompleted"
                @applied="onBlacklistSaved"
              />
            </div>
          </ProjectSection>

          <ProjectSection
            v-else-if="tab === 'journal'"
            section-key="journal"
            :open="activeTab === 'journal'"
            @toggle="toggleSection('journal')"
          >
            <template #title>{{ t('groupIndustry.tabs.journal') }}</template>
            <div class="relative rounded-xl">
              <div
                v-if="activityStore.error !== null"
                data-testid="project-journal-error"
                role="alert"
                class="mb-4 p-3 rounded border border-red-500/30 bg-red-500/10 text-sm text-red-300"
              >
                <p class="font-semibold">{{ t('groupIndustry.journal.loadError') }}</p>
                <p class="mt-1 break-words">{{ activityStore.error }}</p>
              </div>
              <ProjectJournal
                :events="activityStore.events"
                :running-jobs="activityStore.runningJobs"
                :live="syncStore.isConnected"
              />
            </div>
          </ProjectSection>

          <ProjectSection
            v-else-if="tab === 'members'"
            section-key="members"
            :open="activeTab === 'members'"
            @toggle="toggleSection('members')"
          >
            <template #title>{{ t('groupIndustry.tabs.team') }}</template>
            <template #badge>
              <span class="ml-1.5 rounded px-1.5 py-0.5 text-xs font-medium normal-case tracking-normal bg-slate-700 text-slate-400">{{ memberCount }}</span>
            </template>
            <div class="relative rounded-xl" :class="{ 'hud-updated': projectUpdated }">
              <p class="mb-6 text-sm text-slate-400">
                {{ t('groupIndustry.detail.activeMembers', distributionStore.members.filter(m => m.status === 'accepted').length) }}
                <template v-if="distributionStore.members.filter(m => m.status === 'pending').length > 0">
                  &middot; {{ t('groupIndustry.detail.pendingMembers', { count: distributionStore.members.filter(m => m.status === 'pending').length }) }}
                </template>
              </p>

              <MemberTable :project-id="projectId" :is-admin="isOwnerOrAdmin" :is-owner="isOwner" :owner-corporation-id="project.ownerCorporationId" @left="handleLeaveProject" />
              <PendingRequestsTable :project-id="projectId" :is-admin="isOwnerOrAdmin" />
              <ShareLinkCard v-if="project.shortLinkCode" :short-link-code="project.shortLinkCode" />
            </div>
          </ProjectSection>
        </template>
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

    <!-- Edit Project Modal -->
    <BaseModal
      :show="showEditModal"
      :title="t('groupIndustry.detail.editProject')"
      panel-class="border-slate-700 max-w-md"
      @close="showEditModal = false"
    >
      <!-- Header -->
      <template #title="{ titleId }">
        <div class="px-6 py-5 border-b border-slate-800 flex items-center justify-between">
          <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ t('groupIndustry.detail.editProject') }}</h2>
          <button
            class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 flex items-center justify-center text-slate-400 hover:text-slate-200 transition-colors"
            @click="showEditModal = false"
            :aria-label="t('common.actions.close')"
          >
            <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>
      </template>

      <!-- Body -->
      <div class="px-6 py-5 space-y-4">
        <div>
          <label :for="editNameFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.name') }}</label>
          <input
            :id="editNameFieldId"
            v-model="editForm.name"
            type="text"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none"
            :placeholder="t('groupIndustry.detail.editFields.namePlaceholder')"
          />
        </div>
        <div>
          <label :for="editContainerNameFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.containerName') }}</label>
          <textarea
            :id="editContainerNameFieldId"
            ref="editContainerNamesField"
            v-model="editForm.containerNames"
            rows="3"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none"
            :placeholder="t('groupIndustry.detail.editFields.containerPlaceholder')"
          />
        </div>
        <div class="grid grid-cols-2 gap-4">
          <div>
            <label :for="editBrokerFeeFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.brokerFee') }}</label>
            <input
              :id="editBrokerFeeFieldId"
              v-model.number="editForm.brokerFeePercent"
              type="number"
              step="0.01"
              min="0"
              max="100"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none"
            />
          </div>
          <div>
            <label :for="editSalesTaxFieldId" class="block text-sm font-medium text-slate-400 mb-1">{{ t('groupIndustry.detail.editFields.salesTax') }}</label>
            <input
              :id="editSalesTaxFieldId"
              v-model.number="editForm.salesTaxPercent"
              type="number"
              step="0.01"
              min="0"
              max="100"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none"
            />
          </div>
        </div>
        <p v-if="editFeesUnknown" class="text-xs text-amber-400">{{ t('groupIndustry.detail.editFields.feesUnknownHint') }}</p>
        <SellStructureSelect
          v-model="editForm.sellStructureId"
          :current-structure="currentSellStructure"
          :disabled="isCompleted"
          :preselect-preferred="false"
        />
        <p v-if="editForm.sellStructureId === null" data-testid="sell-structure-unset" class="text-xs text-slate-500">{{ t('groupIndustry.sellStructure.notSet') }}</p>
        <ProducerCharactersSelect v-model="editForm.producerCharacterIds" :disabled="isCompleted" />
        <div>
          <label class="flex items-center gap-2.5 cursor-pointer">
            <input
              v-model="editForm.private"
              data-testid="edit-project-private"
              type="checkbox"
              class="w-3.5 h-3.5 rounded border-slate-600 bg-slate-800 accent-cyan-500 cursor-pointer"
            />
            <span class="text-sm font-medium text-slate-400">{{ t('groupIndustry.detail.editFields.private') }}</span>
          </label>
          <p class="text-xs text-slate-500 mt-1.5">{{ t('groupIndustry.modals.newProject.privateHint') }}</p>
        </div>

        <p v-if="editError" class="text-sm text-red-400">{{ editError }}</p>
      </div>

      <!-- Footer -->
      <div class="px-6 py-4 border-t border-slate-800 flex items-center justify-end gap-3">
        <button
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
          @click="showEditModal = false"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          class="px-6 py-2.5 btn-primary text-sm flex items-center gap-2"
          :disabled="isEditSaving"
          @click="handleEditSave"
        >
          <svg v-if="isEditSaving" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          {{ t('common.actions.save') }}
        </button>
      </div>
    </BaseModal>

    <!-- Delete Confirm Modal -->
    <BaseModal
      :show="showDeleteConfirm"
      :title="t('groupIndustry.detail.deleteConfirm.title')"
      panel-class="border-slate-700 max-w-sm"
      @close="showDeleteConfirm = false"
    >
      <!-- Header -->
      <template #title="{ titleId }">
        <div class="px-6 py-5 border-b border-slate-800">
          <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ t('groupIndustry.detail.deleteConfirm.title') }}</h2>
        </div>
      </template>

      <!-- Body -->
      <div class="px-6 py-5">
        <p class="text-sm text-slate-400">{{ t('groupIndustry.detail.deleteConfirm.message') }}</p>
        <p v-if="projectStore.error" class="mt-3 text-sm text-red-400">{{ projectStore.error }}</p>
      </div>

      <!-- Footer -->
      <div class="px-6 py-4 border-t border-slate-800 flex items-center justify-end gap-3">
        <button
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
          @click="showDeleteConfirm = false"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          class="px-6 py-2.5 bg-red-600 hover:bg-red-500 rounded-lg text-white text-sm font-medium flex items-center gap-2 transition-all disabled:opacity-50"
          :disabled="isDeleting"
          @click="handleDeleteProject"
        >
          <svg v-if="isDeleting" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          {{ t('common.actions.delete') }}
        </button>
      </div>
    </BaseModal>

    <BaseModal
      :show="showCompleteConfirm"
      :title="t('groupIndustry.detail.completeConfirm.title')"
      panel-class="border-slate-700 max-w-lg"
      @close="showCompleteConfirm = false"
    >
      <template #title="{ titleId }">
        <div class="px-6 py-5 border-b border-slate-800">
          <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ t('groupIndustry.detail.completeConfirm.title') }}</h2>
        </div>
      </template>

      <div class="px-6 py-5">
        <p class="text-sm text-slate-400">{{ t('groupIndustry.detail.completeConfirm.message') }}</p>
        <template v-if="settlementStore.settlement">
          <h3 class="mt-4 mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.completeConfirm.checksTitle') }}</h3>
          <ClosingChecksList :checks="settlementStore.settlement.checks" :personal-use="project?.personalUse" @open-tab="openTabFromClosingChecks" />
        </template>
        <p v-if="statusError" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
      </div>

      <div class="px-6 py-4 border-t border-slate-800 flex items-center justify-end gap-3">
        <button
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
          @click="showCompleteConfirm = false"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          class="px-6 py-2.5 btn-success text-sm flex items-center gap-2"
          :disabled="isAdvancingStatus"
          @click="advanceStatus"
        >
          <svg v-if="isAdvancingStatus" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          {{ t('groupIndustry.detail.completeConfirm.confirm') }}
        </button>
      </div>
    </BaseModal>
    <BaseModal
      :show="showSellingConfirm"
      :title="t('groupIndustry.detail.sellingConfirm.title')"
      panel-class="border-slate-700 max-w-lg"
      @close="showSellingConfirm = false"
    >
      <template #title="{ titleId }">
        <div class="px-6 py-5 border-b border-slate-800">
          <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ t('groupIndustry.detail.sellingConfirm.title') }}</h2>
        </div>
      </template>

      <div class="px-6 py-5" data-testid="selling-confirm">
        <p class="text-sm text-slate-400">{{ t('groupIndustry.detail.sellingConfirm.message') }}</p>
        <section v-if="unfinishedLines.uncoveredMaterials.length > 0" class="mt-4" data-testid="selling-confirm-uncovered">
          <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.sellingConfirm.uncoveredTitle') }}</h3>
          <ul class="max-h-40 space-y-1 overflow-y-auto rounded-sm border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-sm text-amber-200">
            <li v-for="line in unfinishedLines.uncoveredMaterials" :key="line.id" class="flex justify-between gap-3 font-mono text-xs">
              <span class="min-w-0 truncate">{{ line.typeName }}</span>
              <span>× {{ formatNumber(line.remainingQuantity, 0) }}</span>
            </li>
          </ul>
        </section>
        <section v-if="unfinishedLines.undeliveredJobs.length > 0" class="mt-4" data-testid="selling-confirm-undelivered">
          <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.sellingConfirm.undeliveredTitle') }}</h3>
          <ul class="max-h-40 space-y-1 overflow-y-auto rounded-sm border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-sm text-amber-200">
            <li v-for="line in unfinishedLines.undeliveredJobs" :key="line.id" class="flex justify-between gap-3 font-mono text-xs">
              <span class="min-w-0 truncate">{{ line.typeName }}</span>
              <span>× {{ formatNumber(line.remainingQuantity, 0) }}</span>
            </li>
          </ul>
        </section>
        <p v-if="statusError" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
      </div>

      <div class="px-6 py-4 border-t border-slate-800 flex items-center justify-end gap-3">
        <button
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
          data-testid="selling-confirm-cancel"
          @click="showSellingConfirm = false"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          class="px-6 py-2.5 btn-success text-sm flex items-center gap-2"
          data-testid="selling-confirm-button"
          :disabled="isAdvancingStatus"
          @click="advanceStatus"
        >
          <svg v-if="isAdvancingStatus" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          {{ t('groupIndustry.detail.sellingConfirm.confirm') }}
        </button>
      </div>
    </BaseModal>
    <BaseModal
      :show="showStartConfirm"
      :title="nextStatusLabel('in_progress')"
      panel-class="border-slate-700 max-w-lg"
      @close="showStartConfirm = false"
    >
      <template #title="{ titleId }">
        <div class="px-6 py-5 border-b border-slate-800">
          <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ nextStatusLabel('in_progress') }}</h2>
        </div>
      </template>

      <div class="px-6 py-5" data-testid="start-confirm">
        <p class="text-sm text-slate-400">{{ t('groupIndustry.detail.startConfirm.message') }}</p>
        <section v-if="startLocks" class="mt-4" data-testid="start-confirm-locks">
          <h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ t('groupIndustry.detail.startConfirm.locksTitle') }}</h3>
          <ul class="space-y-1 rounded-sm border border-amber-500/30 bg-amber-500/5 px-3 py-2 text-sm text-amber-200">
            <li class="text-xs">{{ startLocks.blacklist }}</li>
            <li class="text-xs">{{ startLocks.invention }}</li>
          </ul>
        </section>
        <p v-if="statusError" class="mt-3 text-sm text-red-400">{{ statusError }}</p>
      </div>

      <div class="px-6 py-4 border-t border-slate-800 flex items-center justify-end gap-3">
        <button
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
          data-testid="start-confirm-cancel"
          @click="showStartConfirm = false"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          class="px-6 py-2.5 btn-primary text-sm flex items-center gap-2"
          data-testid="start-confirm-button"
          :disabled="isAdvancingStatus"
          @click="advanceStatus"
        >
          <svg v-if="isAdvancingStatus" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          {{ nextStatusLabel('in_progress') }}
        </button>
      </div>
    </BaseModal>
  </MainLayout>
</template>
