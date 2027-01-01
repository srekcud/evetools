import { ROUTE_DANGER_MAX_SYSTEMS, routeCamps, routeDangerSystemIds, routeReasons, routeTraffic } from '@/intel/routeAdvice'
import type { IntelRouteDangerSystem } from '@/types/intel'
import { MINUTE_MS, NOW_MS, reportOf } from './intelFixtures'

function systemOf(id: number) {
  return { id, name: `SYS-${id}` }
}

describe('route advice', () => {
  it('lists the intermediate systems of the shortest path with a hostile report of less than 15 minutes, in path order', () => {
    const path = [40001, 40002, 40003, 40004, 40005]
    const reports = [
      reportOf(systemOf(40001), 1 * MINUTE_MS, { hostileCount: 6 }),
      reportOf(systemOf(40002), 16 * MINUTE_MS, { hostileCount: 2 }),
      reportOf(systemOf(40003), 4 * MINUTE_MS, { hostileCount: 3 }),
      reportOf(systemOf(40003), 9 * MINUTE_MS, { hostileCount: 8 }),
      reportOf(systemOf(40004), 14 * MINUTE_MS, { hostileCount: null }),
      reportOf(systemOf(40005), 2 * MINUTE_MS, { hostileCount: 4 }),
      reportOf(systemOf(40009), 3 * MINUTE_MS, { hostileCount: 5 }),
    ]

    expect(routeReasons(path, reports, NOW_MS)).toEqual([
      { solarSystemId: 40003, hostileCount: 3, ageSeconds: 240 },
      { solarSystemId: 40004, hostileCount: null, ageSeconds: 840 },
    ])
    expect(routeReasons(path, [], NOW_MS)).toEqual([])
  })
})

function statOf(solarSystemId: number, shipKills: number, podKills: number, jumps: number) {
  return { solarSystemId, shipKills, podKills, npcKills: 0, jumps }
}

describe('route traffic', () => {
  it('lists the intermediate systems with ship or pod kills in the last hour, in path order, with their figures', () => {
    const path = [40001, 40002, 40003, 40004, 40005]
    const stats = [statOf(40001, 9, 9, 90), statOf(40002, 0, 0, 12), statOf(40003, 3, 0, 41), statOf(40004, 0, 2, 7), statOf(40005, 5, 5, 50), statOf(40009, 8, 8, 80)]

    expect(routeTraffic(path, stats)).toEqual([
      { solarSystemId: 40003, shipKills: 3, podKills: 0, jumps: 41 },
      { solarSystemId: 40004, shipKills: 0, podKills: 2, jumps: 7 },
    ])
  })

  it('shows nothing for a quiet route, for a system absent from the stats and for a route without intermediate system', () => {
    expect(routeTraffic([40001, 40002, 40003], [statOf(40002, 0, 0, 30)])).toEqual([])
    expect(routeTraffic([40001, 40002, 40003], [])).toEqual([])
    expect(routeTraffic([40001, 40002], [statOf(40001, 4, 4, 4), statOf(40002, 4, 4, 4)])).toEqual([])
  })
})

function dangerOf(solarSystemId: number, overrides: Partial<IntelRouteDangerSystem> = {}): IntelRouteDangerSystem {
  return {
    solarSystemId,
    state: 'ready',
    hints: [],
    killCount: 0,
    lastKillAt: null,
    readAt: new Date(NOW_MS - 3 * MINUTE_MS).toISOString(),
    ...overrides,
  }
}

describe('route gate camps', () => {
  const path = [40001, 40002, 40003, 40004]

  it('asks about the intermediate systems only, at most twenty', () => {
    const longPath = Array.from({ length: ROUTE_DANGER_MAX_SYSTEMS + 10 }, (_, index) => 40000 + index)

    expect(routeDangerSystemIds(path)).toEqual([40002, 40003])
    expect(routeDangerSystemIds(longPath)).toEqual(longPath.slice(1, ROUTE_DANGER_MAX_SYSTEMS + 1))
  })

  it('lists the systems with hints with the age of the last kill and of the read, and skips the quiet ones', () => {
    const danger = [
      dangerOf(40002, { hints: ['interdictor', 'gate_kill'], killCount: 4, lastKillAt: new Date(NOW_MS - 12 * MINUTE_MS).toISOString() }),
      dangerOf(40003),
    ]

    expect(routeCamps(path, danger, NOW_MS)).toEqual({
      camps: [{ solarSystemId: 40002, hints: ['interdictor', 'gate_kill'], killCount: 4, lastKillAgeMinutes: 12, readAgeMinutes: 3 }],
      unknownCount: 0,
      uncheckedCount: 0,
    })
  })

  it('counts a system that was not read, is pending or is unknown as unknown, never as safe', () => {
    const danger = [dangerOf(40002, { state: 'unknown', hints: null, killCount: null, readAt: null })]

    expect(routeCamps(path, danger, NOW_MS)).toEqual({ camps: [], unknownCount: 2, uncheckedCount: 0 })
    expect(routeCamps(path, [dangerOf(40002, { state: 'pending', hints: null, killCount: null, readAt: null }), dangerOf(40003)], NOW_MS).unknownCount).toBe(1)
    expect(routeCamps(path, [], NOW_MS).unknownCount).toBe(2)
  })

  it('reports the systems beyond the checked limit and never a negative age', () => {
    const longPath = Array.from({ length: ROUTE_DANGER_MAX_SYSTEMS + 5 }, (_, index) => 40000 + index)
    const future = new Date(NOW_MS + 2 * MINUTE_MS).toISOString()

    expect(routeCamps(longPath, [], NOW_MS).uncheckedCount).toBe(3)
    expect(routeCamps(path, [dangerOf(40002, { hints: ['smartbomb'], killCount: 1, lastKillAt: future, readAt: future })], NOW_MS).camps[0]).toMatchObject({ lastKillAgeMinutes: 0, readAgeMinutes: 0 })
  })
})
