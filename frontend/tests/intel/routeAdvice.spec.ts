import { routeReasons } from '@/intel/routeAdvice'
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
