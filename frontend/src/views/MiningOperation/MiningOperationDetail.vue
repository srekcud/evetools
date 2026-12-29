<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import SkeletonCard from '@/components/common/SkeletonCard.vue'
import ConfirmModal from '@/components/common/ConfirmModal.vue'
import MiningClosingLedger from '@/components/mining-operation/MiningClosingLedger.vue'
import MiningCompleteOperation from '@/components/mining-operation/MiningCompleteOperation.vue'
import MiningCorrectionModal from '@/components/mining-operation/MiningCorrectionModal.vue'
import MiningFleetStorage from '@/components/mining-operation/MiningFleetStorage.vue'
import MiningFreezeShares from '@/components/mining-operation/MiningFreezeShares.vue'
import MiningHaulerPlan from '@/components/mining-operation/MiningHaulerPlan.vue'
import MiningModuleTabs from '@/components/mining-module/MiningModuleTabs.vue'
import MiningOperationLinkedChunk from '@/components/mining-operation/MiningOperationLinkedChunk.vue'
import MiningInvitationLink from '@/components/mining-operation/MiningInvitationLink.vue'
import MiningMinedQuantities from '@/components/mining-operation/MiningMinedQuantities.vue'
import MiningMinersEstimate from '@/components/mining-operation/MiningMinersEstimate.vue'
import MiningOperationMembers from '@/components/mining-operation/MiningOperationMembers.vue'
import MiningOperationRecap from '@/components/mining-operation/MiningOperationRecap.vue'
import MiningOperationSites from '@/components/mining-operation/MiningOperationSites.vue'
import MiningOperationShareRecap from '@/components/mining-operation/MiningOperationShareRecap.vue'
import MiningOperationStepper from '@/components/mining-operation/MiningOperationStepper.vue'
import MiningPayments from '@/components/mining-operation/MiningPayments.vue'
import MiningSettleOperation from '@/components/mining-operation/MiningSettleOperation.vue'
import MiningShareTable from '@/components/mining-operation/MiningShareTable.vue'
import MiningStartModal from '@/components/mining-operation/MiningStartModal.vue'
import MiningStartSnapshots from '@/components/mining-operation/MiningStartSnapshots.vue'
import MiningStatusBadge from '@/components/mining-operation/MiningStatusBadge.vue'
import MiningStockpileCoverage from '@/components/mining-operation/MiningStockpileCoverage.vue'
import OreSalePanel from '@/components/ledger/OreSalePanel.vue'
import { useStockpileCoverage } from '@/composables/useStockpileCoverage'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import MiningUnitPrices from '@/components/mining-operation/MiningUnitPrices.vue'
import MiningValuationRules from '@/components/mining-operation/MiningValuationRules.vue'
import MiningValuationSettings from '@/components/mining-operation/MiningValuationSettings.vue'
import { useCompanionDetachShortcut } from '@/composables/useCompanionDetachShortcut'
import { useAuthStore } from '@/stores/auth'
import { useMiningCompanionStore } from '@/stores/miningCompanion'
import {
  useMiningOperationStore,
  type DeclareMiningFleetStorageInput,
  type MiningOperationMember,
  type UpdateMiningFleetStorageInput,
  type UpdateMiningValuationInput,
} from '@/stores/miningOperation'
import { useMiningSiteStore } from '@/stores/miningSite'
import { useSyncStore } from '@/stores/sync'
import { formatWhole } from './miningOperationQuantity'
import { formatEveClock, formatEveDateTime } from './miningOperationTime'
import { formatDuration } from '@/utils/formatDuration'
import { missingTypeNames, unknownParticipantNames } from './miningOperationValuation'

type PendingConfirmation = 'renew' | 'delete' | 'end' | 'depart' | 'freeze' | 'settle' | 'complete' | 'remove' | 'leave' | null

const MEMBER_ACTIONS_RELOADING_THE_OPERATION = [
  'member_joined',
  'member_updated',
  'member_removed',
  'join_code_renewed',
  'operation_started',
  'operation_ended',
  'member_departed',
  'quantity_corrected',
  'shares_frozen',
  'operation_settled',
  'operation_completed',
]
const VALUATION_ACTION = 'valuation_updated'
const PAYMENT_ACTION = 'payment_updated'
const FLEET_STORAGE_ACTION = 'fleet_storage_updated'
const SITE_SCAN_ACTION = 'site_scan_recorded'
const SITE_NEXT_STARTED_ACTION = 'site_next_started'
const HANGAR_EMPTIED_ACTION = 'fleet_hangar_emptied'
const SITE_RELOADING_ACTIONS = [SITE_SCAN_ACTION, SITE_NEXT_STARTED_ACTION]
const CORPORATION_ASSETS_SYNC_COMPLETED = 'completed'
const CORPORATION_ASSETS_REFRESH_WITHOUT_SYNC = ['up_to_date', 'in_progress']
const PAYMENT_STATUSES = ['shares', 'settled']
const FULL_PERCENT = 100
const SNAPSHOT_SYNC_TYPE = 'mining-operation-snapshot'
const CLOCK_TICK_MILLISECONDS = 1000
const PRESENCE_HEARTBEAT_SECONDS = 30
const PRESENCE_MEMBERS_RELOAD_SECONDS = 60
const HAULER_PLAN_RELOAD_SECONDS = 60
const MILLISECONDS_PER_SECOND = 1000
const PRESENCE_CHANGED_ACTION = 'presence_changed'

const { t, locale } = useI18n()
const route = useRoute()
const router = useRouter()
const store = useMiningOperationStore()
const authStore = useAuthStore()
const { coverage: stockpileCoverage, hasError: stockpileCoverageFailed, load: loadStockpileCoverage } = useStockpileCoverage()
const syncStore = useSyncStore()
const siteStore = useMiningSiteStore()
const companion = useMiningCompanionStore()

