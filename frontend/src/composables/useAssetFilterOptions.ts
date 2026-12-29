import { computed, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { isUnresolvedLocationName, isUnresolvedStructureName } from '@/utils/assetLocation'
import type { AssetSummary } from '@/types'

export function useAssetFilterOptions(
  fullSummary: Readonly<Ref<AssetSummary | null>>,
  selectedSolarSystem: Readonly<Ref<string>>,
) {
  const { t } = useI18n()

  const solarSystems = computed(() => {
    const systems = new Set<string>()
    for (const location of fullSummary.value?.locations ?? []) {
      if (location.solarSystemName) {
        systems.add(location.solarSystemName)
      }
    }
    return Array.from(systems).sort()
  })

  const divisions = computed(() => {
    const counts = new Map<string, number>()
    for (const location of fullSummary.value?.locations ?? []) {
      for (const division of location.divisions) {
        counts.set(division.name, (counts.get(division.name) ?? 0) + division.count)
      }
    }
    return Array.from(counts, ([name, rowCount]) => ({ name, rowCount })).sort((a, b) => a.name.localeCompare(b.name))
  })

  function locationOptionLabel(locationName: string, solarSystemName: string | null): string {
    if (isUnresolvedStructureName(locationName)) {
      return solarSystemName
        ? t('assets.unknownStructure', { system: solarSystemName })
        : t('assets.unknownStructureNoSystem')
    }
    if (isUnresolvedLocationName(locationName)) {
      return solarSystemName
        ? t('assets.unknownLocation', { system: solarSystemName })
        : t('assets.unknownLocationNoSystem')
    }
    return locationName
  }

  const locations = computed(() => {
    const locs = new Map<string, { solarSystemName: string | null }>()
    for (const location of fullSummary.value?.locations ?? []) {
      if (!locs.has(location.locationName)) {
        locs.set(location.locationName, { solarSystemName: location.solarSystemName })
      }
    }

    let result = Array.from(locs.entries()).map(([name, data]) => ({
      name,
      label: locationOptionLabel(name, data.solarSystemName),
      solarSystemName: data.solarSystemName
    }))

    if (selectedSolarSystem.value) {
      result = result.filter(loc => loc.solarSystemName === selectedSolarSystem.value)
    }

    return result.sort((a, b) => a.label.localeCompare(b.label))
  })

  return { solarSystems, divisions, locations }
}
