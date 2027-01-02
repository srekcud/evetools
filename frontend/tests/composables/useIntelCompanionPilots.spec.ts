import { flushPromises } from '@vue/test-utils'
import { ref, type Ref } from 'vue'
import { useIntelCompanionPilots } from '@/composables/useIntelCompanionPilots'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { NearestThreat } from '@/intel/threats'
import { apiRequest } from '@/services/api'
import { K7_MDS, ZERO_P_F3K } from '../intel/chatLogFixtures'
import { HOUR_MS, NOW_MS, MINUTE_MS, reportOf } from '../intel/intelFixtures'
import { cardOf, summaryOf } from '../intel/pilotDangerFixtures'
import { mountComposable } from './mountComposable'

vi.mock('@/services/api', () => ({ apiRequest: vi.fn() }))

const PILOTS = [
  { name: 'Aria Voss', characterId: 9001, corporationId: 2001, corporationName: 'Hollow Order', allianceId: null, allianceName: null },
  { name: 'Brek Tarn', characterId: 9002, corporationId: 2001, corporationName: 'Hollow Order', allianceId: null, allianceName: null },
  { name: 'Cass Orin', characterId: 9003, corporationId: 2001, corporationName: 'Hollow Order', allianceId: null, allianceName: null },
]
const SCORES = new Map([[9001, 20], [9002, 90], [9003, 55]])

function answer(url: string): unknown {
  if (url.startsWith('/intel/pilots/resolve')) return { pilots: PILOTS }
  if (url.startsWith('/intel/pilots/danger')) {
    return { retryAfterSeconds: null, pilots: [...SCORES].map(([characterId, score]) => summaryOf(characterId, { score })) }
  }
  return cardOf(Number(url.split('characterId=')[1]))
}

async function setup() {
  vi.mocked(apiRequest).mockImplementation(async url => answer(String(url)) as never)
  const threat = ref({ report: reportOf(K7_MDS, 2 * MINUTE_MS, { pilots: PILOTS.map(pilot => pilot.name) }), jumps: 1, characterName: null })
  const { result } = mountComposable(() => useIntelCompanionPilots(threat, ref(NOW_MS)))
  await flushPromises()
  return result
}

describe('useIntelCompanionPilots navigation', () => {
  it('has no position while no card is open', async () => {
    const pilots = await setup()

    expect(pilots.position.value).toBeNull()
  })

  it('numbers the open card in the order of the list, the most dangerous pilot first', async () => {
    const pilots = await setup()

    pilots.select(9003)

    expect(pilots.position.value).toEqual({ index: 2, total: 3 })
  })

  it('opens the card of the next pilot in the order of the list and wraps around', async () => {
    const pilots = await setup()

    pilots.select(9002)
    pilots.selectNext()
    expect(pilots.selectedCharacterId.value).toBe(9003)
    pilots.selectNext()
    expect(pilots.selectedCharacterId.value).toBe(9001)
    pilots.selectNext()
    expect(pilots.selectedCharacterId.value).toBe(9002)
    await flushPromises()
    expect(pilots.selectedCard.value?.characterId).toBe(9002)
  })

  it('does nothing when no card is open', async () => {
    const pilots = await setup()

    pilots.selectNext()

    expect(pilots.selectedCharacterId.value).toBeNull()
  })
})

describe('useIntelCompanionPilots for the reported systems', () => {
  const REPORT_PILOTS = ['Aria Voss', 'Brek Tarn']

  async function setupReports(shown: Ref<ChannelReport[]> | null = null) {
    vi.mocked(apiRequest).mockImplementation(async url => answer(String(url)) as never)
    const threat = ref<NearestThreat | null>(null)
    const reports = shown ?? ref([reportOf(K7_MDS, 2 * MINUTE_MS, { pilots: REPORT_PILOTS }), reportOf(ZERO_P_F3K, 3 * MINUTE_MS, { pilots: ['Cass Orin'] })])
    const { result } = mountComposable(() => useIntelCompanionPilots(threat, ref(NOW_MS), reports))
    await flushPromises()
    return { pilots: result, reports }
  }

  it('reads the danger of the pilots named in the shown reports even without a threat', async () => {
    const { pilots, reports } = await setupReports()

    expect(pilots.dangerOfReport(reports.value[0])?.characterId).toBe(9002)
    expect(pilots.dangerOfReport(reports.value[0])?.danger?.score).toBe(90)
    expect(pilots.dangerOfReport(reports.value[1])?.characterId).toBe(9003)
  })

  it('loads nothing for the reports when none is shown', async () => {
    vi.mocked(apiRequest).mockClear()
    await setupReports(ref([]))

    expect(vi.mocked(apiRequest)).not.toHaveBeenCalled()
  })

  it('opens the card of a pilot of a shown report', async () => {
    const { pilots, reports } = await setupReports()

    pilots.select(9002, reports.value[0])
    await flushPromises()

    expect(pilots.selectedRow.value?.name).toBe('Brek Tarn')
    expect(pilots.selectedCard.value?.characterId).toBe(9002)
  })

  it('numbers the pilots of the chosen report, not those of the threat', async () => {
    const { pilots, reports } = await setupReports()

    pilots.select(9001, reports.value[0])

    expect(pilots.position.value).toEqual({ index: 2, total: 2 })
  })

  it('goes to the next pilot of the chosen report', async () => {
    const { pilots, reports } = await setupReports()

    pilots.select(9002, reports.value[0])
    pilots.selectNext()

    expect(pilots.selectedCharacterId.value).toBe(9001)
  })

  it('opens a report older than an hour', async () => {
    const old = ref([reportOf(K7_MDS, 3 * HOUR_MS, { pilots: ['Aria Voss'] })])
    const { pilots } = await setupReports(old)

    pilots.select(9001, old.value[0])

    expect(pilots.selectedRow.value?.name).toBe('Aria Voss')
  })

  it('forgets the chosen report when the card is closed', async () => {
    const { pilots, reports } = await setupReports()

    pilots.select(9002, reports.value[0])
    pilots.closeCard()

    expect(pilots.selectedRow.value).toBeNull()
    expect(pilots.selectedCharacterId.value).toBeNull()
  })

  it('keeps the top danger for the threat only', async () => {
    const { pilots } = await setupReports()

    expect(pilots.topDanger.value).toBeNull()
  })
})
