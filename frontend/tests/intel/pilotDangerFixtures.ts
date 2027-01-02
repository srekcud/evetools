import type { PilotRow } from '@/intel/pilotRows'
import type { PilotCard, PilotSummary } from '@/intel/pilotDanger'
import { K7_MDS } from './chatLogFixtures'

type SummaryOverrides = Partial<PilotSummary>

export function summaryOf(characterId: number, overrides: SummaryOverrides = {}): PilotSummary {
  return {
    characterId,
    state: 'ready',
    score: 50,
    level: 'medium',
    shipsDestroyed: 100,
    shipsLost: 10,
    standing: { state: 'neutral', value: 0, source: null, reason: null },
    ...overrides,
  }
}

export function pendingSummaryOf(characterId: number): PilotSummary {
  return summaryOf(characterId, { state: 'pending', score: null, level: null, shipsDestroyed: null, shipsLost: null })
}

export function unknownSummaryOf(characterId: number): PilotSummary {
  return summaryOf(characterId, { state: 'unknown', score: null, level: null, shipsDestroyed: null, shipsLost: null })
}

export function rowOf(name: string, characterId: number, overrides: Partial<PilotRow> = {}): PilotRow {
  return {
    name,
    unresolved: false,
    characterId,
    corporationName: 'Hollow Order',
    allianceName: 'Pale Accord',
    lastSeenSystem: K7_MDS,
    lastSeenAgeSeconds: 600,
    jumps: 7,
    ships: ['Loki'],
    unassignedShips: [],
    history: [],
    ...overrides,
  }
}

export function cardOf(characterId: number, overrides: Partial<PilotCard['zkillboard']> = {}): PilotCard {
  return {
    characterId,
    name: 'Aria Voss',
    corporation: { id: 2001, name: 'Hollow Order' },
    alliance: { id: 3001, name: 'Pale Accord' },
    standing: { state: 'red', value: -10, source: 'alliance', reason: null },
    profile: { ageDays: 2557, securityStatus: -4.2, recentCorporationCount: 2 },
    zkillboard: {
      state: 'ready',
      retryAfterSeconds: null,
      score: 83,
      level: 'high',
      shipsDestroyed: 137,
      shipsLost: 29,
      recentKills: 14,
      topShips: [
        { shipTypeId: 11959, shipName: 'Loki', groupName: 'Strategic Cruiser', kills: 40 },
        { shipTypeId: 22456, shipName: 'Sabre', groupName: 'Interdictor', kills: 10 },
      ],
      hints: ['interdictor', 'gate_camp'],
      hotdrop: { state: 'ready', retryAfterSeconds: null, hints: ['cyno', 'black_ops'], unknownHints: [] },
      combat: {
        state: 'ready',
        retryAfterSeconds: null,
        killCount: 200,
        soloPercentage: 12,
        averageGangSize: 7.4,
        hourlyKills: [0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 5, 20, 40, 60, 40, 20, 10, 3, 2, 0],
        systems: [
          { solarSystemId: 30000142, solarSystemName: 'Kisogo', kills: 90 },
          { solarSystemId: 30000144, solarSystemName: 'Perimeter', kills: 60 },
          { solarSystemId: 30000145, solarSystemName: null, kills: 20 },
        ],
        ships: [
          { shipTypeId: 11965, shipName: 'Loki', kills: 120 },
          { shipTypeId: 22456, shipName: 'Sabre', kills: 50 },
        ],
      },
      url: `https://zkillboard.com/character/${characterId}/`,
      ...overrides,
    },
  }
}
