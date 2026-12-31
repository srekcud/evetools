import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type {
  MiningBoostShipOption,
  UpdateMiningValuationInput,
  MiningSeasonPeriod,
  MiningSeason,
  MiningFleetStorage,
  UpdateMiningFleetStorageInput,
  DeclareMiningFleetStorageInput,
  MiningFleetStorageVerification,
  MiningHaulerPlan,
  MiningMinersEstimate,
  MiningPayment,
  MiningOperation,
  MiningOperationMember,
  MiningOperationLedger,
  MiningOperationInvitation,
  MiningOperationValuation,
  MiningOperationRecurrence,
  CreateMiningOperationInput,
  UpdateMiningOperationMemberInput,
} from './miningOperation/types'

export type * from './miningOperation/types'

export const useMiningOperationStore = defineStore('miningOperation', () => {
  const myOperations = ref<MiningOperation[]>([])
  const availableOperations = ref<MiningOperation[]>([])
  const currentOperation = ref<MiningOperation | null>(null)
  const members = ref<MiningOperationMember[]>([])
  const invitation = ref<MiningOperationInvitation | null>(null)
  const ledger = ref<MiningOperationLedger | null>(null)
  const valuation = ref<MiningOperationValuation | null>(null)
  const payments = ref<MiningPayment[]>([])
  const archivedOperations = ref<MiningOperation[]>([])
  const season = ref<MiningSeason | null>(null)
  const recurrences = ref<MiningOperationRecurrence[]>([])
  const fleetStorage = ref<MiningFleetStorage | null>(null)
  const fleetStorageVerification = ref<MiningFleetStorageVerification | null>(null)
  const haulerPlan = ref<MiningHaulerPlan | null>(null)
  const haulerPlanError = ref<string | null>(null)
  const minersEstimate = ref<MiningMinersEstimate | null>(null)
  const minersEstimateError = ref<string | null>(null)
  const boostShips = ref<MiningBoostShipOption[]>([])
  const error = ref<string | null>(null)

  function messageOf(cause: unknown, fallback: string): string {
    return cause instanceof Error ? cause.message : fallback
  }

  async function fetchMine(): Promise<void> {
    error.value = null
    try {
      myOperations.value = await apiRequest<MiningOperation[]>('/mining-operations')
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch mining operations')
    }
  }

  async function fetchAvailable(): Promise<void> {
    error.value = null
    try {
      availableOperations.value = await apiRequest<MiningOperation[]>('/mining-operations/available')
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch available mining operations')
    }
  }

  async function fetchDetail(id: string): Promise<void> {
    error.value = null
    try {
      currentOperation.value = await apiRequest<MiningOperation>(`/mining-operations/${id}`)
    } catch (cause) {
      currentOperation.value = null
      error.value = messageOf(cause, 'Failed to fetch the mining operation')
    }
  }

  async function fetchMembers(id: string): Promise<void> {
    error.value = null
    try {
      members.value = await apiRequest<MiningOperationMember[]>(`/mining-operations/${id}/members`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the members')
    }
  }

  async function create(input: CreateMiningOperationInput): Promise<MiningOperation | null> {
    error.value = null
    try {
      const created = await apiRequest<MiningOperation>('/mining-operations', {
        method: 'POST',
        body: JSON.stringify(input),
      })
      myOperations.value = [created, ...myOperations.value]
      trackEvent('mining_operation_created', {})
      if (input.recurrence !== undefined) await fetchRecurrences()
      return created
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to create the mining operation')
      throw cause
    }
  }

  async function fetchInvitation(code: string): Promise<void> {
    error.value = null
    invitation.value = null
    try {
      invitation.value = await apiRequest<MiningOperationInvitation>(`/mining-operations/join/${code}`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the invitation')
      throw cause
    }
  }

  async function join(code: string, characterIds: string[]): Promise<MiningOperationInvitation | null> {
    error.value = null
    try {
      invitation.value = await apiRequest<MiningOperationInvitation>(`/mining-operations/join/${code}`, {
        method: 'POST',
        body: JSON.stringify({ characterIds }),
      })
      return invitation.value
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to join the mining operation')
      throw cause
    }
  }

  async function renewJoinCode(id: string): Promise<MiningOperation | null> {
    error.value = null
    try {
      currentOperation.value = await apiRequest<MiningOperation>(`/mining-operations/${id}/join-code`, {
        method: 'POST',
        body: JSON.stringify({}),
      })
      return currentOperation.value
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to renew the join code')
      throw cause
    }
  }

  async function leave(id: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`/mining-operations/${id}/leave`, {
        method: 'POST',
        body: JSON.stringify({}),
      })
      myOperations.value = myOperations.value.filter(operation => operation.id !== id)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to leave the mining operation')
      throw cause
    }
  }

  async function fetchRecurrences(): Promise<void> {
    error.value = null
    try {
      recurrences.value = await apiRequest<MiningOperationRecurrence[]>('/mining-operations/recurrences')
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the mining operation recurrences')
    }
  }

  async function stopRecurrence(id: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`/mining-operations/recurrences/${id}`, { method: 'DELETE' })
      recurrences.value = recurrences.value.filter(recurrence => recurrence.id !== id)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to stop the recurrence')
      throw cause
    }
  }

  async function deleteOperation(id: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`/mining-operations/${id}`, { method: 'DELETE' })
      myOperations.value = myOperations.value.filter(operation => operation.id !== id)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to delete the mining operation')
      throw cause
    }
  }

  async function updateMember(operationId: string, memberId: string, input: UpdateMiningOperationMemberInput): Promise<MiningOperationMember | null> {
    error.value = null
    try {
      const updated = await apiRequest<MiningOperationMember>(`/mining-operations/${operationId}/members/${memberId}`, {
        method: 'PATCH',
        body: JSON.stringify(input),
      })
      members.value = members.value.map(member => (member.id === memberId ? updated : member))
      return updated
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to update the member')
      throw cause
    }
  }

  async function removeMember(operationId: string, memberId: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`/mining-operations/${operationId}/members/${memberId}`, { method: 'DELETE' })
      members.value = members.value.filter(member => member.id !== memberId)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to remove the member')
      throw cause
    }
  }

  async function postLifecycleAction(id: string, action: 'start' | 'end' | 'depart' | 'settle' | 'complete', body: object, failureMessage: string): Promise<MiningOperation | null> {
    error.value = null
    try {
      currentOperation.value = await apiRequest<MiningOperation>(`/mining-operations/${id}/${action}`, {
        method: 'POST',
        body: JSON.stringify(body),
      })
      return currentOperation.value
    } catch (cause) {
      error.value = messageOf(cause, failureMessage)
      throw cause
    }
  }

  const start = (id: string, solarSystemId: number | null) =>
    postLifecycleAction(id, 'start', { solarSystemId }, 'Failed to start the mining operation')

  const end = (id: string) => postLifecycleAction(id, 'end', {}, 'Failed to end the mining operation')

  const depart = (id: string) => postLifecycleAction(id, 'depart', {}, 'Failed to leave the mining operation early')

  async function readOperation(id: string): Promise<MiningOperation> {
    return apiRequest<MiningOperation>(`/mining-operations/${id}`)
  }

  async function leaveOperation(id: string): Promise<MiningOperation> {
    return apiRequest<MiningOperation>(`/mining-operations/${id}/depart`, { method: 'POST', body: JSON.stringify({}) })
  }

  async function recordPresence(id: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<MiningOperation>(`/mining-operations/${id}/presence`, { method: 'POST', body: JSON.stringify({}) })
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to record the presence')
    }
  }

  async function fetchLedger(id: string): Promise<void> {
    error.value = null
    try {
      ledger.value = await apiRequest<MiningOperationLedger>(`/mining-operations/${id}/ledger`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the ledger')
    }
  }

  async function retrySnapshot(operationId: string, operationCharacterId: string): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`/mining-operations/${operationId}/characters/${operationCharacterId}/snapshot-retry`, {
        method: 'POST',
        body: JSON.stringify({}),
      })
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to retry the snapshot')
      throw cause
    }
  }

  async function correctQuantity(operationId: string, operationCharacterId: string, typeId: number, quantity: number): Promise<void> {
    error.value = null
    try {
      await apiRequest<null>(`/mining-operations/${operationId}/characters/${operationCharacterId}/quantity-corrections`, {
        method: 'POST',
        body: JSON.stringify({ typeId, quantity }),
      })
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to correct the quantity')
      throw cause
    }
  }

  async function fetchValuation(id: string): Promise<void> {
    error.value = null
    try {
      valuation.value = await apiRequest<MiningOperationValuation>(`/mining-operations/${id}/valuation`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the valuation')
    }
  }

  async function updateValuation(id: string, patch: UpdateMiningValuationInput): Promise<MiningOperationValuation | null> {
    error.value = null
    try {
      valuation.value = await apiRequest<MiningOperationValuation>(`/mining-operations/${id}/valuation`, {
        method: 'PATCH',
        body: JSON.stringify(patch),
      })
      return valuation.value
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to update the valuation settings')
      throw cause
    }
  }

  async function freezeShares(id: string): Promise<MiningOperation | null> {
    error.value = null
    try {
      currentOperation.value = await apiRequest<MiningOperation>(`/mining-operations/${id}/freeze-shares`, {
        method: 'POST',
        body: JSON.stringify({}),
      })
      return currentOperation.value
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to freeze the shares')
      throw cause
    }
  }

  async function fetchPayments(id: string): Promise<void> {
    error.value = null
    try {
      payments.value = await apiRequest<MiningPayment[]>(`/mining-operations/${id}/payments`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the payments')
    }
  }

  async function markPayment(operationId: string, paymentId: string, paid: boolean): Promise<MiningPayment | null> {
    error.value = null
    try {
      const marked = await apiRequest<MiningPayment>(`/mining-operations/${operationId}/payments/${paymentId}`, {
        method: 'PATCH',
        body: JSON.stringify({ paid }),
      })
      payments.value = payments.value.map(line => (line.id === paymentId ? marked : line))
      return marked
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to mark the payment')
      throw cause
    }
  }

  const settle = (id: string) => postLifecycleAction(id, 'settle', {}, 'Failed to settle the mining operation')

  const complete = (id: string) => postLifecycleAction(id, 'complete', {}, 'Failed to complete the mining operation')

  async function fetchArchive(): Promise<void> {
    error.value = null
    try {
      archivedOperations.value = await apiRequest<MiningOperation[]>('/mining-operations/archive')
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the archive')
    }
  }

  async function fetchSeason(period: MiningSeasonPeriod): Promise<void> {
    error.value = null
    if (season.value?.period !== period) season.value = null
    try {
      season.value = await apiRequest<MiningSeason>(`/mining-operations/season?period=${period}`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the season')
    }
  }

  async function fetchMinersEstimate(id: string): Promise<void> {
    minersEstimateError.value = null
    try {
      minersEstimate.value = await apiRequest<MiningMinersEstimate>(`/mining-operations/${id}/miners-estimate`)
    } catch (cause) {
      minersEstimate.value = null
      minersEstimateError.value = messageOf(cause, 'Failed to fetch the miners estimate')
    }
  }

  async function fetchHaulerPlan(id: string): Promise<void> {
    haulerPlanError.value = null
    try {
      haulerPlan.value = await apiRequest<MiningHaulerPlan>(`/mining-operations/${id}/hauler-plan`)
    } catch (cause) {
      haulerPlan.value = null
      haulerPlanError.value = messageOf(cause, 'Failed to fetch the hauler plan')
    }
  }

  async function declareHangarEmptied(id: string): Promise<MiningHaulerPlan | null> {
    error.value = null
    try {
      haulerPlan.value = await apiRequest<MiningHaulerPlan>(`/mining-operations/${id}/hauler-plan/emptied`, { method: 'POST' })
      return haulerPlan.value
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to declare the hangar emptied')
      throw cause
    }
  }

  async function fetchFleetStorage(id: string): Promise<void> {
    error.value = null
    try {
      fleetStorage.value = await apiRequest<MiningFleetStorage>(`/mining-operations/${id}/fleet-storage`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the fleet storage')
    }
  }

  async function updateFleetStorage(id: string, patch: UpdateMiningFleetStorageInput): Promise<MiningFleetStorage | null> {
    error.value = null
    try {
      fleetStorage.value = await apiRequest<MiningFleetStorage>(`/mining-operations/${id}/fleet-storage`, {
        method: 'PATCH',
        body: JSON.stringify(patch),
      })
      return fleetStorage.value
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to update the fleet storage')
      throw cause
    }
  }

  async function declareFleetStorage(id: string, memberId: string, declaration: DeclareMiningFleetStorageInput): Promise<MiningFleetStorage | null> {
    error.value = null
    try {
      fleetStorage.value = await apiRequest<MiningFleetStorage>(`/mining-operations/${id}/fleet-storage/declarations/${memberId}`, {
        method: 'PATCH',
        body: JSON.stringify(declaration),
      })
      return fleetStorage.value
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to declare the fleet storage')
      throw cause
    }
  }

  async function fetchFleetStorageVerification(id: string): Promise<void> {
    error.value = null
    try {
      fleetStorageVerification.value = await apiRequest<MiningFleetStorageVerification>(`/mining-operations/${id}/fleet-storage/verification`)
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to check the fleet storage container')
    }
  }

  async function fetchBoostShips(): Promise<void> {
    error.value = null
    try {
      const options = await apiRequest<MiningBoostShipOption[]>('/mining-boost-ships')
      if (!Array.isArray(options)) throw new Error('Unexpected boost ships payload')
      boostShips.value = options
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to fetch the boost ships')
    }
  }

  async function refreshCorporationAssets(): Promise<string> {
    error.value = null
    try {
      trackEvent('manual_sync_requested', { sync_type: 'corporation-assets' })
      const refresh = await apiRequest<{ status: string }>('/me/corporation/assets/refresh', {
        method: 'POST',
        body: JSON.stringify({}),
      })
      return refresh.status
    } catch (cause) {
      error.value = messageOf(cause, 'Failed to refresh the corporation assets')
      throw cause
    }
  }

  return {
    myOperations,
    availableOperations,
    currentOperation,
    members,
    invitation,
    ledger,
    valuation,
    payments,
    archivedOperations,
    season,
    fleetStorage,
    fleetStorageVerification,
    haulerPlan,
    haulerPlanError,
    minersEstimate,
    minersEstimateError,
    boostShips,
    error,
    fetchMine,
    fetchAvailable,
    fetchDetail,
    fetchMembers,
    create,
    recurrences,
    fetchRecurrences,
    stopRecurrence,
    fetchInvitation,
    join,
    renewJoinCode,
    leave,
    deleteOperation,
    updateMember,
    removeMember,
    start,
    end,
    depart,
    readOperation,
    leaveOperation,
    recordPresence,
    fetchLedger,
    retrySnapshot,
    correctQuantity,
    fetchValuation,
    updateValuation,
    freezeShares,
    fetchPayments,
    markPayment,
    settle,
    complete,
    fetchArchive,
    fetchSeason,
    fetchFleetStorage,
    fetchHaulerPlan,
    fetchMinersEstimate,
    declareHangarEmptied,
    updateFleetStorage,
    declareFleetStorage,
    fetchFleetStorageVerification,
    fetchBoostShips,
    refreshCorporationAssets,
  }
})
