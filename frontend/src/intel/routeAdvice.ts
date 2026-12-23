import type { ChannelReport } from '@/intel/chatLogWatcher'

export type RouteReason = { solarSystemId: number; hostileCount: number | null; ageSeconds: number }

export function routeReasons(_shortestSystemIds: readonly number[], _reports: ChannelReport[], _nowMs: number): RouteReason[] {
  return []
}
