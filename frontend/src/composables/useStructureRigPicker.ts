import { computed, ref, watch, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore } from '@/stores/industry'
import type { RigOption } from '@/stores/industry'
import { useCombobox } from '@/composables/useCombobox'
import { STRUCTURE_RIG_SIZE, isEngineeringComplexType, isRefineryType } from '@/composables/structureTypes'

export const MAX_RIGS = 3
export const MIN_RIG_QUERY_LENGTH = 2
const MAX_RIG_RESULTS = 10

export function useAvailableRigs(structureType: Ref<string>) {
  const store = useIndustryStore()

  return computed(() => {
    if (!store.rigOptions) return []

    const structureSize = STRUCTURE_RIG_SIZE[structureType.value]

    // Refineries use reaction rigs
    if (isRefineryType(structureType.value)) {
      const rigs = store.rigOptions.reaction
      // Filter by size if we know the structure size
      return structureSize ? rigs.filter(r => r.size === structureSize) : rigs
    }
    // Engineering complexes use manufacturing rigs
    if (isEngineeringComplexType(structureType.value)) {
      const rigs = store.rigOptions.manufacturing
      // Filter by size if we know the structure size
      return structureSize ? rigs.filter(r => r.size === structureSize) : rigs
    }
    // NPC stations have no rigs
    return []
  })
}

export function useStructureRigPicker(structureType: Ref<string>, rigs: Ref<string[]>) {
  const { t } = useI18n()
  const availableRigs = useAvailableRigs(structureType)

  const rigSearchQuery = ref('')
  const showRigDropdown = ref(false)

  // Filter rigs based on search query, excluding already selected rigs
  const filteredRigs = computed(() => {
    const query = rigSearchQuery.value.toLowerCase().trim()
    if (query.length < MIN_RIG_QUERY_LENGTH) return []

    return availableRigs.value.filter((rig) => {
      // Exclude already selected rigs
      if (rigs.value.includes(rig.name)) return false
      // Match on name
      return rig.name.toLowerCase().includes(query)
    }).slice(0, MAX_RIG_RESULTS) // Limit to 10 results
  })

  // Get full rig info for selected rigs
  const selectedRigsInfo = computed(() => {
    return rigs.value.map((rigName) => {
      const rig = availableRigs.value.find((r) => r.name === rigName)
      return rig || { name: rigName, bonus: 0, category: '', size: 'M' as const, targetCategories: [] }
    })
  })

  const canAddMoreRigs = computed(() => rigs.value.length < MAX_RIGS)

  const showsNoRigFound = computed(() => showRigDropdown.value && rigSearchQuery.value.length >= MIN_RIG_QUERY_LENGTH && filteredRigs.value.length === 0)

  function resetRigSearch() {
    rigSearchQuery.value = ''
    showRigDropdown.value = false
  }

  function addRig(rig: RigOption) {
    if (!canAddMoreRigs.value) return
    if (!rigs.value.includes(rig.name)) {
      rigs.value = [...rigs.value, rig.name]
    }
    resetRigSearch()
  }

  function removeRig(rigName: string) {
    const idx = rigs.value.indexOf(rigName)
    if (idx !== -1) {
      rigs.value = rigs.value.filter((_, index) => index !== idx)
    }
  }

  // Clear rig search when structure type changes (different rig lists)
  watch(structureType, () => {
    rigSearchQuery.value = ''
  })

  const combobox = useCombobox({
    items: filteredRigs,
    isOpen: showRigDropdown,
    label: () => t('industry.structures.searchRig'),
    showsNoResults: showsNoRigFound,
    onSelect: addRig,
  })

  return {
    rigSearchQuery,
    showRigDropdown,
    filteredRigs,
    selectedRigsInfo,
    canAddMoreRigs,
    showsNoRigFound,
    resetRigSearch,
    addRig,
    removeRig,
    combobox,
  }
}
