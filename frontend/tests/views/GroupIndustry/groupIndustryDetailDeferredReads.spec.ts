import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import type { TypeStationQuantities } from '@/stores/group-industry/types'
import { useSyncStore, type GroupProjectEvent } from '@/stores/sync'
import { projectTransportLegs, transportLeg } from '../../components/group-industry/companionFixtures'
import { stationQuantity, typeQuantities, STATION_A_ID, STATION_B_ID, TRITANIUM, ZYDRINE } from '../../components/group-industry/projectFlowFixtures'
import {
  callsTo,
  COCKPIT_PATH,
  cockpitOf,
  DISTRIBUTION_PATH,
  FLOW_PLAN_READS_PATH,
  mountCockpitDetail,
  nyxProject,
  PLACE_ACTIONS_PATH,
  PROJECT_ID,
  PROJECT_PATH,
  route,
  SALES_PATH,
  SELL_FORECAST_PATH,
  STATION_QUANTITIES_PATH,
  TRANSPORT_LEGS_PATH,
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

const BOM_PATH = `${PROJECT_PATH}/bom`
const OVERVIEW_PATHS = [PROJECT_PATH, COCKPIT_PATH]
const SECONDARY_PATHS = [STATION_QUANTITIES_PATH, PLACE_ACTIONS_PATH, SALES_PATH, DISTRIBUTION_PATH, TRANSPORT_LEGS_PATH, SELL_FORECAST_PATH, FLOW_PLAN_READS_PATH]

const TWO_STATIONS: TypeStationQuantities[] = [
  typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel', toBring: 0 })]),
  typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_B_ID, stationName: 'Raitaru', toBring: 40 })]),
]

const syncEvent = ref<GroupProjectEvent | null>(null)
let releaseHeldReads: () => void = () => undefined

function holdReadsOf(paths: string[]): void {
  const answerNormally = vi.mocked(apiRequest).getMockImplementation() as (endpoint: string, options?: RequestInit) => Promise<unknown>
  const releases: Array<() => void> = []
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string, options?: RequestInit) => {
    if (!paths.includes(endpoint) || options?.method !== undefined) return answerNormally(endpoint, options)
    await new Promise<void>(resolve => releases.push(resolve))
    return answerNormally(endpoint, options)
  }) as never)
  releaseHeldReads = () => releases.splice(0).forEach(release => release())
}

function callsOf(paths: string[]): Record<string, number> {
  return Object.fromEntries(paths.map(path => [path.replace(`${PROJECT_PATH}/`, ''), callsTo(path)]))
}

function mountInProgressProject(heldPaths: string[] = [], overrides: { cockpitFailure?: string } = {}) {
  return mountCockpitDetail({
    project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
    cockpit: cockpitOf('in_progress'),
    stationQuantities: TWO_STATIONS,
    transportLegs: projectTransportLegs({ legs: [transportLeg()] }),
    ...overrides,
  }, 'en', () => holdReadsOf(heldPaths))
}

async function publish(action: string): Promise<void> {
  syncEvent.value = { action, data: null, timestamp: '2026-12-26T09:00:00+00:00' }
  await flushPromises()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  route.query = {}
  route.params = { id: PROJECT_ID }
  syncEvent.value = null
  releaseHeldReads = () => undefined
  window.HTMLElement.prototype.scrollIntoView = vi.fn()
  vi.spyOn(useSyncStore(), 'getGroupProjectEvent').mockImplementation(() => syncEvent.value)
  useSyncStore().isConnected = true
  vi.mocked(apiRequest).mockReset()
})

