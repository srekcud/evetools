import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { BomItem, ContainerVerification, ProjectCockpit } from '@/stores/group-industry/types'
import { useSyncStore, type GroupProjectEvent } from '@/stores/sync'
import { deferred, type Deferred } from '../../deferred'
import {
  bomLine,
  callsTo,
  COCKPIT_PATH,
  cockpitOf,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  PROJECT_ID,
  PROJECT_PATH,
  route,
  sectionToggleSelector,
  answerApi,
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

const OTHER_PROJECT_ID = 'project-other'
const BOM_PATH = `${PROJECT_PATH}/bom`
const VERIFICATION_PATH = `${PROJECT_PATH}/container-verification`
const OTHER_VERIFICATION_PATH = `/industry/projects/${OTHER_PROJECT_ID}/container-verification`
const BOM_TOGGLE = sectionToggleSelector('bom')
const START_PROJECT_BUTTONS = '[data-testid="project-header"] button'
const START_LABEL = 'Start the project'
const START_CONFIRM_BUTTON = '[data-testid="start-confirm-button"]'

const syncEvent = ref<GroupProjectEvent | null>(null)

const TRITANIUM_VERIFICATION: ContainerVerification = {
  bomItemId: 'bom-tritanium',
  typeId: 34,
  typeName: 'Tritanium',
  requiredQuantity: 12_000,
  containerQuantity: 7_000,
  consumedQuantity: 0,
  status: 'partial',
  unknownReason: null,
  assetsSyncedAt: null,
  missingContainerNames: [],
  unknownLineNames: [],
}

const ZYDRINE_VERIFICATION: ContainerVerification = {
  bomItemId: 'bom-zydrine',
  typeId: 39,
  typeName: 'Zydrine',
  requiredQuantity: 800,
  containerQuantity: 300,
  consumedQuantity: 0,
  status: 'partial',
  unknownReason: null,
  assetsSyncedAt: null,
  missingContainerNames: [],
  unknownLineNames: [],
}

function launchCockpit(quantity: number): ProjectCockpit {
  return cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity }))
}

function pyeriteBom(remainingQuantity: number): BomItem[] {
  return [bomLine({ id: 'line-pyerite', typeId: 35, typeName: 'Pyerite', requiredQuantity: 2_500, remainingQuantity })]
}

function heldAnswer<T>(pending: Deferred<T>): T {
  return pending.promise as unknown as T
}

async function publish(action: string): Promise<void> {
  syncEvent.value = { action, data: null, timestamp: '2026-12-25T09:00:00+00:00' }
  await flushPromises()
}

function answerVerificationsOfBothProjects(): void {
  const answerNormally = vi.mocked(apiRequest).getMockImplementation() as (endpoint: string, options?: RequestInit) => Promise<unknown>
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string, options?: RequestInit) => {
    if (endpoint === VERIFICATION_PATH) return [TRITANIUM_VERIFICATION]
    if (endpoint === OTHER_VERIFICATION_PATH) return [ZYDRINE_VERIFICATION]
    return answerNormally(endpoint, options)
  }) as never)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  route.query = {}
  route.params = { id: PROJECT_ID }
  syncEvent.value = null
  window.HTMLElement.prototype.scrollIntoView = vi.fn()
  vi.spyOn(useSyncStore(), 'getGroupProjectEvent').mockImplementation(() => syncEvent.value)
  useSyncStore().isConnected = true
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  route.params = { id: PROJECT_ID }
})

