import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import { GROUP_PROJECT_EVENT_COALESCE_MS } from '@/composables/useCoalescedGroupProjectEvents'
import { apiRequest } from '@/services/api'
import type { GroupProjectStatus, TypeStationQuantities } from '@/stores/group-industry/types'
import { useSyncStore, type GroupProjectEvent } from '@/stores/sync'
import { projectTransportLegs, transportLeg } from '../../components/group-industry/companionFixtures'
import { stationQuantity, typeQuantities, STATION_A_ID, STATION_B_ID, TRITANIUM, ZYDRINE } from '../../components/group-industry/projectFlowFixtures'
import {
  callsTo,
  cockpitOf,
  FLOW_PLAN_READS_PATH,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  route,
  STATION_QUANTITIES_PATH,
  TRANSPORT_LEGS_PATH,
} from './projectCockpitFixtures'
import { transportCollapsedStorageKey } from '@/views/GroupIndustry/transportCollapse'

const { replace } = vi.hoisted(() => ({ replace: vi.fn() }))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SECTION = '[data-testid="project-section-transport"]'
const TOGGLE = '[data-testid="project-section-toggle-transport"]'
const LEG = '[data-testid="transport-leg"]'
const FLOW_TOGGLE = '[data-testid="flow-section-toggle"]'

const TWO_STATIONS: TypeStationQuantities[] = [
  typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel', toBring: 0 })]),
  typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_B_ID, stationName: 'Raitaru', toBring: 40 })]),
]
const ONE_STATION: TypeStationQuantities[] = [
  typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_B_ID, stationName: 'Raitaru', toBring: 40 })]),
]

const syncEvent = ref<GroupProjectEvent | null>(null)

async function mountProject(status: GroupProjectStatus, stationQuantities: TypeStationQuantities[]): Promise<VueWrapper> {
  route.query = {}
  return mountCockpitDetail({
    project: nyxProject(status, 'owner', { membersCount: 3 }),
    cockpit: cockpitOf(status, nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    stationQuantities,
    transportLegs: projectTransportLegs({ legs: [transportLeg()] }),
  })
}

function flowReads(): Record<string, number> {
  return { grouped: callsTo(FLOW_PLAN_READS_PATH), quantities: callsTo(STATION_QUANTITIES_PATH), legs: callsTo(TRANSPORT_LEGS_PATH) }
}

function holdGroupedReads(): Array<(answer: unknown) => void> {
  const answerNormally = vi.mocked(apiRequest).getMockImplementation() as (endpoint: string, options?: RequestInit) => Promise<unknown>
  const pending: Array<(answer: unknown) => void> = []
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string, options?: RequestInit) => {
    if (endpoint !== FLOW_PLAN_READS_PATH) return answerNormally(endpoint, options)
    return new Promise(resolve => pending.push(resolve))
  }) as never)
  return pending
}

function groupedAnswer(legs: ReturnType<typeof transportLeg>[]): unknown {
  return { id: 'project-nyx-batch', workStations: null, sourcingDecisions: null, stationQuantities: TWO_STATIONS, transportLegs: projectTransportLegs({ legs }), errors: {} }
}

async function publish(action: string): Promise<void> {
  syncEvent.value = { action, data: null, timestamp: '2026-11-29T09:00:00+00:00' }
  await flushPromises()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  localStorage.clear()
  setActivePinia(createPinia())
  route.query = {}
  syncEvent.value = null
  replace.mockReset()
  window.HTMLElement.prototype.scrollIntoView = vi.fn()
  vi.spyOn(useSyncStore(), 'getGroupProjectEvent').mockImplementation(() => syncEvent.value)
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('transport section on the project page', () => {
  it('shows the legs of a project on two stations while it is executed, reading them once', async () => {
    const wrapper = await mountProject('in_progress', TWO_STATIONS)

    expect({ section: wrapper.find(SECTION).exists(), legs: wrapper.findAll(LEG).length, reads: flowReads() }).toEqual({ section: true, legs: 1, reads: { grouped: 1, quantities: 0, legs: 0 } })
  })

  it('shows it while the project is prepared too', async () => {
    const wrapper = await mountProject('draft', TWO_STATIONS)

    expect({ section: wrapper.find(SECTION).exists(), reads: flowReads() }).toEqual({ section: true, reads: { grouped: 1, quantities: 0, legs: 0 } })
  })

  it('neither reads the legs apart nor shows them for a project on one station', async () => {
    const wrapper = await mountProject('in_progress', ONE_STATION)

    expect({ section: wrapper.find(SECTION).exists(), reads: flowReads() }).toEqual({ section: false, reads: { grouped: 1, quantities: 0, legs: 0 } })
  })

  it('neither reads nor shows the legs once the project is selling', async () => {
    const wrapper = await mountProject('selling', TWO_STATIONS)

    expect({ section: wrapper.find(SECTION).exists(), reads: flowReads() }).toEqual({ section: false, reads: { grouped: 0, quantities: 1, legs: 0 } })
  })

  it('reads the legs again at the project events, like the flow', async () => {
    await mountProject('in_progress', TWO_STATIONS)
    const atMount = callsTo(FLOW_PLAN_READS_PATH)

    await publish('contribution_submitted')
    await vi.advanceTimersByTimeAsync(GROUP_PROJECT_EVENT_COALESCE_MS)
    await flushPromises()

    expect(callsTo(FLOW_PLAN_READS_PATH)).toBeGreaterThan(atMount)
  })

  it('places the section below the flow block and remembers its collapse per project', async () => {
    const first = await mountProject('in_progress', TWO_STATIONS)
    const html = first.html()
    const order = ['data-testid="flow-section-toggle"', 'data-testid="project-section-toggle-transport"'].map(marker => html.indexOf(marker))

    await first.get(TOGGLE).trigger('click')
    await flushPromises()
    const stored = localStorage.getItem(transportCollapsedStorageKey('project-nyx-batch'))
    const afterCollapse = first.findAll(LEG).length
    first.unmount()
    const second = await mountProject('in_progress', TWO_STATIONS)

    expect(order[0]).toBeGreaterThan(-1)
    expect(order[0]).toBeLessThan(order[1])
    expect({ stored, afterCollapse, reopened: second.findAll(LEG).length }).toEqual({ stored: 'closed', afterCollapse: 0, reopened: 0 })
  })

  it('hides the section and shows the quantities error when the grouped read fails, and keeps the flow', async () => {
    route.query = {}
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
      cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
      stationQuantities: TWO_STATIONS,
      transportLegs: new Error('Server error'),
    })

    const quantitiesError = wrapper.find('[data-testid="flow-quantities-error"]')
    expect({
      section: wrapper.find(SECTION).exists(),
      quantitiesError: quantitiesError.exists() ? quantitiesError.text() : null,
      flow: wrapper.find(FLOW_TOGGLE).exists(),
    }).toEqual({ section: false, quantitiesError: expect.stringContaining('Server error'), flow: true })
  })

  it('ignores a grouped read answering after a more recent one', async () => {
    route.query = {}
    let pending: Array<(answer: unknown) => void> = []
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
      cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    }, 'en', () => {
      pending = holdGroupedReads()
    })

    await publish('station_transfer_changed')
    expect(pending).toHaveLength(2)
    pending[1](groupedAnswer([transportLeg()]))
    await flushPromises()
    pending[0](groupedAnswer([]))
    await flushPromises()

    expect(wrapper.findAll(LEG)).toHaveLength(1)
  })
})
