import { enableAutoUnmount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import type { GroupProjectStatus, TypeStationQuantities } from '@/stores/group-industry/types'
import { useSyncStore } from '@/stores/sync'
import { projectTransportLegs, transportLeg } from '../../components/group-industry/companionFixtures'
import { stationQuantity, typeQuantities, STATION_A_ID, STATION_B_ID, TRITANIUM, ZYDRINE } from '../../components/group-industry/projectFlowFixtures'
import {
  cockpitOf,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  PROJECT_PATH,
  route,
} from './projectCockpitFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const TWO_STATIONS: TypeStationQuantities[] = [
  typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel', toBring: 0 })]),
  typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_B_ID, stationName: 'Raitaru', toBring: 40 })]),
]

function readsOfThePageLoad(): Record<string, number> {
  const reads: Record<string, number> = {}
  for (const [endpoint, options] of vi.mocked(apiRequest).mock.calls) {
    const key = `${options?.method ?? 'GET'} ${endpoint === PROJECT_PATH ? 'project' : endpoint.replace(`${PROJECT_PATH}/`, '')}`
    reads[key] = (reads[key] ?? 0) + 1
  }
  return reads
}

async function loadPage(status: GroupProjectStatus, query: Record<string, string>): Promise<Record<string, number>> {
  route.query = query
  await mountCockpitDetail({
    project: nyxProject(status, 'owner', { membersCount: 3 }),
    cockpit: cockpitOf(status, nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    stationQuantities: TWO_STATIONS,
    transportLegs: projectTransportLegs({ legs: [transportLeg()] }),
  })
  return readsOfThePageLoad()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  window.HTMLElement.prototype.scrollIntoView = vi.fn()
  useSyncStore().isConnected = true
  vi.mocked(apiRequest).mockReset()
})

describe('reads of a project page load', () => {
  it('reads each endpoint once for a project in progress', async () => {
    expect(await loadPage('in_progress', {})).toEqual({
      'GET project': 1,
      'GET bom': 1,
      'GET cockpit': 1,
      'GET members': 1,
      'GET invention': 1,
      'GET station-quantities': 1,
      'GET place-actions': 1,
      'GET sales': 1,
      'GET distribution': 1,
      'GET transport-legs': 1,
      'GET sell-forecast': 1,
      'GET /industry/projects': 1,
      'GET /me/characters': 1,
    })
  })

  it.each([
    ['in_progress', { tab: 'distribution' }],
    ['selling', {}],
    ['draft', {}],
  ] as Array<[GroupProjectStatus, Record<string, string>]>)('reads no endpoint twice for a %s project opened with %j', async (status, query) => {
    const reads = await loadPage(status, query)

    expect(Object.entries(reads).filter(([, count]) => count > 1)).toEqual([])
  })
})
