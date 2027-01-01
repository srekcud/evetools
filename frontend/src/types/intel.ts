import type { components } from './api.generated'

export type IntelMapRange = 2 | 3 | 5 | 8

export type IntelMapData = components['schemas']['IntelMap']

export type IntelMapSystem = IntelMapData['systems'][number]

export type IntelMapLink = IntelMapData['links'][number]

export type IntelRouteData = components['schemas']['IntelRoute']

export type IntelRoutePath = NonNullable<IntelRouteData['shortest']>

export type IntelRouteSystem = IntelRoutePath['systems'][number]

export const INTEL_ROUTE_PREFERENCES = ['shortest', 'safer', 'avoidHighSec'] as const

export type IntelRoutePreference = (typeof INTEL_ROUTE_PREFERENCES)[number]

export type IntelRouteQuery = {
  fromSolarSystemId: number
  toSolarSystemId: number
  useBridges: boolean
  avoidSolarSystemIds: number[]
  preference?: IntelRoutePreference
}

export type IntelSystemStat = components['schemas']['IntelSystemStats']['systems'][number]

export type IntelRouteDangerResponse = components['schemas']['IntelRouteDanger']

export type IntelRouteDangerSystem = IntelRouteDangerResponse['systems'][number]

export type IntelBridgesData = components['schemas']['IntelBridge']

export type IntelBridge = IntelBridgesData['bridges'][number]

export type IntelBridgeEnd = IntelBridge['source']

export type OwnCharacter = {
  eveCharacterId: number
  name: string
  isMain: boolean
  solarSystemId: number | null
  solarSystemName: string | null
  online: boolean | null
}

export type SolarSystemChoice = components['schemas']['IntelSolarSystem']['systems'][number]
