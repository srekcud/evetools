import type { NearestThreat } from '@/intel/threats'

export function isWithinSoundThreshold(threat: NearestThreat | null, thresholdJumps: number): threat is NearestThreat & { jumps: number } {
  return threat !== null && threat.jumps !== null && threat.jumps <= thresholdJumps
}

export function threatAlertKey(threat: NearestThreat): string {
  return `${threat.report.system.id}:${threat.report.at}`
}
