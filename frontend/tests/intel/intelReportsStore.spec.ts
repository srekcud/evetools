import { createPinia, setActivePinia } from 'pinia'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import { useIntelReportsStore } from '@/stores/intelReports'
import { K7_MDS, MJ_5F9 } from './chatLogFixtures'

function reportAt(system: ChannelReport['system'], at: number): ChannelReport {
  return {
    system,
    status: 'hostile',
    hostileCount: 1,
    pilots: [],
    ships: [],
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
})