const operationId = computed(() => String(route.params.id))
const operation = computed(() => store.currentOperation)
const OPERATION_SKELETON_CARDS = 2

const loading = ref(true)
const actionFailure = ref<string | null>(null)
const confirmation = ref<PendingConfirmation>(null)
const memberToRemove = ref<MiningOperationMember | null>(null)
const confirming = ref(false)
const memberToRemoveName = computed(() => memberToRemove.value?.characterName ?? t('miningOperation.unknownPilot'))
const startModalOpen = ref(false)
const correctionModalOpen = ref(false)
const correctionFailure = ref<string | null>(null)
const submitting = ref(false)
const savingSettings = ref(false)
const awaitingAssetsSync = ref(false)
const sitesFailure = ref<string | null>(null)
const now = ref(Date.now())
let clockTicker: ReturnType<typeof setInterval> | null = null
let presenceHeartbeatTicker: ReturnType<typeof setInterval> | null = null
let presenceMembersTicker: ReturnType<typeof setInterval> | null = null
let haulerPlanTicker: ReturnType<typeof setInterval> | null = null

const participates = computed(() => operation.value?.myStatus === 'accepted')
const isOwner = computed(() => operation.value?.myRole === 'owner')
const canAdminister = computed(() => participates.value && (isOwner.value || operation.value?.myRole === 'admin'))
const showsShareRecap = computed(() => participates.value && (operation.value?.status === 'closing' || operation.value?.status === 'shares' || operation.value?.status === 'settled' || operation.value?.status === 'completed'))
const archived = computed(() => operation.value?.status === 'settled' || operation.value?.status === 'completed')
const canCreateSite = computed(() => participates.value && !archived.value)
const acceptsParticipants = computed(() => operation.value?.status === 'planned' || operation.value?.status === 'in_progress')
const canLeave = computed(() => {
  const current = operation.value
  if (current === null || isOwner.value) return false
  if (current.myStatus === 'pending') return !archived.value
  return current.myStatus === 'accepted' && current.status === 'planned'
})
const canDelete = computed(() => isOwner.value && operation.value?.status === 'planned')
const canStart = computed(() => canAdminister.value && operation.value?.status === 'planned')
const canEnd = computed(() => canAdminister.value && operation.value?.status === 'in_progress')
const canDepart = computed(() => participates.value && operation.value?.status === 'in_progress' && operation.value.myDepartedAt === null)
const tracksPresence = computed(() => participates.value && operation.value?.status === 'in_progress')
const sendsHeartbeat = computed(() => tracksPresence.value && operation.value?.myDepartedAt === null)
const ORE_SALE_STATUSES = ['closing', 'shares', 'settled', 'completed']
const showsOreSale = computed(() => participates.value && ORE_SALE_STATUSES.includes(operation.value?.status ?? ''))
const oreSaleKey = computed(() => `${operation.value?.status}:${operationLedger.value?.participants.find(participant => participant.memberId === ownMemberId.value)?.state}`)
const showsStockpileCoverage = computed(() => participates.value && (operation.value?.status === 'closing' || operation.value?.status === 'completed'))
const valuation = computed(() => (store.valuation?.operationId === operationId.value ? store.valuation : null))
const fleetStorage = computed(() => (store.fleetStorage?.operationId === operationId.value ? store.fleetStorage : null))
const fleetStorageVerification = computed(() => (store.fleetStorageVerification?.operationId === operationId.value ? store.fleetStorageVerification : null))
const showsFleetStorage = computed(() => participates.value && fleetStorage.value?.available === true && !archived.value)
const checksFleetStorageContainer = computed(() => operation.value?.status === 'closing' || operation.value?.status === 'shares')
const rulesFleetStorageRecipientName = computed(() => (fleetStorage.value === null ? (operation.value?.fleetStorageRecipientName ?? null) : fleetStorage.value.recipientName))
const eachForThemselves = computed(() => operation.value?.splitMode === 'each_for_themselves')
const showsFreezeAction = computed(() => operation.value?.status === 'closing' && canAdminister.value && !eachForThemselves.value)
const showsCompleteAction = computed(() => operation.value?.status === 'closing' && canAdminister.value && eachForThemselves.value)
const showsSettleAction = computed(() => operation.value?.status === 'shares' && canAdminister.value && valuation.value !== null)
const showsStepAction = computed(() => canStart.value || canEnd.value || ((showsFreezeAction.value || showsCompleteAction.value) && valuation.value !== null) || showsSettleAction.value)
const showsMinersEstimate = computed(() => operation.value?.status === 'planned' && participates.value)
const showsHaulerPlan = computed(() => participates.value && operation.value?.status === 'in_progress' && !eachForThemselves.value)
const haulerPlan = computed(() => (showsHaulerPlan.value && store.haulerPlan?.operationId === operationId.value ? store.haulerPlan : null))
const canDeclareEmptied = computed(() => canAdminister.value || (ownMemberId.value !== null && fleetStorage.value?.recipientMemberId === ownMemberId.value))
const haulerTypeNames = computed<Record<number, string>>(() =>
  Object.fromEntries((valuation.value?.unitPrices ?? []).flatMap(price => (price.typeName === null ? [] : [[price.typeId, price.typeName]]))),
)
const showsPayments = computed(() => participates.value && PAYMENT_STATUSES.includes(operation.value?.status ?? ''))
const paidPaymentsCount = computed(() => store.payments.filter(payment => payment.paid).length)
const paymentsKpiClass = computed(() => (paidPaymentsCount.value === store.payments.length ? 'text-emerald-300' : 'text-amber-300'))
const rulesSettings = computed(() => valuation.value?.settings ?? operation.value?.valuationSettings ?? null)
const marketLabel = computed(() => {
  const settings = rulesSettings.value
  return settings?.valuationMarket === 'structure' ? (settings.structureName ?? t('miningOperation.valuation.market.structure')) : t('miningOperation.valuation.market.jita')
})
const ownMemberId = computed(() => store.members.find(member => member.characters.some(character => ownCharacterIds.value.includes(character.id)))?.id ?? null)
const unknownCauses = computed(() => {
  const current = valuation.value
  if (current === null) return ''
  const causes: string[] = []
  const names = unknownParticipantNames(current, t('miningOperation.unknownPilot'))
  if (names !== '') causes.push(t('miningOperation.freeze.blockers.quantities_not_known', { names }))
  const types = missingTypeNames(current)
  if (types !== '') causes.push(t('miningOperation.freeze.blockers.prices_missing', { types }))
  return causes.join(' ; ')
})
const sharesFrozenKpis = computed(() => {
  const current = valuation.value
  const settings = current?.settings
  if (current === null || settings === undefined) return []
  const toShare = current.participants.reduce<number | null>((sum, participant) => (sum === null || participant.share === null ? null : sum + participant.share), 0)
  return [
    { label: t('miningOperation.shares.kpi.total'), value: current.totalValue },
    { label: t('miningOperation.shares.kpi.booster', { percent: settings.boosterCutPercent }), value: current.boosterCut },
    { label: t('miningOperation.shares.kpi.toShare', { percent: FULL_PERCENT - settings.boosterCutPercent - settings.corporationCutPercent }), value: toShare },
    { label: t('miningOperation.shares.kpi.iskPerHour'), value: current.iskPerHour },
  ]
})
const completedKpis = computed(() => {
  const current = valuation.value
  const currentOperation = operation.value
  if (current === null || currentOperation === null) return []
  return [
    { label: t('miningOperation.shares.kpi.total'), value: current.totalValue === null ? null : formatWhole(current.totalValue, locale.value) },
    { label: t('miningOperation.shares.kpi.iskPerHour'), value: current.iskPerHour === null ? null : formatWhole(current.iskPerHour, locale.value) },
    { label: t('miningOperation.shares.kpi.duration'), value: current.durationSeconds === null ? null : formatDuration(current.durationSeconds, { style: 'clock' }) },
    { label: t('miningOperation.detail.participants'), value: String(currentOperation.participantsCount) },
  ]
})
const operationLedger = computed(() => (store.ledger?.operationId === operationId.value ? store.ledger : null))
const departures = computed(() =>
  (operationLedger.value?.participants ?? []).flatMap(participant =>
    participant.departedAt === null
      ? []
      : [{ memberId: participant.memberId, name: participant.characterName ?? t('miningOperation.unknownPilot'), time: formatEveClock(participant.departedAt) }],
  ),
)
const runningMeta = computed(() => {
  const current = operation.value
  if (current === null || current.startedAt === null || current.status === 'planned') return null
  return t('miningOperation.running.meta', {
    system: current.solarSystemName ?? t('miningOperation.start.systemNone'),
    time: formatEveClock(current.startedAt),
  })
})
const endSubmitLabel = computed(() => t('miningOperation.end.submit', { time: formatEveClock(new Date(now.value).toISOString()) }))
const ownCharacterIds = computed(() => (authStore.user?.characters ?? []).map(character => character.id))
const ownerName = computed(() => operation.value?.ownerCharacterName ?? t('miningOperation.unknownPilot'))

