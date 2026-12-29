import { computed, ref } from 'vue'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { defaultLineRentalRates, type LineRentalRate } from '@/components/group-industry/lineRentalRates'

const LINE_RENTAL_CATEGORIES = defaultLineRentalRates().map(({ key, unit }) => ({ key, unit }))

export function isValidLineRentalRate(value: unknown): boolean {
  return typeof value === 'number' && Number.isFinite(value) && value >= 0
}

export function useNewProjectLineRental() {
  const distributionStore = useGroupDistributionStore()

  const showLineRentalOverride = ref(false)
  const lineRentalEdited = ref(false)
  const lineRentalLoading = ref(false)
  const lineRentalUnavailable = ref(false)
  const lineRentalRates = ref<LineRentalRate[]>([])

  const hasInvalidLineRentalRate = computed(() =>
    lineRentalRates.value.some(rate => !isValidLineRentalRate(rate.value)),
  )

  async function loadLineRentalRates() {
    lineRentalLoading.value = true
    lineRentalUnavailable.value = false
    await distributionStore.fetchLineRentalRates()
    const playerRates = distributionStore.lineRentalRates?.rates
    const complete = playerRates !== undefined && LINE_RENTAL_CATEGORIES.every(category => typeof playerRates[category.key] === 'number')
    lineRentalRates.value = complete
      ? LINE_RENTAL_CATEGORIES.map(category => ({ ...category, value: playerRates[category.key] }))
      : []
    lineRentalUnavailable.value = !complete
    lineRentalLoading.value = false
  }

  function toggleLineRentalOverride() {
    showLineRentalOverride.value = !showLineRentalOverride.value
    if (showLineRentalOverride.value && !lineRentalEdited.value) {
      void loadLineRentalRates()
    }
  }

  function reset() {
    showLineRentalOverride.value = false
    lineRentalEdited.value = false
    lineRentalLoading.value = false
    lineRentalUnavailable.value = false
    lineRentalRates.value = []
  }

  return {
    showLineRentalOverride,
    lineRentalEdited,
    lineRentalLoading,
    lineRentalUnavailable,
    lineRentalRates,
    hasInvalidLineRentalRate,
    toggleLineRentalOverride,
    reset,
  }
}
