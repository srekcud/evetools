import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useGroupInventionStore } from '@/stores/group-industry/invention'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupTransportLegsStore } from '@/stores/group-industry/transportLegs'
import type { ProjectCockpit } from '@/stores/group-industry/types'
import { projectTransportLegs, transportLeg } from '../components/group-industry/companionFixtures'
import { deferred } from '../deferred'
import { bomLine, cockpitOf, nextAction, nyxProject, NYX_INVENTION_PRODUCTS } from '../views/GroupIndustry/projectCockpitFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_A = 'project-nyx-batch'
const PROJECT_B = 'project-other'

function pathOf(projectId: string, suffix = ''): string {
  return `/industry/projects/${projectId}${suffix}`
}

function requestsTo(path: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === path).length
}

function cockpitOfProject(projectId: string, quantity: number): ProjectCockpit {
  return { ...cockpitOf('in_progress', nextAction({ code: 'source_material', quantity })), projectId }
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('group project store reads shared while they are in flight', () => {
  it('sends one cockpit request for two simultaneous reads of the same project and gives both the same cockpit', async () => {
    const answer = deferred<ProjectCockpit>()
    vi.mocked(apiRequest).mockImplementation((() => answer.promise) as never)
    const store = useGroupProjectStore()

    const first = store.fetchCockpit(PROJECT_A)
    const second = store.fetchCockpit(PROJECT_A)
    const nyxCockpit = cockpitOfProject(PROJECT_A, 40)
    answer.resolve(nyxCockpit)
    await Promise.all([first, second])

    expect({ requests: requestsTo(pathOf(PROJECT_A, '/cockpit')), cockpit: store.cockpit, cockpitError: store.cockpitError }).toEqual({
      requests: 1,
      cockpit: nyxCockpit,
      cockpitError: null,
    })
  })

  it('sends a new cockpit request once the previous read of the project is finished', async () => {
    vi.mocked(apiRequest).mockImplementation((async () => cockpitOfProject(PROJECT_A, 40)) as never)
    const store = useGroupProjectStore()

    await store.fetchCockpit(PROJECT_A)
    await store.fetchCockpit(PROJECT_A)

    expect(requestsTo(pathOf(PROJECT_A, '/cockpit'))).toBe(2)
  })

  it('sends one cockpit request per project when two projects are read at the same time', async () => {
    vi.mocked(apiRequest).mockImplementation((async (url: string) => cockpitOfProject(url === pathOf(PROJECT_A, '/cockpit') ? PROJECT_A : PROJECT_B, 40)) as never)
    const store = useGroupProjectStore()

    await Promise.all([store.fetchCockpit(PROJECT_A), store.fetchCockpit(PROJECT_B)])

    expect({ a: requestsTo(pathOf(PROJECT_A, '/cockpit')), b: requestsTo(pathOf(PROJECT_B, '/cockpit')) }).toEqual({ a: 1, b: 1 })
  })

  it('leaves no cockpit and the same error for two simultaneous reads that share a failed request', async () => {
    const store = useGroupProjectStore()
    vi.mocked(apiRequest).mockResolvedValueOnce(cockpitOfProject(PROJECT_A, 40) as never)
    await store.fetchCockpit(PROJECT_A)
    vi.mocked(apiRequest).mockClear()
    const answer = deferred<ProjectCockpit>()
    vi.mocked(apiRequest).mockImplementation((() => answer.promise) as never)

    const first = store.fetchCockpit(PROJECT_A)
    const second = store.fetchCockpit(PROJECT_A)
    answer.reject(new Error('Access denied'))
    await Promise.all([first, second])

    expect({ requests: requestsTo(pathOf(PROJECT_A, '/cockpit')), cockpit: store.cockpit, cockpitError: store.cockpitError }).toEqual({
      requests: 1,
      cockpit: null,
      cockpitError: 'Access denied',
    })
  })

  it('sends one project detail request for two simultaneous reads and gives both the same project', async () => {
    const answer = deferred<unknown>()
    vi.mocked(apiRequest).mockImplementation((() => answer.promise) as never)
    const store = useGroupProjectStore()

    const first = store.fetchProjectDetail(PROJECT_A)
    const second = store.fetchProjectDetail(PROJECT_A)
    const nyxProjectDetail = nyxProject('in_progress', 'owner', { membersCount: 4 })
    answer.resolve(nyxProjectDetail)
    await Promise.all([first, second])

    expect({ requests: requestsTo(pathOf(PROJECT_A)), project: store.currentProject }).toEqual({ requests: 1, project: nyxProjectDetail })
  })

  it('sends one BOM request for two simultaneous reads and gives both the same lines', async () => {
    const answer = deferred<unknown>()
    vi.mocked(apiRequest).mockImplementation((() => answer.promise) as never)
    const store = useGroupProjectStore()

    const first = store.fetchBom(PROJECT_A)
    const second = store.fetchBom(PROJECT_A)
    const pyeriteLines = [bomLine({ id: 'line-pyerite', typeId: 35, typeName: 'Pyerite', requiredQuantity: 2_500, remainingQuantity: 2_500 })]
    answer.resolve(pyeriteLines)
    await Promise.all([first, second])

    expect({ requests: requestsTo(pathOf(PROJECT_A, '/bom')), bomItems: store.bomItems }).toEqual({ requests: 1, bomItems: pyeriteLines })
  })
})

describe('invention and transport legs stores reads shared while they are in flight', () => {
  it('sends one invention request for two simultaneous reads of the same project and gives both the same products', async () => {
    const answer = deferred<unknown>()
    vi.mocked(apiRequest).mockImplementation((() => answer.promise) as never)
    const store = useGroupInventionStore()

    const first = store.fetchInvention(PROJECT_A, null)
    const second = store.fetchInvention(PROJECT_A, null)
    answer.resolve({ id: 'invention-nyx-batch', products: NYX_INVENTION_PRODUCTS })
    await Promise.all([first, second])
    await flushPromises()

    expect({ requests: requestsTo(pathOf(PROJECT_A, '/invention')), products: store.products, loading: store.loading }).toEqual({
      requests: 1,
      products: NYX_INVENTION_PRODUCTS,
      loading: false,
    })
  })

  it('sends one transport legs request for two simultaneous reads of the same project and gives both the same legs', async () => {
    const answer = deferred<unknown>()
    vi.mocked(apiRequest).mockImplementation((() => answer.promise) as never)
    const store = useGroupTransportLegsStore()

    const first = store.fetchForProject(PROJECT_A)
    const second = store.fetchForProject(PROJECT_A)
    const nyxLegs = projectTransportLegs({ legs: [transportLeg({ key: 'nyx-leg' })] })
    answer.resolve(nyxLegs)
    await Promise.all([first, second])

    expect({ requests: requestsTo(pathOf(PROJECT_A, '/transport-legs')), legs: store.legs, loading: store.loading }).toEqual({
      requests: 1,
      legs: nyxLegs,
      loading: false,
    })
  })
})