const canDetachCompanion = computed(() => participates.value && operation.value?.status === 'in_progress')

async function detachCompanion(): Promise<void> {
  if (!canDetachCompanion.value) return
  await companion.detach({ siteId: null, operationId: operationId.value })
}

useCompanionDetachShortcut(detachCompanion)

async function loadSites(): Promise<void> {
  await siteStore.fetchOperationSites(operationId.value)
  sitesFailure.value = siteStore.error
}

async function load(): Promise<void> {
  await store.fetchDetail(operationId.value)
  if (participates.value) {
    await store.fetchMembers(operationId.value)
    await loadSites()
    if (operation.value?.status !== 'planned') {
      await store.fetchLedger(operationId.value)
    }
    if (showsStockpileCoverage.value) {
      await loadStockpileCoverage(operationId.value)
    }
    await store.fetchValuation(operationId.value)
    if (!archived.value) {
      await store.fetchFleetStorage(operationId.value)
    }
    if (checksFleetStorageContainer.value) {
      await store.fetchFleetStorageVerification(operationId.value)
    }
    if (showsPayments.value) {
      await store.fetchPayments(operationId.value)
    }
    if (showsHaulerPlan.value) {
      await store.fetchHaulerPlan(operationId.value)
    }
    if (showsMinersEstimate.value) {
      await store.fetchMinersEstimate(operationId.value)
    }
  }
}

async function runAction(action: () => Promise<unknown>): Promise<void> {
  actionFailure.value = null
  try {
    await action()
  } catch (cause) {
    actionFailure.value = cause instanceof Error ? cause.message : String(cause)
  }
}

function goBackToList(notice?: 'deleted'): void {
  router.push({ name: 'mining-operations', ...(notice ? { query: { notice } } : {}) })
}

async function confirmPending(): Promise<void> {
  const pending = confirmation.value
  confirming.value = true
  await runAction(async () => {
    if (pending === 'renew') {
      await store.renewJoinCode(operationId.value)
    } else if (pending === 'delete') {
      await store.deleteOperation(operationId.value)
      goBackToList('deleted')
    } else if (pending === 'end') {
      await store.end(operationId.value)
      await load()
    } else if (pending === 'depart') {
      await store.depart(operationId.value)
      await load()
    } else if (pending === 'freeze') {
      await store.freezeShares(operationId.value)
      await load()
    } else if (pending === 'settle') {
      await store.settle(operationId.value)
      await load()
    } else if (pending === 'complete') {
      await store.complete(operationId.value)
      await load()
    } else if (pending === 'remove' && memberToRemove.value !== null) {
      await store.removeMember(operationId.value, memberToRemove.value.id)
      await load()
    } else if (pending === 'leave') {
      await store.leave(operationId.value)
      goBackToList()
    }
  })
  confirming.value = false
  confirmation.value = null
  memberToRemove.value = null
}

