import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useIntelCompanionPilots } from '@/composables/useIntelCompanionPilots'
import { apiRequest } from '@/services/api'
import { K7_MDS } from '../intel/chatLogFixtures'
import { NOW_MS, MINUTE_MS, reportOf } from '../intel/intelFixtures'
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
