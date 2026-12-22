import { defineStore } from 'pinia'
import { ref, watch } from 'vue'
import { i18n } from '@/i18n'
import { apiRequest } from '@/services/api'
import { DEFAULT_SUPPLY_DAYS, NO_ROUNDING_STEP, SUPPLY_ROUNDING_STEPS, isValidSupplyDays, type SupplyLaunchpad } from '@/utils/planetarySupply'

export const SUPPLY_REFILL_STORAGE_KEY = 'piSupplyRefill'

export interface InputNeedsResponse {
  launchpads: SupplyLaunchpad[]
  complete: boolean
}

interface RefillSettings {
  days: number
  roundingStep: number
}

function isRoundingStep(value: unknown): value is number {
  return SUPPLY_ROUNDING_STEPS.some(step => step === value)
}

function recallRefill(): RefillSettings {
  const defaults = { days: DEFAULT_SUPPLY_DAYS, roundingStep: NO_ROUNDING_STEP }
  try {
    const stored = localStorage.getItem(SUPPLY_REFILL_STORAGE_KEY)
    if (stored === null) return defaults
    const parsed: unknown = JSON.parse(stored)
    if (typeof parsed !== 'object' || parsed === null) return defaults
    const { days, roundingStep } = parsed as Record<string, unknown>
    return {
      days: typeof days === 'number' && isValidSupplyDays(days) ? days : defaults.days,
      roundingStep: isRoundingStep(roundingStep) ? roundingStep : defaults.roundingStep,
    }
  } catch {
    return defaults
  }
}

function rememberRefill(settings: RefillSettings): void {
  try {
    localStorage.setItem(SUPPLY_REFILL_STORAGE_KEY, JSON.stringify(settings))
  } catch {
    return
  }
}

export const usePlanetarySupplyStore = defineStore('planetarySupply', () => {
  const recalled = recallRefill()
  const data = ref<InputNeedsResponse | null>(null)
  const isLoading = ref(false)
  const error = ref<string | null>(null)
  const daysInput = ref<string | number>(recalled.days)
  const roundingStep = ref<number>(recalled.roundingStep)
  let lastValidDays = recalled.days

  watch([daysInput, roundingStep], ([typedDays, step]) => {
    const days = Number(String(typedDays).trim())
    if (isValidSupplyDays(days)) lastValidDays = days
    rememberRefill({ days: lastValidDays, roundingStep: step })
  })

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

  return { data, isLoading, error, daysInput, roundingStep, fetchInputNeeds, clearError }
})
