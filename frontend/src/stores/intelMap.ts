import { trackEvent } from '@/analytics/trackEvent'
import { defineStore } from 'pinia'
import { computed, ref } from 'vue'
import type { SolarSystemRef } from '@/intel/intelReportParser'
import type { ResolvedPilot } from '@/intel/pilotRows'
import { apiRequest } from '@/services/api'
import type { Character } from '@/types'
import type {
  IntelBridgesData,
  IntelMapData,
  IntelMapRange,
  IntelRouteData,
  IntelRouteDangerResponse,
  IntelRouteDangerSystem,
  IntelRouteQuery,
  IntelSystemStat,
  OwnCharacter,
} from '@/types/intel'

export const INTEL_MAP_RANGES: readonly IntelMapRange[] = [2, 3, 5, 8]
export const DEFAULT_INTEL_MAP_RANGE: IntelMapRange = 3
export const MAX_RANGE: IntelMapRange = 8
export const PILOT_RESOLVE_BATCH_SIZE = 50
export const STATS_BATCH_SIZE = 50

export type IntelFlow = 'solarSystems' | 'characters' | 'map' | 'stats' | 'routeStats' | 'routeDanger' | 'route' | 'bridges' | 'pilots' | 'discover'

type CharacterLocationRow = {
  eveCharacterId: number
  solarSystemId: number | null
  solarSystemName: string | null
  online: boolean | null
}

const ALL_FLOWS: readonly IntelFlow[] = ['solarSystems', 'characters', 'map', 'stats', 'routeStats', 'routeDanger', 'route', 'bridges', 'pilots', 'discover']

function emptyByFlow<Value>(value: Value): Record<IntelFlow, Value> {
  return Object.fromEntries(ALL_FLOWS.map(flow => [flow, value])) as Record<IntelFlow, Value>
}

function mapKey(originSolarSystemId: number, range: IntelMapRange): string {
  return `${originSolarSystemId}:${range}`
}

function chunksOf<Item>(items: Item[], size: number): Item[][] {
  const chunks: Item[][] = []
  for (let start = 0; start < items.length; start += size) chunks.push(items.slice(start, start + size))
  return chunks
}

