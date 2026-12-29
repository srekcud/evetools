import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import {
  initialAssetCharacterId,
  readAssetFilterQuery,
  readLastCharacterId,
  rememberLastCharacterId,
  writeAssetFilterQuery,
  type AssetLocationSort,
} from '@/utils/assetFilterQuery'
import type { AssetItemSort } from '@/utils/assetItemSort'

export type AssetGroupBy = 'location' | 'type'

export function useAssetFilters() {
  const route = useRoute()
  const router = useRouter()
  const authStore = useAuthStore()
  const urlFilters = readAssetFilterQuery(route.query)

  const user = computed(() => authStore.user)
  const characters = computed(() => user.value?.characters || [])

  const selectedCharacterId = ref<string | null>(null)
  const searchQuery = ref(urlFilters.search)
  const viewMode = ref(urlFilters.viewMode)
  const groupBy = ref<AssetGroupBy>('location')
  const selectedSolarSystem = ref<string>(urlFilters.solarSystem)
  const selectedLocation = ref<string>(urlFilters.location)
  const selectedDivision = ref<string>(urlFilters.division)
  const locationSort = ref<AssetLocationSort>(urlFilters.locationSort)
  const itemSort = ref<AssetItemSort>(urlFilters.itemSort)

  function clearFilters() {
    selectedSolarSystem.value = ''
    selectedLocation.value = ''
    selectedDivision.value = ''
    searchQuery.value = ''
  }

  function initialCharacterId(): string | null {
    const lastCharacterId = user.value ? readLastCharacterId(user.value.id) : null
    return initialAssetCharacterId(characters.value, urlFilters.characterId, lastCharacterId)
  }

  function syncOwnerAndQuery() {
    watch(characters, () => {
      if (!selectedCharacterId.value) {
        selectedCharacterId.value = initialCharacterId()
      }
    }, { immediate: true })

    watch(selectedCharacterId, (characterId) => {
      if (characterId && user.value) {
        rememberLastCharacterId(user.value.id, characterId)
      }
    }, { immediate: true })

    watch([viewMode, selectedCharacterId, searchQuery, selectedSolarSystem, selectedLocation, selectedDivision, locationSort, itemSort], () => {
      router.replace({
        query: writeAssetFilterQuery(route.query, {
          viewMode: viewMode.value,
          characterId: selectedCharacterId.value,
          search: searchQuery.value,
          solarSystem: selectedSolarSystem.value,
          location: selectedLocation.value,
          division: selectedDivision.value,
          locationSort: locationSort.value,
          itemSort: itemSort.value,
        }),
      })
    }, { immediate: true })
  }

  return {
    characters,
    selectedCharacterId,
    searchQuery,
    viewMode,
    groupBy,
    selectedSolarSystem,
    selectedLocation,
    selectedDivision,
    locationSort,
    itemSort,
    clearFilters,
    syncOwnerAndQuery,
  }
}
