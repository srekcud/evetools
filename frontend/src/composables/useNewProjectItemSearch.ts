import { ref, type Ref } from 'vue'
import { useProjectsStore } from '@/stores/industry/projects'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { pickOwnedBlueprint } from '@/utils/scanProjectPrefill'
import type { BlueprintLibraryEntry, SearchResult } from '@/stores/industry/types'
import {
  ASSUMED_MATERIAL_EFFICIENCY,
  ASSUMED_TIME_EFFICIENCY,
  DEFAULT_ITEM_RUNS,
  type ProjectItem,
} from '@/components/group-industry/new-project/newProjectItem'

const SEARCH_DEBOUNCE_MS = 300
const MINIMUM_SEARCH_LENGTH = 2

export function useNewProjectItemSearch(items: Ref<ProjectItem[]>) {
  const projectsStore = useProjectsStore()
  const blueprintsStore = useBlueprintsStore()

  const searchQuery = ref('')
  const selectedItem = ref<SearchResult | null>(null)
  const showDropdown = ref(false)
  const itemMe = ref(ASSUMED_MATERIAL_EFFICIENCY)
  const itemTe = ref(ASSUMED_TIME_EFFICIENCY)
  const itemRuns = ref(DEFAULT_ITEM_RUNS)
  const selectedItemBlueprintSource = ref<'owned' | 'assumed' | null>(null)
  const selectedItemLevelsEdited = ref(false)
  let searchTimeout: ReturnType<typeof setTimeout> | null = null

  function onSearchInput() {
    selectedItem.value = null
    selectedItemBlueprintSource.value = null
    if (searchTimeout) clearTimeout(searchTimeout)
    if (searchQuery.value.length < MINIMUM_SEARCH_LENGTH) {
      projectsStore.searchResults = []
      showDropdown.value = false
      return
    }
    searchTimeout = setTimeout(async () => {
      await projectsStore.searchProducts(searchQuery.value)
      showDropdown.value = projectsStore.searchResults.length > 0
    }, SEARCH_DEBOUNCE_MS)
  }

  async function prefillLevelsFromOwnedBlueprint(result: SearchResult) {
    let ownedBlueprints: BlueprintLibraryEntry[]
    try {
      ownedBlueprints = await blueprintsStore.fetchOwnedFor([result.typeId])
    } catch {
      return
    }
    if (selectedItem.value?.typeId !== result.typeId || selectedItemLevelsEdited.value) return
    const owned = pickOwnedBlueprint(result.typeId, ownedBlueprints)
    if (owned === null) {
      itemMe.value = ASSUMED_MATERIAL_EFFICIENCY
      itemTe.value = ASSUMED_TIME_EFFICIENCY
      selectedItemBlueprintSource.value = 'assumed'
      return
    }
    itemMe.value = owned.me
    itemTe.value = owned.te
    selectedItemBlueprintSource.value = 'owned'
  }

  function selectSearchResult(result: SearchResult) {
    selectedItem.value = result
    selectedItemBlueprintSource.value = null
    selectedItemLevelsEdited.value = false
    searchQuery.value = result.typeName
    showDropdown.value = false
    projectsStore.searchResults = []
    void prefillLevelsFromOwnedBlueprint(result)
  }

  function onItemLevelInput() {
    selectedItemLevelsEdited.value = true
    selectedItemBlueprintSource.value = null
  }

  function addSelectedItem() {
    if (!selectedItem.value) return
    items.value.push({
      typeId: selectedItem.value.typeId,
      typeName: selectedItem.value.typeName,
      meLevel: itemMe.value,
      teLevel: itemTe.value,
      runs: itemRuns.value,
      blueprintSource: selectedItemBlueprintSource.value ?? undefined,
    })
    searchQuery.value = ''
    selectedItem.value = null
    selectedItemBlueprintSource.value = null
    projectsStore.searchResults = []
  }

  function reset() {
    searchQuery.value = ''
    selectedItem.value = null
    showDropdown.value = false
    projectsStore.searchResults = []
    if (searchTimeout) clearTimeout(searchTimeout)
    itemMe.value = ASSUMED_MATERIAL_EFFICIENCY
    itemTe.value = ASSUMED_TIME_EFFICIENCY
    itemRuns.value = DEFAULT_ITEM_RUNS
    selectedItemBlueprintSource.value = null
    selectedItemLevelsEdited.value = false
  }

  return {
    searchQuery,
    selectedItem,
    showDropdown,
    itemMe,
    itemTe,
    itemRuns,
    onSearchInput,
    selectSearchResult,
    onItemLevelInput,
    addSelectedItem,
    reset,
  }
}