const acceptMember = (member: MiningOperationMember) =>
  runAction(async () => {
    await store.updateMember(operationId.value, member.id, { status: 'accepted' })
    await load()
  })

const changeRole = (member: MiningOperationMember, role: 'admin' | 'member') =>
  runAction(() => store.updateMember(operationId.value, member.id, { role }))

function askToRemoveMember(member: MiningOperationMember): void {
  memberToRemove.value = member
  confirmation.value = 'remove'
}

function cancelConfirmation(): void {
  confirmation.value = null
  memberToRemove.value = null
}

async function startOperation(solarSystemId: number | null): Promise<void> {
  submitting.value = true
  await runAction(async () => {
    await store.start(operationId.value, solarSystemId)
    startModalOpen.value = false
    await load()
  })
  submitting.value = false
}

const retrySnapshot = (operationCharacterId: string) =>
  runAction(async () => {
    await store.retrySnapshot(operationId.value, operationCharacterId)
    await store.fetchLedger(operationId.value)
  })

async function correctQuantity(operationCharacterId: string, typeId: number, quantity: number): Promise<void> {
  submitting.value = true
  correctionFailure.value = null
  try {
    await store.correctQuantity(operationId.value, operationCharacterId, typeId, quantity)
    correctionModalOpen.value = false
    await store.fetchLedger(operationId.value)
  } catch (cause) {
    correctionFailure.value = cause instanceof Error ? cause.message : String(cause)
  } finally {
    submitting.value = false
  }
}

async function saveSettings(patch: UpdateMiningValuationInput): Promise<void> {
  savingSettings.value = true
  await runAction(() => store.updateValuation(operationId.value, patch))
  savingSettings.value = false
}

async function reloadFleetStorageFigures(): Promise<void> {
  await store.fetchValuation(operationId.value)
  if (checksFleetStorageContainer.value) await store.fetchFleetStorageVerification(operationId.value)
}

const saveFleetStorage = (patch: UpdateMiningFleetStorageInput) =>
  runAction(async () => {
    await store.updateFleetStorage(operationId.value, patch)
    await reloadFleetStorageFigures()
  })

const declareFleetStorage = (memberId: string, declaration: DeclareMiningFleetStorageInput) =>
  runAction(async () => {
    await store.declareFleetStorage(operationId.value, memberId, declaration)
    await reloadFleetStorageFigures()
  })

async function refreshCorporationAssets(): Promise<void> {
  awaitingAssetsSync.value = true
  await runAction(async () => {
    const status = await store.refreshCorporationAssets()
    if (CORPORATION_ASSETS_REFRESH_WITHOUT_SYNC.includes(status)) awaitingAssetsSync.value = false
  })
  if (actionFailure.value !== null) awaitingAssetsSync.value = false
}

const declareHangarEmptied = () => runAction(() => store.declareHangarEmptied(operationId.value))

const rereadPrices = () => runAction(() => store.fetchValuation(operationId.value))

const markPayment = (paymentId: string, paid: boolean) => runAction(() => store.markPayment(operationId.value, paymentId, paid))

function amountText(amount: number | null): string {
  return amount === null ? t('miningOperation.quantities.unknown') : formatWhole(amount, locale.value)
}

function openCorrection(): void {
  correctionFailure.value = null
  correctionModalOpen.value = true
}

watch(
  () => syncStore.getSyncProgress(SNAPSHOT_SYNC_TYPE),
  (progress) => {
    if (progress?.data?.operationId === operationId.value) {
      store.fetchLedger(operationId.value)
      store.fetchValuation(operationId.value)
    }
  },
)

watch(
  () => syncStore.getMiningOperationEvent(operationId.value),
  (event) => {
    if (event === null) return
    if (event.action === 'operation_deleted') {
      goBackToList('deleted')
    } else if (MEMBER_ACTIONS_RELOADING_THE_OPERATION.includes(event.action)) {
      load()
    } else if (event.action === PRESENCE_CHANGED_ACTION) {
      store.fetchMembers(operationId.value)
    } else if (event.action === VALUATION_ACTION) {
      store.fetchValuation(operationId.value)
    } else if (event.action === PAYMENT_ACTION) {
      store.fetchPayments(operationId.value)
    } else if (SITE_RELOADING_ACTIONS.includes(event.action)) {
      loadSites()
      if (event.action === SITE_SCAN_ACTION && showsHaulerPlan.value) store.fetchHaulerPlan(operationId.value)
    } else if (event.action === HANGAR_EMPTIED_ACTION) {
      if (showsHaulerPlan.value) store.fetchHaulerPlan(operationId.value)
    } else if (event.action === FLEET_STORAGE_ACTION) {
      store.fetchFleetStorage(operationId.value)
      store.fetchValuation(operationId.value)
      if (checksFleetStorageContainer.value) store.fetchFleetStorageVerification(operationId.value)
    }
  },
)

function stopTicker(ticker: ReturnType<typeof setInterval> | null): null {
  if (ticker !== null) clearInterval(ticker)
  return null
}

watch(sendsHeartbeat, (sends) => {
  presenceHeartbeatTicker = stopTicker(presenceHeartbeatTicker)
  if (!sends) return
  store.recordPresence(operationId.value)
  presenceHeartbeatTicker = setInterval(() => store.recordPresence(operationId.value), PRESENCE_HEARTBEAT_SECONDS * MILLISECONDS_PER_SECOND)
})

