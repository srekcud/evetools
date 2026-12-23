export type IntelMapRange = 2 | 3 | 5 | 8

export type IntelMapSystem = {
  solarSystemId: number
  solarSystemName: string
  security: number
  regionId: number
  regionName: string
  x: number | null
  z: number | null
  jumps: number
}

export type IntelMapLink = {
  fromSolarSystemId: number
  toSolarSystemId: number
  viaAnsiblex: boolean
}

export type IntelMapData = {
  systems: IntelMapSystem[]
  links: IntelMapLink[]
}

export type IntelRouteSystem = {
  solarSystemId: number
  solarSystemName: string
  viaAnsiblexFromPrevious: boolean
}

export type IntelRoutePath = {
  jumps: number
  viaAnsiblexGate: boolean
  systems: IntelRouteSystem[]
}

export type IntelRouteData = {
  shortest: IntelRoutePath | null
  retained: IntelRoutePath | null
}

export type IntelRouteQuery = {
  fromSolarSystemId: number
  toSolarSystemId: number
  useBridges: boolean
  avoidSolarSystemIds: number[]
}

export type IntelSystemStat = {
  solarSystemId: number
  shipKills: number
  podKills: number
  npcKills: number
  jumps: number
}

export type IntelBridgeEnd = {
  solarSystemId: number
  solarSystemName: string
  regionName: string | null
}

export type IntelBridge = {
  structureId: number
  name: string
  source: IntelBridgeEnd
  destination: IntelBridgeEnd
  lastSeenAt: string | null
  stale: boolean
  jumpsFromOrigin: number | null
}

export type IntelBridgesData = {
  allianceId: number | null
  bridges: IntelBridge[]
}

export type OwnCharacter = {
  eveCharacterId: number
  name: string
  isMain: boolean
  solarSystemId: number | null
  solarSystemName: string | null
  online: boolean | null
}

export type SolarSystemChoice = {
  solarSystemId: number
  solarSystemName: string
}
