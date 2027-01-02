import type { ChannelReport } from '@/intel/chatLogWatcher'
import { highestDanger, type DangerReading, type PilotSummary } from '@/intel/pilotDanger'
import type { ResolvedPilot } from '@/intel/pilotRows'

export type ReportDanger = {
  danger: DangerReading | null
  characterId: number | null
}

const PENDING_READING: DangerReading = { state: 'pending', score: null, level: null }

export function reportPilotIds(report: ChannelReport, resolvedPilots: readonly ResolvedPilot[]): number[] {
  const names = new Set(report.pilots)
  return resolvedPilots.filter(pilot => names.has(pilot.name)).map(pilot => pilot.characterId)
}

export function reportDanger(report: ChannelReport, resolvedPilots: readonly ResolvedPilot[], dangers: ReadonlyMap<number, PilotSummary>): ReportDanger | null {
  if (report.status === 'clear') return null
  const ids = reportPilotIds(report, resolvedPilots)
  const top = highestDanger(ids, dangers)
  if (top !== null) return { danger: top, characterId: top.characterId }
  const summaries = ids.map(id => dangers.get(id))
  if (summaries.some(summary => summary === undefined || summary.state === 'pending')) return { danger: PENDING_READING, characterId: null }
  const unavailable = summaries.find(summary => summary !== undefined && summary.state === 'unavailable')
  return { danger: unavailable === undefined ? null : unavailable, characterId: null }
}
