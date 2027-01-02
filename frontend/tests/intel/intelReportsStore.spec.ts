import { createPinia, setActivePinia } from 'pinia'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { useIntelReportsStore } from '@/stores/intelReports'
import { K7_MDS, MJ_5F9 } from './chatLogFixtures'
import { MINUTE_MS, NOW_MS } from './intelFixtures'

function reportAt(system: ChannelReport['system'], at: number): ChannelReport {
  return {
    system,
    status: 'hostile',
    hostileCount: 1,
    pilots: [],
    ships: [],
    pilotShips: [],
    text: `${system.name} ${at}`,
    channel: 'aldarin.intel',
    reporter: 'Dras Okoye',
    at,
  }
}

const BASE_TIME = Date.UTC(2026, 11, 23, 21, 0, 0)
const MAX_REPORTS = 500

describe('intel reports store', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
  })

  it('keeps the most recent reports first and caps them at 500', () => {
    const store = useIntelReportsStore()

    store.addReports([reportAt(K7_MDS, BASE_TIME)])
    store.addReports([reportAt(MJ_5F9, BASE_TIME + 1000), reportAt(K7_MDS, BASE_TIME + 2000)])

    expect(store.reports.map(report => report.at)).toEqual([BASE_TIME + 2000, BASE_TIME + 1000, BASE_TIME])

    store.clear()
    store.addReports(Array.from({ length: MAX_REPORTS + 1 }, (_, index) => reportAt(K7_MDS, BASE_TIME + index * 1000)))

    expect(store.reports).toHaveLength(MAX_REPORTS)
    expect(store.reports[0].at).toBe(BASE_TIME + MAX_REPORTS * 1000)
    expect(store.reports[MAX_REPORTS - 1].at).toBe(BASE_TIME + 1000)
  })

  it('returns the most recent report of a system and empties on clear', () => {
    const store = useIntelReportsStore()
    store.addReports([
      reportAt(K7_MDS, BASE_TIME),
      reportAt(MJ_5F9, BASE_TIME + 1000),
      reportAt(K7_MDS, BASE_TIME + 2000),
    ])

    expect(store.latestForSystem(K7_MDS.id)?.at).toBe(BASE_TIME + 2000)
    expect(store.latestForSystem(MJ_5F9.id)?.at).toBe(BASE_TIME + 1000)
    expect(store.latestForSystem(99999)).toBeNull()

    store.clear()

    expect(store.reports).toEqual([])
    expect(store.latestForSystem(K7_MDS.id)).toBeNull()
  })

  it('marks a report as local unless relayed and drops a report whose key is already present, so a relayed copy never replaces a local one', () => {
    const store = useIntelReportsStore()
    const local = { ...reportAt(K7_MDS, BASE_TIME), pilots: ['Dras Okoye', 'Ilsa Verhoeven'], hostileCount: 2 }
    const relayedCopy = { ...local, pilots: ['Ilsa Verhoeven', 'Dras Okoye'], text: '', reporter: '' }
    const relayedElsewhere = { ...reportAt(MJ_5F9, BASE_TIME + 1000), text: '', reporter: '' }

    store.addReports([local])
    store.addReports([relayedCopy], 'relay')
    store.addReports([relayedElsewhere], 'relay')
    store.addReports([{ ...relayedElsewhere }], 'relay')

    expect(store.reports.map(report => [report.system.id, report.source, report.reporter])).toEqual([
      [MJ_5F9.id, 'relay', ''],
      [K7_MDS.id, 'local', 'Dras Okoye'],
    ])
  })

  it('prunes only the relayed reports older than the relay lifetime and keeps the local ones', () => {
    const store = useIntelReportsStore()
    store.addReports([reportAt(K7_MDS, NOW_MS - 45 * MINUTE_MS)])
    store.addReports([reportAt(MJ_5F9, NOW_MS - 31 * MINUTE_MS)], 'relay')
    store.addReports([reportAt(K7_MDS, NOW_MS - 29 * MINUTE_MS)], 'relay')

    store.pruneExpiredRelayed(NOW_MS)

    expect(store.reports.map(report => [report.at, report.source])).toEqual([
      [NOW_MS - 29 * MINUTE_MS, 'relay'],
      [NOW_MS - 45 * MINUTE_MS, 'local'],
    ])
  })
})
