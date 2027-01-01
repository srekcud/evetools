import type { LocalScanAlliance } from '@/intel/localScan'
import type { PilotCard, PilotHint, PilotHotdropHint } from '@/intel/pilotDanger'

export type GroupMarkerKind = PilotHotdropHint | PilotHint

export type GroupMarker = {
  kind: GroupMarkerKind
  pilotNames: string[]
}

export type GroupMarkers = {
  totalCount: number
  readCount: number
  undeterminedCount: number
  markers: GroupMarker[]
}

type GroupPilot = { name: string; characterId: number }

const MARKER_ORDER: readonly GroupMarkerKind[] = ['cyno', 'covert_cyno', 'black_ops', 'capital', 'interdictor', 'gate_camp']

export function allianceGroupKey(allianceId: number | null): string {
  return `alliance:${allianceId ?? 'none'}`
}

export function corporationGroupKey(corporationId: number): string {
  return `corporation:${corporationId}`
}

export function pilotsOfAlliance(alliance: LocalScanAlliance): GroupPilot[] {
  return alliance.corporations.flatMap(corporation => corporation.pilots)
}

function markersOfCard(card: PilotCard): GroupMarkerKind[] {
  const hotdrop = card.zkillboard.hotdrop
  return [...(hotdrop.state === 'ready' ? hotdrop.hints : []), ...card.zkillboard.hints]
}

function isUndetermined(card: PilotCard): boolean {
  const hotdrop = card.zkillboard.hotdrop
  return hotdrop.state !== 'ready' || hotdrop.unknownHints.length > 0
}

export function markersOfGroup(pilots: readonly GroupPilot[], cards: ReadonlyMap<number, PilotCard>): GroupMarkers {
  const readPilots = pilots.flatMap(pilot => {
    const card = cards.get(pilot.characterId)
    return card !== undefined && card.zkillboard.state === 'ready' ? [{ pilot, card }] : []
  })
  const markers = MARKER_ORDER.flatMap(kind => {
    const pilotNames = readPilots.filter(({ card }) => markersOfCard(card).includes(kind)).map(({ pilot }) => pilot.name)
    return pilotNames.length === 0 ? [] : [{ kind, pilotNames }]
  })
  return {
    totalCount: pilots.length,
    readCount: readPilots.length,
    undeterminedCount: readPilots.filter(({ card }) => isUndetermined(card)).length,
    markers,
  }
}
