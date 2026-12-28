import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import { i18n } from '@/i18n'
import { apiRequest } from '@/services/api'
import { DEFAULT_SUPPLY_DAYS, NO_ROUNDING_STEP, SUPPLY_ROUNDING_STEPS, isValidSupplyDays, type SupplyLaunchpad } from '@/utils/planetarySupply'

export const LEGACY_SUPPLY_REFILL_STORAGE_KEY = 'piSupplyRefill'
export const SUPPLY_REFILL_SAVE_DELAY_MS = 500
const PLANETARY_SETTINGS_ENDPOINT = '/planetary/settings'

export interface InputNeedsResponse {
  launchpads: SupplyLaunchpad[]
  complete: boolean
}

interface RefillSettings {
  days: number
  roundingStep: number
  optimized: boolean
}

interface StoredRefillSettings {
  supplyDays: number
  supplyRoundingStep: number
  supplyOptimized: boolean
}

function isRoundingStep(value: unknown): value is number {
  return SUPPLY_ROUNDING_STEPS.some(step => step === value)
}

function refillOf(stored: StoredRefillSettings): RefillSettings {
  return {
    days: isValidSupplyDays(stored.supplyDays) ? stored.supplyDays : DEFAULT_SUPPLY_DAYS,
    roundingStep: isRoundingStep(stored.supplyRoundingStep) ? stored.supplyRoundingStep : NO_ROUNDING_STEP,
    optimized: stored.supplyOptimized === true,
  }
}

function storedOf(refill: RefillSettings): StoredRefillSettings {
  return { supplyDays: refill.days, supplyRoundingStep: refill.roundingStep, supplyOptimized: refill.optimized }
}

function sameRefill(left: RefillSettings, right: RefillSettings): boolean {
  return left.days === right.days && left.roundingStep === right.roundingStep && left.optimized === right.optimized
}

function readLegacyRefill(): Partial<RefillSettings> | null {
  try {
    const stored = localStorage.getItem(LEGACY_SUPPLY_REFILL_STORAGE_KEY)
    if (stored === null) return null
    const parsed: unknown = JSON.parse(stored)
    if (typeof parsed !== 'object' || parsed === null) return {}
    const { days, roundingStep } = parsed as Record<string, unknown>
    return {
      ...(typeof days === 'number' && isValidSupplyDays(days) ? { days } : {}),
      ...(isRoundingStep(roundingStep) ? { roundingStep } : {}),
    }
  } catch {
    return {}
  }
}

function forgetLegacyRefill(): void {
  try {
    localStorage.removeItem(LEGACY_SUPPLY_REFILL_STORAGE_KEY)
  } catch {
    return
  }
}

export const usePlanetarySupplyStore = defineStore('planetarySupply', () => {
  const data = ref<InputNeedsResponse | null>(null)
  const isLoading = ref(false)
  const error = ref<string | null>(null)
  const refillError = ref<string | null>(null)
  const daysInput = ref<string | number>(DEFAULT_SUPPLY_DAYS)
  const roundingStep = ref<number>(NO_ROUNDING_STEP)
  const optimized = ref(false)
  let lastValidDays: number = DEFAULT_SUPPLY_DAYS
  let savedRefill: RefillSettings | null = null
  let refillLoad: Promise<void> | null = null
  let pendingSave: ReturnType<typeof setTimeout> | null = null

  function currentRefill(): RefillSettings {
    return { days: lastValidDays, roundingStep: roundingStep.value, optimized: optimized.value }
  }

  function applyRefill(refill: RefillSettings): void {
    savedRefill = refill
    lastValidDays = refill.days
    daysInput.value = refill.days
    roundingStep.value = refill.roundingStep
    optimized.value = refill.optimized
  }

  async function saveRefill(refill: RefillSettings): Promise<void> {
    try {
      await apiRequest<StoredRefillSettings>(PLANETARY_SETTINGS_ENDPOINT, {
        method: 'PATCH',
        body: JSON.stringify(storedOf(refill)),
      })
      savedRefill = refill
      refillError.value = null
    } catch {
      refillError.value = i18n.global.t('pi.supply.errors.saveRefill')
    }
  }

  function scheduleSave(): void {
    if (pendingSave !== null) clearTimeout(pendingSave)
    pendingSave = setTimeout(() => {
      pendingSave = null
      const refill = currentRefill()
      if (savedRefill !== null && !sameRefill(refill, savedRefill)) void saveRefill(refill)
    }, SUPPLY_REFILL_SAVE_DELAY_MS)
  }

  watch([daysInput, roundingStep, optimized], ([typedDays]) => {
    const days = Number(String(typedDays).trim())
    if (isValidSupplyDays(days)) lastValidDays = days
    if (savedRefill !== null) scheduleSave()
  })

  async function readRefill(): Promise<void> {
    try {
      const refill = refillOf(await apiRequest<StoredRefillSettings>(PLANETARY_SETTINGS_ENDPOINT))
      applyRefill(refill)
      refillError.value = null
      await migrateLegacyRefill(refill)
    } catch {
      refillLoad = null
      refillError.value = i18n.global.t('pi.supply.errors.loadRefill')
    }
  }

  async function migrateLegacyRefill(refill: RefillSettings): Promise<void> {
    const legacy = readLegacyRefill()
    if (legacy === null) return
    const migrated = { ...refill, ...legacy }
    if (!sameRefill(migrated, refill)) {
      applyRefill(migrated)
      savedRefill = refill
      await saveRefill(migrated)
    }
    if (savedRefill !== null && sameRefill(savedRefill, migrated)) forgetLegacyRefill()
  }

  function loadRefill(): Promise<void> {
    if (refillLoad === null) refillLoad = readRefill()
    return refillLoad
  }

  async function fetchInputNeeds(): Promise<void> {
    isLoading.value = true
    error.value = null

    try {
      const response = await apiRequest<InputNeedsResponse>('/planetary/input-needs')
      data.value = { launchpads: response.launchpads, complete: response.complete }
    } catch (e) {
      data.value = null
      error.value = e instanceof Error ? e.message : i18n.global.t('pi.supply.errors.load')
    } finally {
      isLoading.value = false
    }
  }

  function clearError(): void {
    error.value = null
  }

  return { data, isLoading, error, refillError, daysInput, roundingStep, optimized, loadRefill, fetchInputNeeds, clearError }
})
