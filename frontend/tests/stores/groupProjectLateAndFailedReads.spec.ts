import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useGroupInventionStore } from '@/stores/group-industry/invention'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupTransportLegsStore } from '@/stores/group-industry/transportLegs'
import type { BomItem, ProjectCockpit } from '@/stores/group-industry/types'
import { deferred } from '../deferred'
import { bomLine, cockpitOf, nextAction } from '../views/GroupIndustry/projectCockpitFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_A = 'project-nyx-batch'
const PROJECT_B = 'project-other'
const ACCESS_DENIED = 'Access denied'

function pathOf(projectId: string, suffix = ''): string {
  return `/industry/projects/${projectId}${suffix}`
}

function requestsTo(path: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === path).length
}

function cockpitOfProject(projectId: string, quantity: number): ProjectCockpit {
  return { ...cockpitOf('in_progress', nextAction({ code: 'source_material', quantity })), projectId }
}

function pyeriteLines(remainingQuantity: number): BomItem[] {
  return [bomLine({ id: 'line-pyerite', typeId: 35, typeName: 'Pyerite', requiredQuantity: 2_500, remainingQuantity })]
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('group project store reads of another project that answer late', () => {
  it('keeps the cockpit of project B when the read of project A answers after it', async () => {
    const answerOfA = deferred<ProjectCockpit>()
    vi.mocked(apiRequest).mockImplementation(((endpoint: string) => (
      endpoint === pathOf(PROJECT_A, '/cockpit') ? answerOfA.promise : Promise.resolve(cockpitOfProject(PROJECT_B, 12))
    )) as never)
    const store = useGroupProjectStore()

    const readOfA = store.fetchCockpit(PROJECT_A)
    await store.fetchCockpit(PROJECT_B)
    answerOfA.resolve(cockpitOfProject(PROJECT_A, 40))
    await readOfA

    expect({ projectId: store.cockpit?.projectId, quantity: store.cockpit?.nextAction.quantity }).toEqual({ projectId: PROJECT_B, quantity: 12 })
  })

  it('keeps the BOM of project B when the read of project A answers after it', async () => {
    const answerOfA = deferred<BomItem[]>()
    vi.mocked(apiRequest).mockImplementation(((endpoint: string) => (
      endpoint === pathOf(PROJECT_A, '/bom') ? answerOfA.promise : Promise.resolve(pyeriteLines(700))
    )) as never)
    const store = useGroupProjectStore()

    const readOfA = store.fetchBom(PROJECT_A)
    await store.fetchBom(PROJECT_B)
    answerOfA.resolve(pyeriteLines(2_500))
    await readOfA

    expect(store.bomItems.map(line => line.remainingQuantity)).toEqual([700])
  })
})

type SharedFailureCase = {
  name: string
  path: string
  read: () => Promise<void>[]
  errorShown: () => string | null
}

function sharedFailureCases(): SharedFailureCase[] {
  const projectStore = useGroupProjectStore()
  const inventionStore = useGroupInventionStore()
  const transportLegsStore = useGroupTransportLegsStore()
  return [
    { name: 'fetchProjectDetail', path: pathOf(PROJECT_A), read: () => [projectStore.fetchProjectDetail(PROJECT_A), projectStore.fetchProjectDetail(PROJECT_A)], errorShown: () => projectStore.error },
    { name: 'fetchBom', path: pathOf(PROJECT_A, '/bom'), read: () => [projectStore.fetchBom(PROJECT_A), projectStore.fetchBom(PROJECT_A)], errorShown: () => projectStore.error },
    { name: 'fetchInvention', path: pathOf(PROJECT_A, '/invention'), read: () => [inventionStore.fetchInvention(PROJECT_A, null), inventionStore.fetchInvention(PROJECT_A, null)], errorShown: () => inventionStore.error },
    { name: 'fetchForProject', path: pathOf(PROJECT_A, '/transport-legs'), read: () => [transportLegsStore.fetchForProject(PROJECT_A), transportLegsStore.fetchForProject(PROJECT_A)], errorShown: () => transportLegsStore.error },
  ]
}

describe('shared reads that fail on the server', () => {
  it.each(['fetchProjectDetail', 'fetchBom', 'fetchInvention', 'fetchForProject'])('sends one request and gives both callers the server error for %s', async (name) => {
    const failing = sharedFailureCases().find(candidate => candidate.name === name)
    if (failing === undefined) throw new Error(`Unknown case ${name}`)
    const answer = deferred<unknown>()
    vi.mocked(apiRequest).mockImplementation((() => answer.promise) as never)

    const reads = failing.read()
    answer.reject(new Error(ACCESS_DENIED))
    const outcomes = await Promise.allSettled(reads)

    expect({ requests: requestsTo(failing.path), outcomes: outcomes.map(outcome => outcome.status), error: failing.errorShown() }).toEqual({
      requests: 1,
      outcomes: ['fulfilled', 'fulfilled'],
      error: ACCESS_DENIED,
    })
  })
})

