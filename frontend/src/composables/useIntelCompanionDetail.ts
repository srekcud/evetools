import { computed, ref, watch, type Ref } from 'vue'
import { useIntelAlertSettings } from '@/composables/useIntelAlertSettings'
import { bridgesInRange, characterThreatDistances } from '@/intel/intelCompanion'
import { apiRequest } from '@/services/api'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import type { IntelBridge, IntelBridgesData, IntelRouteData, IntelSystemStat, OwnCharacter } from '@/types/intel'

type DetailInputs = {
  enabled: Ref<boolean>
  characterSolarSystemId: Ref<number | null>
  threatSolarSystemId: Ref<number | null>
  ownCharacters: Ref<OwnCharacter[]>
}

function causeText(cause: unknown): string {
  return cause instanceof Error ? cause.message : String(cause)
}

function routeKeyOf(fromSolarSystemId: number, toSolarSystemId: number, useBridges: boolean): string {
  return `${fromSolarSystemId}:${toSolarSystemId}:${useBridges ? 1 : 0}`
}

export function useIntelCompanionDetail(inputs: DetailInputs) {
  const companion = useIntelCompanionStore()
  const { alertSettings } = useIntelAlertSettings()

  const stat = ref<IntelSystemStat | null>(null)
  const statError = ref<string | null>(null)
  const bridges = ref<IntelBridge[]>([])
  const bridgesError = ref<string | null>(null)
  const routes = ref(new Map<number, IntelRouteData>())
  const routeError = ref<string | null>(null)
  const routeKeys = new Map<number, string>()
  let latestSystemRequest = 0

  const bridgesWithinRange = computed(() => bridgesInRange(bridges.value, companion.rangeJumps))
  const characterDistances = computed(() => characterThreatDistances(inputs.ownCharacters.value, inputs.threatSolarSystemId.value, routes.value))

  async function loadStat(solarSystemId: number, ticket: number): Promise<void> {
    try {
      const response = await apiRequest<{ systems: IntelSystemStat[] }>(`/intel/system-stats?ids=${solarSystemId}`)
      if (ticket !== latestSystemRequest) return
      stat.value = response.systems.find(candidate => candidate.solarSystemId === solarSystemId) ?? null
      statError.value = null
    } catch (cause) {
      if (ticket !== latestSystemRequest) return
      stat.value = null
      statError.value = causeText(cause)
    }
  }

  async function loadBridges(solarSystemId: number, ticket: number): Promise<void> {
    try {
      const response = await apiRequest<IntelBridgesData>(`/intel/bridges?originSolarSystemId=${solarSystemId}`)
      if (ticket !== latestSystemRequest) return
      bridges.value = response.bridges
      bridgesError.value = null
    } catch (cause) {
      if (ticket !== latestSystemRequest) return
      bridges.value = []
      bridgesError.value = causeText(cause)
    }
  }

  async function loadRoute(character: OwnCharacter, fromSolarSystemId: number, toSolarSystemId: number, useBridges: boolean): Promise<void> {
    const key = routeKeyOf(fromSolarSystemId, toSolarSystemId, useBridges)
    routeKeys.set(character.eveCharacterId, key)
    const remaining = new Map(routes.value)
    remaining.delete(character.eveCharacterId)
    routes.value = remaining
    const parameters = new URLSearchParams({
      fromSolarSystemId: String(fromSolarSystemId),
      toSolarSystemId: String(toSolarSystemId),
      useBridges: useBridges ? '1' : '0',
    })
    try {
      const route = await apiRequest<IntelRouteData>(`/intel/route?${parameters.toString()}`)
      if (routeKeys.get(character.eveCharacterId) !== key) return
      routes.value = new Map(routes.value).set(character.eveCharacterId, route)
      routeError.value = null
    } catch (cause) {
      if (routeKeys.get(character.eveCharacterId) !== key) return
      routeError.value = causeText(cause)
    }
  }

  watch(
    [inputs.enabled, inputs.characterSolarSystemId],
    ([enabled, solarSystemId]) => {
      if (!enabled || solarSystemId === null) return
      const ticket = ++latestSystemRequest
      void loadStat(solarSystemId, ticket)
      void loadBridges(solarSystemId, ticket)
    },
    { immediate: true },
  )

  watch(
    [inputs.enabled, inputs.ownCharacters, inputs.threatSolarSystemId, () => alertSettings.value.countBridges],
    ([enabled, characters, threatSolarSystemId, useBridges]) => {
      if (!enabled || threatSolarSystemId === null) return
      for (const character of characters) {
        if (character.solarSystemId === null || character.solarSystemId === threatSolarSystemId) continue
        if (routeKeys.get(character.eveCharacterId) === routeKeyOf(character.solarSystemId, threatSolarSystemId, useBridges)) continue
        void loadRoute(character, character.solarSystemId, threatSolarSystemId, useBridges)
      }
    },
    { immediate: true },
  )

  return { stat, statError, bridgesWithinRange, bridgesError, characterDistances, routeError }
}
