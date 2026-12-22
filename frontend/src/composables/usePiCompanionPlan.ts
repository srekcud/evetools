import { computed, watch } from 'vue'
import { usePlanetaryPendingStockStore } from '@/stores/planetaryPendingStock'
import { usePiCompanionChecksStore } from '@/stores/planetaryCompanionChecks'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { usePlanetarySupplyHoldersStore } from '@/stores/planetarySupplyHolders'
import {
  allCheckKeys,
  assignStockTransfers,
  buildLoadingPlan,
  summarizeCompanion,
  type TransferAssignment,
} from '@/utils/planetaryCompanion'
import { isValidSupplyDays, planStockTransfers } from '@/utils/planetarySupply'

const NO_ASSIGNMENT: TransferAssignment = { donors: [], shortfalls: [], unknownRecipients: [], unknownHolders: [] }

export function usePiCompanionPlan() {
  const supplyStore = usePlanetarySupplyStore()
  const holdersStore = usePlanetarySupplyHoldersStore()
  const pendingStore = usePlanetaryPendingStockStore()
  const checks = usePiCompanionChecksStore()

  const rawDays = computed(() => String(supplyStore.daysInput).trim())
  const days = computed(() => Number(rawDays.value))
  const isDaysValid = computed(() => rawDays.value !== '' && isValidSupplyDays(days.value))

  const launchpads = computed(() => supplyStore.data?.launchpads ?? [])
  const hasFedLaunchpad = computed(() => launchpads.value.some(launchpad => launchpad.feeds.length > 0))
  const holders = computed(() => holdersStore.data)
  const homeUnset = computed(() => holders.value !== null && holders.value.homeLocationId === null)
  const staleHolders = computed(() => (holders.value?.characters ?? []).filter(character => character.status === 'known' && character.stale))
  const isLoaded = computed(() => supplyStore.data !== null && holders.value !== null && pendingStore.data !== null)
  const error = computed(() => supplyStore.error ?? holdersStore.error ?? pendingStore.error)
  const isLoading = computed(() => supplyStore.isLoading || holdersStore.isLoading || pendingStore.isLoading)

  const assignment = computed(() => {
    if (holders.value === null || !isDaysValid.value) return NO_ASSIGNMENT
    return assignStockTransfers(planStockTransfers(launchpads.value, days.value, holders.value, supplyStore.roundingStep))
  })

  const characters = computed(() => buildLoadingPlan({
    launchpads: launchpads.value,
    days: days.value,
    roundingStep: supplyStore.roundingStep,
    pendingOutputs: pendingStore.data === null ? [] : pendingStore.data.pendingOutputs,
  }))

  const summary = computed(() => summarizeCompanion(assignment.value, characters.value, checks.checkedKeys))

  watch([isLoaded, isDaysValid, hasFedLaunchpad, assignment, characters], () => {
    if (!isLoaded.value || !isDaysValid.value || !hasFedLaunchpad.value) return
    checks.retain(allCheckKeys(assignment.value, characters.value))
  }, { immediate: true })

  return {
    rawDays,
    days,
    isDaysValid,
    hasFedLaunchpad,
    homeUnset,
    staleHolders,
    isLoaded,
    isLoading,
    error,
    assignment,
    characters,
    summary,
  }
}
