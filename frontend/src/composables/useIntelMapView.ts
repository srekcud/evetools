import { storeToRefs } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { useIntelShipTracking } from '@/composables/useIntelShipTracking'
import { useNow } from '@/composables/useNow'
import { distancesFromOrigin } from '@/intel/jumpDistances'
import { latestReportBySystem } from '@/intel/latestReports'
import { nearestThreat } from '@/intel/threats'
import { MAX_RANGE, STATS_BATCH_SIZE, useIntelMapStore } from '@/stores/intelMap'
import { useIntelReportsStore } from '@/stores/intelReports'

export function useIntelMapView() {
  const intelStore = useIntelMapStore()
  const { reports } = storeToRefs(useIntelReportsStore())
  const { ownCharacters, originSystem, range, currentMap, stats } = storeToRefs(intelStore)
  const { alertSettings } = useIntelAlertSettings()
  const now = useNow()
  const shipTracking = useIntelShipTracking(reports, now)

  const showBridges = ref(true)
  const showOwnCharacters = ref(true)
  const showKills = ref(false)
  const showJumps = ref(false)
  const rangeOnly = ref(true)
  const selectedSystemId = ref<number | null>(null)

  const systems = computed(() => (currentMap.value === null ? [] : currentMap.value.systems))
  const links = computed(() => (currentMap.value === null ? [] : currentMap.value.links))
  const jumpsBySolarSystemId = computed(() => new Map(systems.value.map(system => [system.solarSystemId, system.jumps])))
  const latestBySystem = computed(() => latestReportBySystem(reports.value))
  const statsBySystem = computed(() => new Map(stats.value.map(stat => [stat.solarSystemId, stat])))
  const originStat = computed(() => (originSystem.value === null ? null : (statsBySystem.value.get(originSystem.value.id) ?? null)))
  const threat = computed(() => nearestThreat(reports.value, jumpsBySolarSystemId.value, now.value))
  const selectedSystem = computed(() => systems.value.find(system => system.solarSystemId === selectedSystemId.value) ?? null)
  const selectedReports = computed(() => reports.value.filter(report => report.system.id === selectedSystemId.value))
  const selectedFleet = computed(() => (selectedSystemId.value === null ? [] : (shipTracking.fleetBySystem.value.get(selectedSystemId.value) ?? [])))

  const ownCharacterNamesBySystem = computed(() => {
    const names = new Map<number, string[]>()
    for (const character of ownCharacters.value) {
      if (character.solarSystemId !== null) names.set(character.solarSystemId, [...(names.get(character.solarSystemId) ?? []), character.name])
    }
    return names
  })

  const threatJumpsByCharacter = computed(() => {
    const byCharacter = new Map<number, number | null>()
    for (const character of ownCharacters.value) {
      if (character.solarSystemId === null) continue
      const map = intelStore.mapOf(character.solarSystemId, MAX_RANGE)
      if (map === null) continue
      const distances = distancesFromOrigin(map, character.solarSystemId, alertSettings.value.countBridges)
      byCharacter.set(character.eveCharacterId, nearestThreat(reports.value, distances, now.value)?.jumps ?? null)
    }
    return byCharacter
  })

  watch(
    [originSystem, range],
    ([origin, selectedRange]) => {
      selectedSystemId.value = null
      if (origin !== null) void intelStore.loadMap(origin.id, selectedRange)
    },
    { immediate: true },
  )

  watch(
    systems,
    loaded => {
      const nearest = [...loaded].sort((left, right) => left.jumps - right.jumps).slice(0, STATS_BATCH_SIZE)
      if (nearest.length > 0) void intelStore.loadStats(nearest.map(system => system.solarSystemId))
    },
    { immediate: true },
  )

  function selectSystem(solarSystemId: number): void {
    selectedSystemId.value = selectedSystemId.value === solarSystemId ? null : solarSystemId
  }

  function avoidThreat(solarSystemId: number): void {
    if (!intelStore.avoidedSolarSystemIds.includes(solarSystemId)) intelStore.toggleAvoided(solarSystemId)
  }

  return {
    now,
    reports,
    showBridges,
    showOwnCharacters,
    showKills,
    showJumps,
    rangeOnly,
    systems,
    links,
    jumpsBySolarSystemId,
    latestBySystem,
    statsBySystem,
    originStat,
    threat,
    selectedSystem,
    selectedReports,
    selectedFleet,
    ...shipTracking,
    ownCharacterNamesBySystem,
    threatJumpsByCharacter,
    selectedSystemId,
    selectSystem,
    avoidThreat,
  }
}
