import { computed, ref, type Ref } from 'vue'
import { summarizeSelection, summarizeTypeSelection } from '@/utils/assetSelection'
import { summarizeTypeGroupsVolume, typeGroupLocationNames, type TypeGroup } from '@/utils/assetsByType'
import { summarizeVolume, type PackagedVolumeCatalog } from '@/utils/assetVolume'
import type { LocationSummary } from '@/composables/useAssetGrouping'
import type { Asset } from '@/types'

interface AssetSelectionSources {
  assetsByLocation: Readonly<Ref<LocationSummary[]>>
  typeGroups: Readonly<Ref<TypeGroup[]>>
  typeViewAssets: Readonly<Ref<Asset[]>>
  visibleContainerContents: Readonly<Ref<Map<number, Asset[]>>>
  fullListLoaded: Readonly<Ref<boolean>>
  packagedVolumeCatalog: Readonly<Ref<PackagedVolumeCatalog | null>>
  getContentsOfItem: (itemId: number) => Asset[]
}

function toggledMember<T>(members: ReadonlySet<T>, member: T): Set<T> {
  const next = new Set(members)
  if (!next.delete(member)) {
    next.add(member)
  }
  return next
}

export function useAssetSelection(sources: AssetSelectionSources) {
  const selectedLocationNames = ref<Set<string>>(new Set())
  const selectedTypeIds = ref<Set<number>>(new Set())

  function toggleLocationSelection(locationName: string) {
    selectedLocationNames.value = toggledMember(selectedLocationNames.value, locationName)
  }

  function clearLocationSelection() {
    selectedLocationNames.value = new Set()
  }

  function toggleTypeSelection(typeId: number) {
    selectedTypeIds.value = toggledMember(selectedTypeIds.value, typeId)
  }

  function clearTypeSelection() {
    selectedTypeIds.value = new Set()
  }

  const selectedLocations = computed(() =>
    sources.assetsByLocation.value.filter(location => selectedLocationNames.value.has(location.locationName)),
  )

  const selectionSummary = computed(() =>
    sources.fullListLoaded.value ? summarizeSelection(selectedLocations.value, sources.visibleContainerContents.value) : null,
  )

  const selectionVolume = computed(() =>
    !sources.fullListLoaded.value || sources.packagedVolumeCatalog.value === null
      ? null
      : summarizeVolume(selectedLocations.value.flatMap(location => location.assets), sources.getContentsOfItem, sources.packagedVolumeCatalog.value),
  )

  const selectedTypeGroups = computed(() =>
    sources.typeGroups.value.filter(group => selectedTypeIds.value.has(group.typeId)),
  )

  const unnamedTypeIds = computed(() =>
    new Set(sources.typeViewAssets.value.filter(asset => asset.typeName === null).map(asset => asset.typeId)),
  )

  const typeSelectionSummary = computed(() => summarizeTypeSelection(selectedTypeGroups.value, unnamedTypeIds.value))

  const typeSelectionVolume = computed(() =>
    sources.packagedVolumeCatalog.value === null ? null : summarizeTypeGroupsVolume(selectedTypeGroups.value, sources.packagedVolumeCatalog.value),
  )

  const typeSelectionLocationNames = computed(() => typeGroupLocationNames(selectedTypeGroups.value))

  return {
    selectedLocationNames,
    selectedTypeIds,
    toggleLocationSelection,
    clearLocationSelection,
    toggleTypeSelection,
    clearTypeSelection,
    selectedLocations,
    selectionSummary,
    selectionVolume,
    selectedTypeGroups,
    typeSelectionSummary,
    typeSelectionVolume,
    typeSelectionLocationNames,
  }
}