watch(tracksPresence, (tracks) => {
  presenceMembersTicker = stopTicker(presenceMembersTicker)
  if (!tracks) return
  presenceMembersTicker = setInterval(() => store.fetchMembers(operationId.value), PRESENCE_MEMBERS_RELOAD_SECONDS * MILLISECONDS_PER_SECOND)
})

watch(showsHaulerPlan, (shows) => {
  haulerPlanTicker = stopTicker(haulerPlanTicker)
  if (!shows) return
  haulerPlanTicker = setInterval(() => store.fetchHaulerPlan(operationId.value), HAULER_PLAN_RELOAD_SECONDS * MILLISECONDS_PER_SECOND)
})

useRefetchOnReconnect(load)

watch(
  () => syncStore.corporationAssetsProgress?.status,
  (status) => {
    if (status === CORPORATION_ASSETS_SYNC_COMPLETED && awaitingAssetsSync.value) {
      awaitingAssetsSync.value = false
      store.fetchFleetStorageVerification(operationId.value)
    }
  },
)

onMounted(async () => {
  store.currentOperation = null
  store.members = []
  store.ledger = null
  store.valuation = null
  store.payments = []
  store.fleetStorage = null
  store.fleetStorageVerification = null
  store.haulerPlan = null
  store.haulerPlanError = null
  store.minersEstimate = null
  store.minersEstimateError = null
  siteStore.operationSites = []
  clockTicker = setInterval(() => {
    now.value = Date.now()
  }, CLOCK_TICK_MILLISECONDS)
  await load()
  loading.value = false
})

onBeforeUnmount(() => {
  if (clockTicker !== null) clearInterval(clockTicker)
  presenceHeartbeatTicker = stopTicker(presenceHeartbeatTicker)
  presenceMembersTicker = stopTicker(presenceMembersTicker)
  haulerPlanTicker = stopTicker(haulerPlanTicker)
})
</script>

