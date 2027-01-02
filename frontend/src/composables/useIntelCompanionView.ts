import { storeToRefs } from 'pinia'
import { computed, ref, watch } from 'vue'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { useIntelShipTracking } from '@/composables/useIntelShipTracking'
import { useNow } from '@/composables/useNow'
import { approachSystemNames, bridgeCountsFromOrigin, distancesFromOrigin } from '@/intel/jumpDistances'
import { latestReportBySystem } from '@/intel/latestReports'
import { latestClearedThreat, nearestThreatFromCharacters, type CharacterThreatOrigin } from '@/intel/threats'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { MAX_RANGE, useIntelMapStore } from '@/stores/intelMap'
import { useIntelReportsStore } from '@/stores/intelReports'
import type { OwnCharacter } from '@/types/intel'

export const RECENT_REPORT_COUNT = 5

function preferredCharacter(characters: readonly OwnCharacter[]): OwnCharacter | null {
  const located = characters.filter(character => character.solarSystemId !== null)
  return located.find(character => character.isMain) ?? located[0] ?? characters.find(character => character.isMain) ?? characters[0] ?? null
}

export function useIntelCompanionView() {
  const companion = useIntelCompanionStore()
  const intelStore = useIntelMapStore()
  const { ownCharacters, errors, loading } = storeToRefs(intelStore)
  const { reports } = storeToRefs(useIntelReportsStore())
  const { alertSettings } = useIntelAlertSettings()
  const now = useNow()
  const shipTracking = useIntelShipTracking(reports, now)
  const focusedSolarSystemId = ref<number | null>(null)

  const activeCharacter = computed<OwnCharacter | null>(
    () => ownCharacters.value.find(character => character.eveCharacterId === companion.selectedCharacterId) ?? preferredCharacter(ownCharacters.value),
  )
  const characterSolarSystemId = computed(() => (activeCharacter.value === null ? null : activeCharacter.value.solarSystemId))
  const displayedSolarSystemId = computed(() => focusedSolarSystemId.value ?? characterSolarSystemId.value)

  const characterMap = computed(() => (characterSolarSystemId.value === null ? null : intelStore.mapOf(characterSolarSystemId.value, companion.rangeJumps)))
  const displayedMap = computed(() => (displayedSolarSystemId.value === null ? null : intelStore.mapOf(displayedSolarSystemId.value, companion.rangeJumps)))

  const characterSystem = computed(() => (characterMap.value === null ? null : (characterMap.value.systems.find(system => system.solarSystemId === characterSolarSystemId.value) ?? null)))
  const displayedSystems = computed(() => (displayedMap.value === null ? [] : displayedMap.value.systems))
  const displayedLinks = computed(() => (displayedMap.value === null ? [] : displayedMap.value.links))
  const focusedSystemName = computed(() => displayedSystems.value.find(system => system.solarSystemId === focusedSolarSystemId.value)?.solarSystemName ?? null)

  const jumpsBySolarSystemId = computed(() => new Map((characterMap.value === null ? [] : characterMap.value.systems).map(system => [system.solarSystemId, system.jumps])))
  const bridgeCountsBySolarSystemId = computed(() => (characterMap.value === null || characterSolarSystemId.value === null ? new Map<number, number>() : bridgeCountsFromOrigin(characterMap.value, characterSolarSystemId.value)))
  const latestBySystem = computed(() => latestReportBySystem(reports.value))
  const locatedCharacterSystemIds = computed(() => [...new Set(ownCharacters.value.flatMap(character => (character.solarSystemId === null ? [] : [character.solarSystemId])))])
  const threatOrigins = computed<CharacterThreatOrigin[]>(() => {
    const origins: CharacterThreatOrigin[] = []
    const ordered = activeCharacter.value === null ? ownCharacters.value : [activeCharacter.value, ...ownCharacters.value.filter(character => character !== activeCharacter.value)]
    for (const character of ordered) {
      if (character.solarSystemId === null) continue
      const map = intelStore.mapOf(character.solarSystemId, MAX_RANGE)
      if (map === null) continue
      const jumpsBySolarSystemId = distancesFromOrigin(map, character.solarSystemId, alertSettings.value.countBridges)
      origins.push({ name: character.name, jumpsBySolarSystemId, approachNamesBySolarSystemId: approachSystemNames(map, jumpsBySolarSystemId) })
    }
    return origins
  })
  const threat = computed(() => nearestThreatFromCharacters(reports.value, threatOrigins.value, now.value))
  const clearedThreat = computed(() => latestClearedThreat(reports.value, now.value))
  const recentReports = computed(() => reports.value.slice(0, RECENT_REPORT_COUNT))

  const ownCharacterNamesBySystem = computed(() => {
    const names = new Map<number, string[]>()
    for (const character of ownCharacters.value) {
      if (character.solarSystemId !== null) names.set(character.solarSystemId, [...(names.get(character.solarSystemId) ?? []), character.name])
    }
    return names
  })

  watch(
    [characterSolarSystemId, displayedSolarSystemId, () => companion.rangeJumps],
    ([characterId, displayedId, range]) => {
      if (characterId !== null) void intelStore.loadMap(characterId, range)
      if (displayedId !== null) void intelStore.loadMap(displayedId, range)
    },
    { immediate: true },
  )

  watch(
    locatedCharacterSystemIds,
    systemIds => {
      for (const solarSystemId of systemIds) void intelStore.loadMap(solarSystemId, MAX_RANGE)
    },
    { immediate: true },
  )

  watch(characterSolarSystemId, () => {
    focusedSolarSystemId.value = null
  })

  function focusOn(solarSystemId: number): void {
    focusedSolarSystemId.value = solarSystemId === characterSolarSystemId.value ? null : solarSystemId
  }

  function recenter(): void {
    focusedSolarSystemId.value = null
  }

  return {
    now,
    ownCharacters,
    charactersLoading: computed(() => loading.value.characters),
    mapError: computed(() => errors.value.map),
    charactersError: computed(() => errors.value.characters),
    activeCharacter,
    characterSolarSystemId,
    characterSystem,
    displayedSolarSystemId,
    displayedSystems,
    displayedLinks,
    focusedSolarSystemId,
    focusedSystemName,
    jumpsBySolarSystemId,
    bridgeCountsBySolarSystemId,
    latestBySystem,
    threat,
    clearedThreat,
    recentReports,
    ownCharacterNamesBySystem,
    ...shipTracking,
    focusOn,
    recenter,
  }
}
