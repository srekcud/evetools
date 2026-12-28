import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { TypeStationQuantities } from '@/stores/group-industry/types'
import { useSyncStore, type GroupProjectEvent } from '@/stores/sync'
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

const STOCK_READS = { 'plan-reads?parts=stationQuantities,transportLegs': 1, 'place-actions': 1 }
const DISTRIBUTION_READS = { distribution: 1, 'sell-forecast': 1 }

const syncEvent = ref<GroupProjectEvent | null>(null)

function readsSince(callCount: number): Record<string, number> {
  const reads: Record<string, number> = {}
  for (const [endpoint] of vi.mocked(apiRequest).mock.calls.slice(callCount)) {
    const key = endpoint === PROJECT_PATH ? 'project' : endpoint.replace(`${PROJECT_PATH}/`, '')
    reads[key] = (reads[key] ?? 0) + 1
  }
  return reads
}

async function readsAfterEvent(actions: string[]): Promise<Record<string, number>> {
  await mountCockpitDetail({
    project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
    cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    stationQuantities: TWO_STATIONS,
    transportLegs: projectTransportLegs({ legs: [transportLeg()] }),
  })
  const callCount = vi.mocked(apiRequest).mock.calls.length
  for (const action of actions) {
    syncEvent.value = { action, data: null, timestamp: '2026-12-26T09:00:00+00:00' }
    await flushPromises()
  }
  return readsSince(callCount)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  route.query = {}
  syncEvent.value = null
  window.HTMLElement.prototype.scrollIntoView = vi.fn()
  vi.spyOn(useSyncStore(), 'getGroupProjectEvent').mockImplementation(() => syncEvent.value)
  useSyncStore().isConnected = true
  vi.mocked(apiRequest).mockReset()
})

describe('reads launched by a project event on a loaded page', () => {
  it.each([
    ['sale_recorded', { cockpit: 1, sales: 1, ...DISTRIBUTION_READS }],
    ['sale_deleted', { cockpit: 1, sales: 1, ...DISTRIBUTION_READS }],
    ['fees_updated', { project: 1, cockpit: 1, ...DISTRIBUTION_READS }],
    ['member_joined', { project: 1, members: 1 }],
    ['transfer_received', {}],
    ['station_transfer_changed', { project: 1, bom: 1, cockpit: 1, ...STOCK_READS }],
    ['jobs_finished', { project: 1, bom: 1, cockpit: 1, ...STOCK_READS, ...DISTRIBUTION_READS }],
    ['contribution_approved', { project: 1, bom: 1, cockpit: 1, ...STOCK_READS, ...DISTRIBUTION_READS }],
    ['status_changed', { project: 1, bom: 1, cockpit: 1, ...STOCK_READS, sales: 1, ...DISTRIBUTION_READS }],
  ] as Array<[string, Record<string, number>]>)('reads exactly these endpoints on %s', async (action, expected) => {
    expect(await readsAfterEvent([action])).toEqual(expected)
  })

  it('reads an endpoint once when two coalesced events both concern it', async () => {
    expect(await readsAfterEvent(['sale_recorded', 'sale_updated'])).toEqual({ cockpit: 1, sales: 1, ...DISTRIBUTION_READS })
  })
})