<template>
  <MainLayout>
    <div class="mx-auto max-w-5xl px-6 py-8">
      <MiningModuleTabs active="operations" />

      <SkeletonCard v-if="loading" :label="t('common.actions.loading')" :count="OPERATION_SKELETON_CARDS" />

      <p v-else-if="operation === null" class="eve-card p-8 text-center text-sm text-red-400" role="alert">{{ store.error }}</p>

      <div v-else class="space-y-5">
        <header class="flex flex-wrap items-start justify-between gap-3">
          <div class="min-w-0">
            <h2 class="truncate font-display text-2xl font-bold text-slate-100" :title="operation.label">{{ operation.label }}</h2>
            <p class="mt-1 truncate text-sm text-slate-400" :title="ownerName">{{ ownerName }}</p>
            <p v-if="runningMeta !== null" class="mt-1 truncate font-mono text-xs text-cyan-200" :title="runningMeta">{{ runningMeta }}</p>
          </div>
          <div class="flex items-center gap-2">
            <button
              v-if="canDetachCompanion"
              type="button"
              data-testid="operation-detach"
              :title="t('miningCompanion.detachTitle')"
              class="rounded-md border border-cyan-500/40 px-3 py-1.5 text-sm text-cyan-200 hover:bg-cyan-500/10"
              @click="detachCompanion"
            >{{ t('miningCompanion.detach') }}</button>
            <MiningStatusBadge :status="operation.status" />
            <span class="shrink-0 rounded-sm border border-slate-600 bg-slate-800 px-2 py-0.5 font-mono text-xs text-slate-300">{{ t(`miningOperation.visibility.${operation.visibility}`) }}</span>
          </div>
        </header>

        <MiningOperationStepper :status="operation.status" :split-mode="operation.splitMode" />

        <div v-if="showsStepAction" class="space-y-3" data-testid="operation-step-action">
          <button v-if="canStart" type="button" class="rounded-md btn-primary px-4 py-2 text-sm" @click="startModalOpen = true">{{ t('miningOperation.start.action') }}</button>
          <button v-if="canEnd" type="button" class="btn-primary px-4 py-2 text-sm" @click="confirmation = 'end'">{{ t('miningOperation.end.action') }}</button>
          <MiningFreezeShares v-if="showsFreezeAction && valuation !== null" :valuation="valuation" @freeze="confirmation = 'freeze'" />
          <MiningCompleteOperation v-if="showsCompleteAction && valuation !== null" :valuation="valuation" @complete="confirmation = 'complete'" />
          <MiningSettleOperation v-if="showsSettleAction" :payments="store.payments" @settle="confirmation = 'settle'" />
        </div>

        <MiningOperationLinkedChunk v-if="operation.chunk !== null" :chunk="operation.chunk" />

        <p v-if="actionFailure !== null" class="text-sm text-red-400" role="alert">{{ actionFailure }}</p>

        <MiningInvitationLink
          v-if="operation.joinCode !== null"
          :join-code="operation.joinCode"
          :can-renew="canAdminister && acceptsParticipants"
          @renew="confirmation = 'renew'"
        />

        <section v-if="participates" class="eve-card p-5">
          <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-display text-sm font-semibold uppercase tracking-[0.2em] text-slate-300">{{ t('miningOperation.detail.participants') }}</h2>
            <p class="font-mono text-xs text-slate-400">{{ t('miningOperation.detail.summary', { participants: operation.participantsCount, characters: operation.charactersCount }) }}</p>
          </div>
          <MiningOperationMembers
            :members="store.members"
            :own-character-ids="ownCharacterIds"
            :can-administer="canAdminister"
            :is-owner="isOwner"
            @accept="acceptMember"
            @remove="askToRemoveMember"
            @promote="member => changeRole(member, 'admin')"
            @demote="member => changeRole(member, 'member')"
          />
          <div v-if="operation.status === 'in_progress' && operationLedger !== null" class="mt-3 border-t border-slate-800 pt-1">
            <MiningStartSnapshots :participants="operationLedger.participants" @retry="retrySnapshot" />
          </div>
        </section>

        <MiningOperationSites
          v-if="participates"
          :operation-id="operationId"
          :sites="siteStore.operationSites"
          :failure="sitesFailure"
          :can-create="canCreateSite"
          :now="now"
        />

        <p v-if="showsHaulerPlan && store.haulerPlanError !== null" class="text-sm text-red-400" role="alert">{{ store.haulerPlanError }}</p>
        <MiningHaulerPlan
          v-if="haulerPlan !== null"
          :plan="haulerPlan"
          :can-declare-emptied="canDeclareEmptied"
          :type-names="haulerTypeNames"
          @declare-emptied="declareHangarEmptied"
        />

        <MiningValuationSettings
          v-if="valuation !== null && participates && acceptsParticipants"
          :settings="valuation.settings"
          :split-mode="operation.splitMode"
          :members="store.members"
          :editable="canAdminister"
          :corporation-known="operation.corporationId !== null"
          :saving="savingSettings"
          @save="saveSettings"
        />

        <MiningFleetStorage
          v-if="showsFleetStorage && fleetStorage !== null && acceptsParticipants"
          :fleet-storage="fleetStorage"
          :valuation="valuation"
          :ledger="operationLedger"
          :verification="null"
          :ended-at="operation.endedAt"
          :can-administer="canAdminister"
          :refreshing="awaitingAssetsSync"
          @update="saveFleetStorage"
          @declare="declareFleetStorage"
          @refresh="refreshCorporationAssets"
        />

        <div v-if="operation.status === 'closing'" class="grid gap-5 lg:grid-cols-3">
          <div class="space-y-5 lg:col-span-2">
            <template v-if="valuation !== null">
              <p v-if="eachForThemselves" class="rounded-sm border border-cyan-500/30 bg-cyan-500/5 px-3 py-1.5 text-xs text-cyan-200">{{ t('miningOperation.shares.eachForThemselvesBanner') }}</p>
              <p v-if="valuation.totalValue === null" class="rounded-sm border border-amber-500/30 bg-amber-500/5 px-3 py-1.5 text-xs text-amber-200" role="alert">{{ t('miningOperation.shares.unknownBanner', { causes: unknownCauses }) }}</p>
              <MiningShareTable
                :valuation="valuation"
                :title="eachForThemselves ? t('miningOperation.shares.valueTitle') : t('miningOperation.shares.previewTitle')"
                :show-shares="!eachForThemselves"
                :own-member-id="ownMemberId"
                :market-label="marketLabel"
                :declarations="fleetStorage?.declarations ?? []"
                @reread="rereadPrices"
              />
            </template>
            <template v-if="operationLedger !== null">
              <MiningClosingLedger :ledger="operationLedger" :now="now" @retry="retrySnapshot" />
              <MiningMinedQuantities :ledger="operationLedger" />
            </template>
          </div>
          <div class="space-y-5">
            <MiningValuationSettings
              v-if="valuation !== null && participates"
              :settings="valuation.settings"
              :split-mode="operation.splitMode"
              :members="store.members"
              :editable="canAdminister"
              :corporation-known="operation.corporationId !== null"
              :saving="savingSettings"
              @save="saveSettings"
            />
            <MiningFleetStorage
              v-if="showsFleetStorage && fleetStorage !== null"
              :fleet-storage="fleetStorage"
              :valuation="valuation"
              :ledger="operationLedger"
              :verification="fleetStorageVerification"
              :ended-at="operation.endedAt"
              :can-administer="canAdminister"
              :refreshing="awaitingAssetsSync"
              @update="saveFleetStorage"
              @declare="declareFleetStorage"
              @refresh="refreshCorporationAssets"
            />
            <MiningUnitPrices v-if="valuation !== null" :title="t('miningOperation.shares.unitPricesRead')" :unit-prices="valuation.unitPrices" />
            <template v-if="operationLedger !== null">
              <section class="eve-card p-5">
                <h2 class="mb-2 font-display text-sm font-semibold uppercase tracking-[0.2em] text-slate-300">{{ t('miningOperation.closing.departures') }}</h2>
                <p v-if="departures.length === 0" class="text-sm text-slate-400">{{ t('miningOperation.closing.noDeparture') }}</p>
                <p v-for="departure in departures" :key="departure.memberId" class="text-sm text-slate-300">{{ t('miningOperation.closing.departed', { name: departure.name, time: departure.time }) }}</p>
              </section>
              <section class="eve-card p-5">
                <h2 class="mb-2 font-display text-sm font-semibold uppercase tracking-[0.2em] text-slate-300">{{ t('miningOperation.correction.title') }}</h2>
                <p class="mb-3 text-sm text-slate-300">{{ t('miningOperation.correction.card') }}</p>
                <button v-if="canAdminister" type="button" class="rounded-md border border-cyan-500/40 px-4 py-2 text-sm text-cyan-200 hover:bg-cyan-500/10" @click="openCorrection">{{ t('miningOperation.correction.action') }}</button>
              </section>
            </template>
          </div>
        </div>

        <div v-else-if="(operation.status === 'shares' || operation.status === 'settled') && valuation !== null" class="space-y-5">
          <p v-if="operation.status === 'settled' && operation.archivedAt !== null" class="rounded-sm border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200" role="status">{{ t('miningOperation.settle.banner', { date: formatEveDateTime(operation.archivedAt) }) }}</p>
          <p v-else-if="operation.sharesFrozenAt !== null" class="rounded-sm border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200" role="status">{{ t('miningOperation.freeze.frozenBanner', { date: formatEveDateTime(operation.sharesFrozenAt) }) }}</p>
          <dl class="grid grid-cols-2 gap-3 lg:grid-cols-5">
            <div v-for="kpi in sharesFrozenKpis" :key="kpi.label" class="eve-card p-4">
              <dt class="truncate text-xs uppercase tracking-wider text-slate-400" :title="kpi.label">{{ kpi.label }}</dt>
              <dd class="mt-1 font-mono text-lg" :class="kpi.value === null ? 'text-amber-300' : 'text-cyan-200'">{{ amountText(kpi.value) }}</dd>
            </div>
            <div v-if="showsPayments" class="eve-card p-4">
              <dt class="truncate text-xs uppercase tracking-wider text-slate-400">{{ t('miningOperation.shares.kpi.payments') }}</dt>
              <dd class="mt-1 font-mono text-lg" :class="paymentsKpiClass">{{ paidPaymentsCount }} / {{ store.payments.length }}</dd>
            </div>
          </dl>
          <div class="grid gap-5 lg:grid-cols-3">
            <div class="space-y-5 lg:col-span-2">
              <MiningShareTable
                :valuation="valuation"
                :title="t('miningOperation.shares.title')"
                :show-shares="true"
                :own-member-id="ownMemberId"
                :market-label="marketLabel"
                :declarations="fleetStorage?.declarations ?? []"
                @reread="rereadPrices"
              />
              <MiningPayments
                v-if="showsPayments"
                :payments="store.payments"
                :booster-cut-percent="valuation.settings.boosterCutPercent"
                :corporation-cut-percent="valuation.settings.corporationCutPercent"
                :can-administer="canAdminister"
                :own-member-id="ownMemberId"
                :read-only="operation.status === 'settled'"
                @mark="markPayment"
              />
            </div>
            <div class="space-y-5">
              <MiningOperationRecap v-if="operation.status === 'settled'" :operation="operation" :valuation="valuation" :payments="store.payments" :market-label="marketLabel" />
              <MiningFleetStorage
                v-if="showsFleetStorage && fleetStorage !== null"
                :fleet-storage="fleetStorage"
                :valuation="valuation"
                :ledger="operationLedger"
                :verification="fleetStorageVerification"
                :ended-at="operation.endedAt"
                :can-administer="canAdminister"
                :refreshing="awaitingAssetsSync"
                @update="saveFleetStorage"
                @declare="declareFleetStorage"
                @refresh="refreshCorporationAssets"
              />
              <MiningUnitPrices :title="t('miningOperation.shares.unitPricesFrozen')" :unit-prices="valuation.unitPrices" />
            </div>
          </div>
        </div>

        <div v-else-if="operation.status === 'completed' && valuation !== null" class="space-y-5">
          <p v-if="operation.archivedAt !== null" class="rounded-sm border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-sm text-emerald-200" role="status">{{ t('miningOperation.complete.banner', { date: formatEveDateTime(operation.archivedAt) }) }}</p>
          <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div v-for="kpi in completedKpis" :key="kpi.label" class="eve-card p-4">
              <dt class="truncate text-xs uppercase tracking-wider text-slate-400" :title="kpi.label">{{ kpi.label }}</dt>
              <dd class="mt-1 font-mono text-lg" :class="kpi.value === null ? 'text-amber-300' : 'text-cyan-200'">{{ kpi.value ?? t('miningOperation.quantities.unknown') }}</dd>
            </div>
          </dl>
          <div class="grid gap-5 lg:grid-cols-3">
            <div class="lg:col-span-2">
              <MiningShareTable
                :valuation="valuation"
                :title="t('miningOperation.shares.valueTitle')"
                :show-shares="false"
                :own-member-id="ownMemberId"
                :market-label="marketLabel"
                :declarations="fleetStorage?.declarations ?? []"
                @reread="rereadPrices"
              />
            </div>
            <div class="space-y-5">
              <MiningOperationRecap :operation="operation" :valuation="valuation" :payments="store.payments" :market-label="marketLabel" />
              <MiningUnitPrices :title="t('miningOperation.shares.unitPricesFrozen')" :unit-prices="valuation.unitPrices" />
            </div>
          </div>
        </div>

        <MiningOperationShareRecap v-if="showsShareRecap && valuation !== null && operationLedger !== null" :operation="operation" :valuation="valuation" :ledger="operationLedger" :market-label="marketLabel" :sites-count="siteStore.operationSites.length" />

        <OreSalePanel v-if="showsOreSale" :key="oreSaleKey" :operation-id="operationId" />

        <template v-if="showsStockpileCoverage">
          <MiningStockpileCoverage v-if="stockpileCoverage !== null" :coverage="stockpileCoverage" />
          <p v-else-if="stockpileCoverageFailed" class="text-sm text-red-400" role="alert">{{ t('miningOperation.stockpileCoverage.error') }}</p>
        </template>

        <template v-if="showsMinersEstimate">
          <MiningMinersEstimate v-if="store.minersEstimate !== null && store.minersEstimate.operationId === operationId" :estimate="store.minersEstimate" />
          <p v-else-if="store.minersEstimateError !== null" class="text-sm text-red-400" role="alert">{{ t('miningOperation.minersEstimate.error') }}</p>
        </template>

        <div class="grid gap-5 md:grid-cols-2">
          <section class="eve-card p-5">
            <h2 class="mb-2 font-display text-sm font-semibold uppercase tracking-[0.2em] text-slate-300">{{ t('miningOperation.detail.start') }}</h2>
            <p class="font-mono text-lg text-cyan-200">{{ formatEveDateTime(operation.plannedStartAt) }} EVE</p>
            <p v-if="operation.status === 'planned'" class="mt-2 text-xs text-slate-400">{{ t('miningOperation.start.hint') }}</p>
          </section>
          <section class="eve-card p-5">
            <h2 class="mb-2 font-display text-sm font-semibold uppercase tracking-[0.2em] text-slate-300">{{ t('miningOperation.detail.rules') }}</h2>
            <p class="text-sm text-slate-200"><span class="text-slate-400">{{ t('miningOperation.detail.split') }} :</span> {{ t(`miningOperation.splitMode.${operation.splitMode}`) }}</p>
            <MiningValuationRules v-if="rulesSettings !== null" class="mt-2" :settings="rulesSettings" :split-mode="operation.splitMode" :fleet-storage-recipient-name="rulesFleetStorageRecipientName" />
          </section>
        </div>

        <div v-if="canDepart || canLeave || canDelete" class="flex flex-wrap gap-3" data-testid="operation-secondary-actions">
          <button v-if="canDepart" type="button" class="rounded-md border border-slate-600 px-4 py-2 text-sm text-slate-200 hover:bg-slate-800" @click="confirmation = 'depart'">{{ t('miningOperation.depart.action') }}</button>
          <button v-if="canLeave" type="button" class="rounded-md border border-slate-600 px-4 py-2 text-sm text-slate-200 hover:bg-slate-800" @click="confirmation = 'leave'">{{ t('miningOperation.detail.leave') }}</button>
          <button v-if="canDelete" type="button" class="rounded-md border border-red-500/40 px-4 py-2 text-sm text-red-300 hover:bg-red-500/10" @click="confirmation = 'delete'">{{ t('miningOperation.detail.delete') }}</button>
        </div>
      </div>
    </div>

    <ConfirmModal
      :show="confirmation === 'renew'"
      :title="t('miningOperation.invite.renew')"
      :message="t('miningOperation.invite.renewConfirm')"
      :is-loading="confirming"
      confirm-color="cyan"
      icon="check"
      @confirm="confirmPending"
      @cancel="confirmation = null"
    />
    <ConfirmModal
      :show="confirmation === 'end'"
      :title="t('miningOperation.end.title')"
      :message="t('miningOperation.end.hint')"
      :confirm-label="endSubmitLabel"
      :is-loading="confirming"
      confirm-color="cyan"
      icon="check"
      @confirm="confirmPending"
      @cancel="confirmation = null"
    />
    <ConfirmModal
      :show="confirmation === 'freeze'"
      :title="t('miningOperation.freeze.title')"
      :message="t('miningOperation.freeze.confirm')"
      :confirm-label="t('miningOperation.freeze.action')"
      :is-loading="confirming"
      confirm-color="cyan"
      icon="check"
      @confirm="confirmPending"
      @cancel="confirmation = null"
    />
    <ConfirmModal
      :show="confirmation === 'settle'"
      :title="t('miningOperation.settle.title')"
      :message="t('miningOperation.settle.confirm')"
      :confirm-label="t('miningOperation.settle.action')"
      :is-loading="confirming"
      confirm-color="cyan"
      icon="check"
      @confirm="confirmPending"
      @cancel="confirmation = null"
    />
    <ConfirmModal
      :show="confirmation === 'complete'"
      :title="t('miningOperation.complete.title')"
      :message="t('miningOperation.complete.confirm')"
      :confirm-label="t('miningOperation.complete.action')"
      :is-loading="confirming"
      confirm-color="cyan"
      icon="check"
      @confirm="confirmPending"
      @cancel="confirmation = null"
    />
    <ConfirmModal
      :show="confirmation === 'depart'"
      :title="t('miningOperation.depart.action')"
      :message="t('miningOperation.depart.confirm')"
      :confirm-label="t('miningOperation.depart.action')"
      :is-loading="confirming"
      confirm-color="cyan"
      icon="check"
      @confirm="confirmPending"
      @cancel="confirmation = null"
    />
    <ConfirmModal
      :show="confirmation === 'remove' && memberToRemove !== null"
      :title="memberToRemove?.status === 'pending' ? t('miningOperation.detail.refuseConfirm.title', { name: memberToRemoveName }) : t('miningOperation.detail.removeConfirm.title', { name: memberToRemoveName })"
      :message="memberToRemove?.status === 'pending' ? t('miningOperation.detail.refuseConfirm.message') : t('miningOperation.detail.removeConfirm.message')"
      :confirm-label="memberToRemove?.status === 'pending' ? t('miningOperation.detail.refuse') : t('miningOperation.detail.remove')"
      :is-loading="confirming"
      confirm-color="red"
      icon="delete"
      @confirm="confirmPending"
      @cancel="cancelConfirmation"
    />
    <ConfirmModal
      :show="confirmation === 'leave'"
      :title="t('miningOperation.detail.leaveConfirm.title')"
      :message="t('miningOperation.detail.leaveConfirm.message')"
      :confirm-label="t('miningOperation.detail.leave')"
      :is-loading="confirming"
      confirm-color="red"
      icon="delete"
      @confirm="confirmPending"
      @cancel="cancelConfirmation"
    />
    <MiningStartModal
      :show="startModalOpen"
      :label="operation?.label ?? ''"
      :submitting="submitting"
      @close="startModalOpen = false"
      @submit="startOperation"
    />
    <MiningCorrectionModal
      v-if="operationLedger !== null"
      :show="correctionModalOpen"
      :ledger="operationLedger"
      :submitting="submitting"
      :failure="correctionFailure"
      @close="correctionModalOpen = false"
      @submit="correctQuantity"
    />
    <ConfirmModal
      :show="confirmation === 'delete'"
      :title="t('miningOperation.detail.delete')"
      :message="t('miningOperation.detail.deleteConfirm')"
      :is-loading="confirming"
      @confirm="confirmPending"
      @cancel="confirmation = null"
    />
  </MainLayout>
</template>
