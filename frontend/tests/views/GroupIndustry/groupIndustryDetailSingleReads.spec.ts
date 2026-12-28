import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import ContributeModal from '@/components/group-industry/ContributeModal.vue'
import { apiRequest } from '@/services/api'
import type { TypeStationQuantities } from '@/stores/group-industry/types'
import { useSyncStore, type GroupProjectEvent } from '@/stores/sync'
import { projectTransportLegs, transportLeg } from '../../components/group-industry/companionFixtures'
import { stationQuantity, typeQuantities, STATION_A_ID, STATION_B_ID, TRITANIUM, ZYDRINE } from '../../components/group-industry/projectFlowFixtures'
import {
  callsTo,
  COCKPIT_PATH,
  cockpitOf,
  FLOW_PLAN_READS_PATH,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  PROJECT_PATH,
  route,
  sectionToggleSelector,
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

const INVENTION_PATH = `${PROJECT_PATH}/invention`
const VERIFICATION_PATH = `${PROJECT_PATH}/container-verification`
const BOM_PATH = `${PROJECT_PATH}/bom`
const HEADER_BUTTONS = '[data-testid="project-header"] button'
const START_LABEL = 'Start the project'
const START_CONFIRM_BUTTON = '[data-testid="start-confirm-button"]'

const TWO_STATIONS: TypeStationQuantities[] = [
  typeQuantities(TRITANIUM, [stationQuantity({ locationId: STATION_A_ID, stationName: 'Azbel', toBring: 0 })]),
  typeQuantities(ZYDRINE, [stationQuantity({ locationId: STATION_B_ID, stationName: 'Raitaru', toBring: 40 })]),
]

const syncEvent = ref<GroupProjectEvent | null>(null)

function inventionReads(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint.split('?')[0] === INVENTION_PATH).length
}

async function publish(action: string): Promise<void> {
  syncEvent.value = { action, data: null, timestamp: '2026-12-25T09:00:00+00:00' }
  await flushPromises()
}

function holdReadsOf(paths: string[]): () => void {
  const answerNormally = vi.mocked(apiRequest).getMockImplementation() as (endpoint: string, options?: RequestInit) => Promise<unknown>
  const releases: Array<() => void> = []
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string, options?: RequestInit) => {
    if (!paths.includes(endpoint) || options?.method !== undefined) return answerNormally(endpoint, options)
    await new Promise<void>(resolve => releases.push(resolve))
    return answerNormally(endpoint, options)
  }) as never)
  return () => releases.splice(0).forEach(release => release())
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

describe('project page reads each endpoint once per need', () => {
  it('reads the invention once when the page opens', async () => {
    await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
      cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    })

    expect(inventionReads()).toBe(1)
  })

  it('reads the invention once when the page opens on the invention tab', async () => {
    route.query = { tab: 'invention' }
    await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
      cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    })

    expect(inventionReads()).toBe(1)
  })

  it('reads the container verification only when the BOM section is opened', async () => {
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3, containerNames: ['NYX-731'] }),
      cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    })
    const atMount = callsTo(VERIFICATION_PATH)

    await wrapper.get(sectionToggleSelector('bom')).trigger('click')
    await flushPromises()

    expect({ atMount, afterOpening: callsTo(VERIFICATION_PATH) }).toEqual({ atMount: 0, afterOpening: 1 })
  })

  it('reads the container verification once at mount when the page opens on the BOM tab', async () => {
    route.query = { tab: 'bom' }
    await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3, containerNames: ['NYX-731'] }),
      cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    })

    expect(callsTo(VERIFICATION_PATH)).toBe(1)
  })

  it('reads the cockpit and the transport legs once after the mount when the status changes and its event arrives before the cockpit answers', async () => {
    const wrapper = await mountCockpitDetail({
      project: nyxProject('draft', 'owner', { private: true, membersCount: 3 }),
      cockpit: cockpitOf('draft', nextAction({ code: 'start_project', targetStatus: 'in_progress' })),
      stationQuantities: TWO_STATIONS,
      transportLegs: projectTransportLegs({ legs: [transportLeg()] }),
    })
    const atMount = { cockpit: callsTo(COCKPIT_PATH), planReads: callsTo(FLOW_PLAN_READS_PATH) }
    const release = holdReadsOf([COCKPIT_PATH])

    await wrapper.findAll(HEADER_BUTTONS).find(button => button.text() === START_LABEL)?.trigger('click')
    await flushPromises()
    await wrapper.get(START_CONFIRM_BUTTON).trigger('click')
    await flushPromises()
    await publish('status_changed')
    release()
    await flushPromises()

    expect({ cockpit: callsTo(COCKPIT_PATH) - atMount.cockpit, planReads: callsTo(FLOW_PLAN_READS_PATH) - atMount.planReads, separateLegs: callsTo(TRANSPORT_LEGS_PATH) }).toEqual({ cockpit: 1, planReads: 1, separateLegs: 0 })
  })

  it('reads the project, the BOM and the cockpit once after the mount when a contribution is submitted and its event arrives during the reads', async () => {
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3 }),
      cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })),
    })
    const atMount = { project: callsTo(PROJECT_PATH), bom: callsTo(BOM_PATH), cockpit: callsTo(COCKPIT_PATH) }
    const release = holdReadsOf([PROJECT_PATH, BOM_PATH, COCKPIT_PATH])

    wrapper.findComponent(ContributeModal).vm.$emit('submitted')
    await flushPromises()
    await publish('contribution_submitted')
    release()
    await flushPromises()

    expect({
      project: callsTo(PROJECT_PATH) - atMount.project,
      bom: callsTo(BOM_PATH) - atMount.bom,
      cockpit: callsTo(COCKPIT_PATH) - atMount.cockpit,
    }).toEqual({ project: 1, bom: 1, cockpit: 1 })
  })
})
