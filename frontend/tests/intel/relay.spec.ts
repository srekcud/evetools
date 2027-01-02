import { RELAYED_REPORT_LIFETIME_MS, fromRelayPayload, isExpired, reportKey, toRelayPayload } from '@/intel/relay'
import { K7_MDS, MJ_5F9 } from './chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from './intelFixtures'

const CRIMSON_PILOTS = ['Dras Okoye', 'Ilsa Verhoeven']

describe('intel relay report key', () => {
  it('is the same for a local report and its relayed copy whatever the pilot order, and differs as soon as the system, the time, the channel, the status, the count or the pilots differ', () => {
    const local = reportOf(K7_MDS, MINUTE_MS, { pilots: CRIMSON_PILOTS, ships: ['Loki'], hostileCount: 2 })
    const relayed = fromRelayPayload({ ...toRelayPayload(local), solarSystemName: K7_MDS.name, pilots: [...CRIMSON_PILOTS].reverse() })

    expect(reportKey(relayed)).toBe(reportKey(local))

    const variants = [
      reportOf(MJ_5F9, MINUTE_MS, { pilots: CRIMSON_PILOTS, hostileCount: 2 }),
      reportOf(K7_MDS, 2 * MINUTE_MS, { pilots: CRIMSON_PILOTS, hostileCount: 2 }),
      { ...local, channel: 'delve.intel' },
      reportOf(K7_MDS, MINUTE_MS, { pilots: CRIMSON_PILOTS, hostileCount: 2, status: 'clear' }),
      reportOf(K7_MDS, MINUTE_MS, { pilots: CRIMSON_PILOTS, hostileCount: 3 }),
      reportOf(K7_MDS, MINUTE_MS, { pilots: ['Dras Okoye'], hostileCount: 2 }),
    ]

    const keys = new Set([reportKey(local), ...variants.map(reportKey)])

    expect(keys.size).toBe(variants.length + 1)
  })
})

describe('intel relay pairing', () => {
  it('sends the pairing of ships with pilots and gives it back on the relayed report, an empty pairing when an older payload has none', () => {
    const pilotShips = [{ pilot: 'Dras Okoye', ships: ['Loki'] }, { pilot: 'Ilsa Verhoeven', ships: ['Sabre'] }]
    const local = reportOf(K7_MDS, MINUTE_MS, { pilots: CRIMSON_PILOTS, ships: ['Loki', 'Sabre'], pilotShips })

    const payload = toRelayPayload(local)
    const relayed = fromRelayPayload({ ...payload, solarSystemName: K7_MDS.name })

    expect(payload.pilotShips).toEqual(pilotShips)
    expect(relayed.pilotShips).toEqual(pilotShips)

    const { pilotShips: _omitted, ...olderPayload } = payload
    expect(fromRelayPayload({ ...olderPayload, solarSystemName: K7_MDS.name }).pilotShips).toEqual([])
  })
})

describe('intel relay payloads', () => {
  it('sends the analysed fields only and rebuilds a relayed report with the system name of the server and an empty text and reporter', () => {
    const local = reportOf(K7_MDS, MINUTE_MS, { pilots: CRIMSON_PILOTS, ships: ['Loki'], hostileCount: 2 })

    expect(toRelayPayload(local)).toEqual({
      solarSystemId: K7_MDS.id,
      status: 'hostile',
      hostileCount: 2,
      pilots: CRIMSON_PILOTS,
      ships: ['Loki'],
      pilotShips: [],
      channel: 'aldarin.intel',
      at: NOW_MS - MINUTE_MS,
    })

    const payload = {
      solarSystemId: MJ_5F9.id,
      solarSystemName: MJ_5F9.name,
      status: 'clear' as const,
      hostileCount: null,
      pilots: [],
      ships: [],
      channel: 'delve.intel',
      at: NOW_MS - 3 * MINUTE_MS,
    }

    expect(fromRelayPayload(payload)).toEqual({
      system: { id: MJ_5F9.id, name: MJ_5F9.name },
      status: 'clear',
      hostileCount: null,
      pilots: [],
      ships: [],
      pilotShips: [],
      text: '',
      channel: 'delve.intel',
      reporter: '',
      at: NOW_MS - 3 * MINUTE_MS,
      source: 'relay',
    })
  })
})

describe('intel relay lifetime', () => {
  it('is thirty minutes and a report expires only once it is older than that', () => {
    expect(RELAYED_REPORT_LIFETIME_MS).toBe(30 * MINUTE_MS)

    expect(isExpired({ at: NOW_MS - RELAYED_REPORT_LIFETIME_MS + 1 }, NOW_MS)).toBe(false)
    expect(isExpired({ at: NOW_MS - RELAYED_REPORT_LIFETIME_MS }, NOW_MS)).toBe(false)
    expect(isExpired({ at: NOW_MS - RELAYED_REPORT_LIFETIME_MS - 1 }, NOW_MS)).toBe(true)
    expect(isExpired({ at: NOW_MS - 31 * MINUTE_MS }, NOW_MS)).toBe(true)
  })
})