describe('project page reads the secondary data once the project is read', () => {
  it('starts no secondary read while the project is still being read', async () => {
    await mountInProgressProject([PROJECT_PATH])

    expect(callsOf(SECONDARY_PATHS)).toEqual({
      'station-quantities': 0,
      'place-actions': 0,
      sales: 0,
      distribution: 0,
      'transport-legs': 0,
      'sell-forecast': 0,
      'plan-reads?parts=stationQuantities,transportLegs': 0,
    })
  })

  it('starts every secondary read once while the cockpit and the BOM are still being read', async () => {
    await mountInProgressProject([COCKPIT_PATH, BOM_PATH])

    expect(callsOf(SECONDARY_PATHS)).toEqual({
      'station-quantities': 0,
      'place-actions': 1,
      sales: 1,
      distribution: 1,
      'transport-legs': 0,
      'sell-forecast': 1,
      'plan-reads?parts=stationQuantities,transportLegs': 1,
    })
  })

  it('does not read the secondary endpoints a second time when the cockpit and the BOM answer', async () => {
    await mountInProgressProject([COCKPIT_PATH, BOM_PATH])

    releaseHeldReads()
    await flushPromises()

    expect(callsOf(SECONDARY_PATHS)).toEqual({
      'station-quantities': 0,
      'place-actions': 1,
      sales: 1,
      distribution: 1,
      'transport-legs': 0,
      'sell-forecast': 1,
      'plan-reads?parts=stationQuantities,transportLegs': 1,
    })
  })

  it('reads each secondary endpoint once after the overview is read', async () => {
    await mountInProgressProject(OVERVIEW_PATHS)

    releaseHeldReads()
    await flushPromises()

    expect(callsOf(SECONDARY_PATHS)).toEqual({
      'station-quantities': 0,
      'place-actions': 1,
      sales: 1,
      distribution: 1,
      'transport-legs': 0,
      'sell-forecast': 1,
      'plan-reads?parts=stationQuantities,transportLegs': 1,
    })
  })

  it('reads each secondary endpoint once when the page opens without any held read', async () => {
    await mountInProgressProject()

    expect(callsOf(SECONDARY_PATHS)).toEqual({
      'station-quantities': 0,
      'place-actions': 1,
      sales: 1,
      distribution: 1,
      'transport-legs': 0,
      'sell-forecast': 1,
      'plan-reads?parts=stationQuantities,transportLegs': 1,
    })
  })

  it('still reads the secondary endpoints when the cockpit read fails', async () => {
    await mountInProgressProject([], { cockpitFailure: 'cockpit unavailable' })

    expect(callsOf([FLOW_PLAN_READS_PATH, DISTRIBUTION_PATH])).toEqual({ 'plan-reads?parts=stationQuantities,transportLegs': 1, distribution: 1 })
  })

  it('reads the finances of a page opened on the finances section before the overview, and once only', async () => {
    route.query = { tab: 'distribution' }
    await mountInProgressProject(OVERVIEW_PATHS)
    const beforeOverview = callsOf([DISTRIBUTION_PATH, SALES_PATH])

    releaseHeldReads()
    await flushPromises()

    expect({ beforeOverview, total: callsOf([DISTRIBUTION_PATH, SALES_PATH]) }).toEqual({
      beforeOverview: { distribution: 1, sales: 1 },
      total: { distribution: 1, sales: 1 },
    })
  })

  it('does not read the flow when a project event arrives before the overview is read, then reads it once after', async () => {
    await mountInProgressProject(OVERVIEW_PATHS)

    await publish('status_changed')
    const beforeOverview = callsOf([STATION_QUANTITIES_PATH, TRANSPORT_LEGS_PATH, FLOW_PLAN_READS_PATH])
    releaseHeldReads()
    await flushPromises()

    expect({ beforeOverview, total: callsOf([STATION_QUANTITIES_PATH, TRANSPORT_LEGS_PATH, FLOW_PLAN_READS_PATH]) }).toEqual({
      beforeOverview: { 'station-quantities': 0, 'transport-legs': 0, 'plan-reads?parts=stationQuantities,transportLegs': 0 },
      total: { 'station-quantities': 0, 'transport-legs': 0, 'plan-reads?parts=stationQuantities,transportLegs': 1 },
    })
  })

  it('reads the flow again after an event once the page is loaded', async () => {
    const wrapper = await mountInProgressProject()
    const atMount = callsOf([FLOW_PLAN_READS_PATH, PLACE_ACTIONS_PATH, DISTRIBUTION_PATH])

    await publish('status_changed')

    const afterEvent = callsOf([FLOW_PLAN_READS_PATH, PLACE_ACTIONS_PATH, DISTRIBUTION_PATH])
    expect(wrapper.exists()).toBe(true)
    expect(afterEvent).toEqual({
      'plan-reads?parts=stationQuantities,transportLegs': atMount['plan-reads?parts=stationQuantities,transportLegs'] + 1,
      'place-actions': atMount['place-actions'] + 1,
      distribution: atMount.distribution + 1,
    })
  })

  it('sends no read to an undefined project when the page is left before the project read settles', async () => {
    const wrapper = await mountInProgressProject([PROJECT_PATH])

    wrapper.unmount()
    route.params = {}
    releaseHeldReads()
    await flushPromises()

    const requested = vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint)
    expect({ onUndefinedProject: requested.filter(endpoint => endpoint.includes('undefined')), secondary: callsOf(SECONDARY_PATHS) }).toEqual({
      onUndefinedProject: [],
      secondary: {
        'station-quantities': 0,
        'place-actions': 0,
        sales: 0,
        distribution: 0,
        'transport-legs': 0,
        'sell-forecast': 0,
        'plan-reads?parts=stationQuantities,transportLegs': 0,
      },
    })
  })

  it('sends no journal read to an undefined project when the page is left while the overview is read', async () => {
    route.query = { tab: 'journal' }
    const wrapper = await mountInProgressProject(OVERVIEW_PATHS)

    wrapper.unmount()
    route.params = {}
    releaseHeldReads()
    await flushPromises()

    expect(vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint).filter(endpoint => endpoint.includes('undefined'))).toEqual([])
  })
})
