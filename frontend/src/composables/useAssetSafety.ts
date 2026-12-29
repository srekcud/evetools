import { computed, nextTick, type Ref } from 'vue'
import { summarizeAssetSafetyLocations, summarizeAssetSafetyVolumes } from '@/utils/assetSafety'
import type { PackagedVolumeCatalog } from '@/utils/assetVolume'
import type { Asset, AssetLocationSummaryRow } from '@/types'

interface AssetSafetySources {
  summaryLocations: Readonly<Ref<AssetLocationSummaryRow[]>>
  rootRows: Readonly<Ref<Map<number, Asset[]>>>
  childRows: Readonly<Ref<Map<number, Asset[]>>>
  fullListLoaded: Readonly<Ref<boolean>>
  packagedVolumeCatalog: Readonly<Ref<PackagedVolumeCatalog | null>>
  selectedDivision: Readonly<Ref<string>>
  selectedSolarSystem: Ref<string>
  selectedLocation: Ref<string>
  isInSelectedDivision: (asset: Asset) => boolean
  reopenLocation: (locationName: string) => void
  loadExpandedLocations: () => Promise<void>
}

export function useAssetSafety(sources: AssetSafetySources) {
  const assetSafetyLocations = computed(() => summarizeAssetSafetyLocations(sources.summaryLocations.value))
  const assetSafetyNeedsVolume = computed(() => assetSafetyLocations.value.length > 0 && sources.packagedVolumeCatalog.value !== null)

  const assetSafetyVolumes = computed(() => {
    const catalog = sources.packagedVolumeCatalog.value
    if (!sources.fullListLoaded.value || catalog === null) {
      return null
    }
    return summarizeAssetSafetyVolumes(
      sources.summaryLocations.value,
      locationId => {
        const rows = sources.rootRows.value.get(locationId) ?? []
        return sources.selectedDivision.value ? rows.filter(sources.isInSelectedDivision) : rows
      },
      itemId => sources.childRows.value.get(itemId) ?? [],
      catalog,
    )
  })

  async function showAssetSafetyContent(locationName: string) {
    const location = assetSafetyLocations.value.find(candidate => candidate.locationName === locationName)
    if (location === undefined) {
      return
    }
    sources.selectedSolarSystem.value = location.solarSystemName
    await nextTick()
    sources.selectedLocation.value = locationName
    sources.reopenLocation(locationName)
    await sources.loadExpandedLocations()
  }

  return { assetSafetyLocations, assetSafetyNeedsVolume, assetSafetyVolumes, showAssetSafetyContent }
}
