export type SolarSystemRef = { id: number; name: string }

export type SystemLookup = { find: (token: string) => SolarSystemRef | null }

export type ShipLookup = { isShip: (word: string) => boolean }

export type IntelReportStatus = 'hostile' | 'clear'

export type IntelReport = {
  system: SolarSystemRef
  status: IntelReportStatus
  hostileCount: number | null
  pilots: string[]
  ships: string[]
  text: string
}

export function parseIntelText(text: string, systems: SystemLookup, ships?: ShipLookup): IntelReport | null {
  void text
  void systems
  void ships
  return null
}