export const useIntelMapStore = defineStore('intelMap', () => {
  const solarSystems = ref<SolarSystemRef[]>([])
  const solarSystemsLoaded = ref(false)
  const ships = ref<string[]>([])
  const ownCharacters = ref<OwnCharacter[]>([])
  const ownCharactersLoaded = ref(false)
  const selectedCharacterId = ref<number | null>(null)
  const manualOrigin = ref<SolarSystemRef | null>(null)
  const range = ref<IntelMapRange>(DEFAULT_INTEL_MAP_RANGE)
  const avoidedSolarSystemIds = ref<number[]>([])
  const maps = ref(new Map<string, IntelMapData>())
  const stats = ref<IntelSystemStat[]>([])
  const routeStats = ref<IntelSystemStat[]>([])
  const routeDanger = ref<IntelRouteDangerSystem[]>([])
  const route = ref<IntelRouteData | null>(null)
  const bridges = ref<IntelBridgesData | null>(null)
  const resolvedPilots = ref<ResolvedPilot[]>([])
  const loading = ref(emptyByFlow(false))
  const errors = ref(emptyByFlow<string | null>(null))
  const latestRequest = emptyByFlow(0)
  const requestedPilotNames = new Set<string>()
  const mapLoadsInFlight = new Map<string, Promise<void>>()
  let charactersLoadInFlight: Promise<void> | null = null

  const selectedCharacter = computed(() => ownCharacters.value.find(character => character.eveCharacterId === selectedCharacterId.value) ?? null)

  const originSystem = computed<SolarSystemRef | null>(() => {
    if (manualOrigin.value !== null) return manualOrigin.value
    const located = selectedCharacter.value
    if (located === null || located.solarSystemId === null || located.solarSystemName === null) return null
    return { id: located.solarSystemId, name: located.solarSystemName }
  })

  const currentMap = computed(() => (originSystem.value === null ? null : (maps.value.get(mapKey(originSystem.value.id, range.value)) ?? null)))

  async function track<Value>(flow: IntelFlow, request: () => Promise<Value>, apply: (value: Value) => void): Promise<void> {
    const ticket = ++latestRequest[flow]
    loading.value[flow] = true
    errors.value[flow] = null
    try {
      const value = await request()
      if (ticket === latestRequest[flow]) apply(value)
    } catch (cause) {
      if (ticket === latestRequest[flow]) errors.value[flow] = cause instanceof Error ? cause.message : String(cause)
    } finally {
      if (ticket === latestRequest[flow]) loading.value[flow] = false
    }
  }

  async function loadSolarSystems(): Promise<boolean> {
    if (solarSystemsLoaded.value) return true
    await track(
      'solarSystems',
      () => Promise.all([
        apiRequest<{ systems: { solarSystemId: number; solarSystemName: string }[] }>('/intel/solar-systems'),
        apiRequest<{ ships: string[] }>('/intel/ships'),
      ]),
      ([systemsResponse, shipsResponse]) => {
        solarSystems.value = systemsResponse.systems.map(system => ({ id: system.solarSystemId, name: system.solarSystemName }))
        ships.value = shipsResponse.ships
        solarSystemsLoaded.value = true
      },
    )
    return solarSystemsLoaded.value
  }

  function selectDefaultCharacter(): void {
    if (selectedCharacterId.value !== null) return
    const locatedCharacters = ownCharacters.value.filter(character => character.solarSystemId !== null)
    const preferred = locatedCharacters.find(character => character.isMain) ?? locatedCharacters[0]
    if (preferred !== undefined) selectedCharacterId.value = preferred.eveCharacterId
  }

  async function loadOwnCharacters(): Promise<void> {
    await track(
      'characters',
      async () => {
        const [characters, locations] = await Promise.all([
          apiRequest<Character[]>('/me/characters'),
          apiRequest<CharacterLocationRow[]>('/me/characters/locations'),
        ])
        return characters.map((character): OwnCharacter => {
          const location = locations.find(row => row.eveCharacterId === character.eveCharacterId)
          return {
            eveCharacterId: character.eveCharacterId,
            name: character.name,
            isMain: character.isMain,
            solarSystemId: location === undefined ? null : location.solarSystemId,
            solarSystemName: location === undefined ? null : location.solarSystemName,
            online: location === undefined ? null : location.online,
          }
        })
      },
      value => {
        ownCharacters.value = value
        ownCharactersLoaded.value = true
        selectDefaultCharacter()
      },
    )
  }

  function ensureOwnCharacters(): Promise<void> {
    if (ownCharactersLoaded.value) return Promise.resolve()
    if (charactersLoadInFlight === null) {
      charactersLoadInFlight = loadOwnCharacters().finally(() => {
        charactersLoadInFlight = null
      })
    }
    return charactersLoadInFlight
  }

  function selectCharacter(eveCharacterId: number): void {
    selectedCharacterId.value = eveCharacterId
    manualOrigin.value = null
  }

  function chooseOrigin(system: SolarSystemRef): void {
    manualOrigin.value = system
  }

  async function fetchMap(originSolarSystemId: number, mapRange: IntelMapRange): Promise<void> {
    const key = mapKey(originSolarSystemId, mapRange)
    loading.value.map = true
    errors.value.map = null
    try {
      const value = await apiRequest<IntelMapData>(`/intel/map?originSolarSystemId=${originSolarSystemId}&range=${mapRange}`)
      maps.value = new Map(maps.value).set(key, value)
    } catch (cause) {
      errors.value.map = cause instanceof Error ? cause.message : String(cause)
    } finally {
      mapLoadsInFlight.delete(key)
      loading.value.map = mapLoadsInFlight.size > 0
    }
  }

  function loadMap(originSolarSystemId: number, mapRange: IntelMapRange): Promise<void> {
    const key = mapKey(originSolarSystemId, mapRange)
    if (maps.value.has(key)) return Promise.resolve()
    const inFlight = mapLoadsInFlight.get(key)
    if (inFlight !== undefined) return inFlight
    const started = fetchMap(originSolarSystemId, mapRange)
    mapLoadsInFlight.set(key, started)
    return started
  }

  async function fetchStats(solarSystemIds: number[]): Promise<IntelSystemStat[]> {
    const responses = await Promise.all(
      chunksOf(solarSystemIds, STATS_BATCH_SIZE).map(ids => apiRequest<{ systems: IntelSystemStat[] }>(`/intel/system-stats?ids=${ids.join(',')}`)),
    )
    return responses.flatMap(response => response.systems)
  }

  async function loadStats(solarSystemIds: number[]): Promise<void> {
    await track('stats', () => fetchStats(solarSystemIds), value => {
      stats.value = value
    })
  }

  async function loadRouteStats(solarSystemIds: number[]): Promise<void> {
    routeStats.value = []
    await track('routeStats', () => fetchStats(solarSystemIds), value => {
      routeStats.value = value
    })
  }

  async function fetchRouteDanger(solarSystemIds: number[]): Promise<IntelRouteDangerSystem[]> {
    const settled = new Map<number, IntelRouteDangerSystem>()
    let remaining = solarSystemIds
    while (remaining.length > 0) {
      const response = await apiRequest<IntelRouteDangerResponse>(`/intel/route-danger?ids=${remaining.join(',')}`)
      response.systems.forEach(system => settled.set(system.solarSystemId, system))
      if (response.retryAfterSeconds !== null) break
      remaining = response.systems.filter(system => system.state === 'pending').map(system => system.solarSystemId)
    }
    return [...settled.values()]
  }

  async function loadRouteDanger(solarSystemIds: number[]): Promise<void> {
    routeDanger.value = []
    await track('routeDanger', () => fetchRouteDanger(solarSystemIds), value => {
      routeDanger.value = value
    })
  }

  async function loadRoute(query: IntelRouteQuery): Promise<void> {
    const parameters = new URLSearchParams({
      fromSolarSystemId: String(query.fromSolarSystemId),
      toSolarSystemId: String(query.toSolarSystemId),
      useBridges: query.useBridges ? '1' : '0',
      preference: query.preference ?? 'shortest',
    })
    if (query.avoidSolarSystemIds.length > 0) parameters.set('avoid', query.avoidSolarSystemIds.join(','))
    await track('route', () => apiRequest<IntelRouteData>(`/intel/route?${parameters.toString()}`), value => {
      route.value = value
      trackEvent('intel_route_computed', {})
    })
  }

  function clearRoute(): void {
    latestRequest.route++
    latestRequest.routeStats++
    latestRequest.routeDanger++
    loading.value.route = false
    loading.value.routeStats = false
    loading.value.routeDanger = false
    errors.value.route = null
    errors.value.routeStats = null
    errors.value.routeDanger = null
    route.value = null
    routeStats.value = []
    routeDanger.value = []
  }

  async function loadBridges(originSolarSystemId: number | null): Promise<void> {
    const query = originSolarSystemId === null ? '' : `?originSolarSystemId=${originSolarSystemId}`
    await track('bridges', () => apiRequest<IntelBridgesData>(`/intel/bridges${query}`), value => {
      bridges.value = value
    })
  }

  async function discoverBridges(originSolarSystemId: number | null): Promise<void> {
    await track('discover', () => apiRequest<unknown>('/me/ansiblex/discover', { method: 'POST', body: '{}' }), () => undefined)
    if (errors.value.discover === null) await loadBridges(originSolarSystemId)
  }

  async function resolvePilots(names: string[]): Promise<void> {
    const pending = [...new Set(names)].filter(name => !requestedPilotNames.has(name))
    for (const batch of chunksOf(pending, PILOT_RESOLVE_BATCH_SIZE)) {
      batch.forEach(name => requestedPilotNames.add(name))
      await track(
        'pilots',
        () => apiRequest<{ pilots: ResolvedPilot[] }>('/intel/pilots/resolve', { method: 'POST', body: JSON.stringify({ names: batch }) }),
        value => {
          resolvedPilots.value = [...resolvedPilots.value, ...value.pilots]
        },
      )
      if (errors.value.pilots !== null) batch.forEach(name => requestedPilotNames.delete(name))
    }
  }

  function toggleAvoided(solarSystemId: number): void {
    avoidedSolarSystemIds.value = avoidedSolarSystemIds.value.includes(solarSystemId)
      ? avoidedSolarSystemIds.value.filter(id => id !== solarSystemId)
      : [...avoidedSolarSystemIds.value, solarSystemId]
  }

  function mapOf(originSolarSystemId: number, mapRange: IntelMapRange): IntelMapData | null {
    return maps.value.get(mapKey(originSolarSystemId, mapRange)) ?? null
  }

  return {
    solarSystems,
    ships,
    ownCharacters,
    selectedCharacterId,
    selectedCharacter,
    manualOrigin,
    range,
    avoidedSolarSystemIds,
    stats,
    routeStats,
    routeDanger,
    route,
    bridges,
    resolvedPilots,
    loading,
    errors,
    originSystem,
    currentMap,
    loadSolarSystems,
    loadOwnCharacters,
    ensureOwnCharacters,
    selectCharacter,
    chooseOrigin,
    loadMap,
    mapOf,
    loadStats,
    loadRouteStats,
    loadRouteDanger,
    loadRoute,
    clearRoute,
    loadBridges,
    discoverBridges,
    resolvePilots,
    toggleAvoided,
  }
})