describe('project page never keeps a read older than a Mercure event', () => {
  it('ends on the cockpit read after the event when a contribution_approved event arrives while the mount read of the cockpit is in flight', async () => {
    const firstCockpit = deferred<ProjectCockpit>()
    const project = nyxProject('in_progress', 'owner', { membersCount: 3 })
    await mountCockpitDetail({ project, cockpit: heldAnswer(firstCockpit) })

    await publish('contribution_approved')
    answerApi({ project, cockpit: launchCockpit(0) })
    firstCockpit.resolve(launchCockpit(3))
    await flushPromises()

    expect({ quantity: useGroupProjectStore().cockpit?.nextAction.quantity, withinTwoRequests: callsTo(COCKPIT_PATH) <= 2 }).toEqual({ quantity: 0, withinTwoRequests: true })
  })

  it('ends on the BOM read after the event when a contribution_approved event arrives while the mount read of the BOM is in flight', async () => {
    const firstBom = deferred<BomItem[]>()
    const project = nyxProject('in_progress', 'owner', { membersCount: 3 })
    const cockpit = launchCockpit(3)
    await mountCockpitDetail({ project, cockpit, bom: heldAnswer(firstBom) })

    await publish('contribution_approved')
    answerApi({ project, cockpit, bom: pyeriteBom(0) })
    firstBom.resolve(pyeriteBom(2_500))
    await flushPromises()

    expect({ remaining: useGroupProjectStore().bomItems.map(line => line.remainingQuantity), withinTwoRequests: callsTo(BOM_PATH) <= 2 }).toEqual({ remaining: [0], withinTwoRequests: true })
  })
})

describe('project page reads the cockpit itself when the Mercure stream is not connected', () => {
  it('reads the cockpit once after the mount when the status is advanced and no event arrives', async () => {
    useSyncStore().isConnected = false
    const wrapper = await mountCockpitDetail({
      project: nyxProject('draft', 'owner', { private: true, membersCount: 3 }),
      cockpit: cockpitOf('draft', nextAction({ code: 'start_project', targetStatus: 'in_progress' })),
    })
    const atMount = callsTo(COCKPIT_PATH)

    await wrapper.findAll(START_PROJECT_BUTTONS).find(button => button.text() === START_LABEL)?.trigger('click')
    await flushPromises()
    await wrapper.get(START_CONFIRM_BUTTON).trigger('click')
    await flushPromises()

    expect(callsTo(COCKPIT_PATH) - atMount).toBe(1)
  })
})

describe('project page switching from one project to another without unmounting', () => {
  it('reads the container verification again for the second project and shows its result instead of the first one', async () => {
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3, containerNames: ['NYX-731'] }),
      cockpit: launchCockpit(3),
    })
    answerVerificationsOfBothProjects()

    await wrapper.get(BOM_TOGGLE).trigger('click')
    await flushPromises()
    route.params = { id: OTHER_PROJECT_ID }
    await flushPromises()
    await wrapper.get(BOM_TOGGLE).trigger('click')
    await flushPromises()
    await wrapper.get(BOM_TOGGLE).trigger('click')
    await flushPromises()

    expect({
      first: callsTo(VERIFICATION_PATH),
      second: callsTo(OTHER_VERIFICATION_PATH),
      shown: useGroupProjectStore().containerVerification,
    }).toEqual({ first: 1, second: 1, shown: [ZYDRINE_VERIFICATION] })
  })
})

describe('container verification is read only when it is needed', () => {
  it('reads nothing on the BOM tab of a project without container', async () => {
    route.query = { tab: 'bom' }
    await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3, containerNames: [] }),
      cockpit: launchCockpit(3),
    })

    expect(callsTo(VERIFICATION_PATH)).toBe(0)
  })

  it('reads the container verification once when the BOM section is opened, closed and opened again', async () => {
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress', 'owner', { membersCount: 3, containerNames: ['NYX-731'] }),
      cockpit: launchCockpit(3),
    })

    await wrapper.get(BOM_TOGGLE).trigger('click')
    await flushPromises()
    await wrapper.get(BOM_TOGGLE).trigger('click')
    await flushPromises()
    await wrapper.get(BOM_TOGGLE).trigger('click')
    await flushPromises()

    expect(callsTo(VERIFICATION_PATH)).toBe(1)
  })
})
