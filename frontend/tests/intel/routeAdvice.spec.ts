import { routeReasons, routeTraffic } from '@/intel/routeAdvice'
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
