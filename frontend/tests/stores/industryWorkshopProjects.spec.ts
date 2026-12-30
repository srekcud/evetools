import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useIndustryWorkshopProjectsStore } from '@/stores/industry/workshopProjects'
import { useSyncStore } from '@/stores/sync'
import { deferred } from '../deferred'
import { phase, workshopMember, workshopProject } from '../industryWorkshopProjectFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const WORKSHOP_PROJECTS_ENDPOINT = '/industry/workshop-projects'
const NYX_PROJECT_ID = '0b6f3c2e-8d41-4a7b-9e15-5c2d7f80a3a1'
const WIDOW_PROJECT_ID = '7e2a9d14-3c5b-4f86-a0d2-91b4c6e8f2b7'

const ROWS = [
  workshopProject({
    projectId: NYX_PROJECT_ID,
    members: [workshopMember('Ilyra Castell', 91000001, 'owner'), workshopMember('Brann Holt', null, 'member')],
    phases: [phase('prepare', 'done', 1, 1), phase('supply', 'blocked', 0, 3, { code: 'materials_missing', count: 3 })],
    profit: { amount: 1_200_000, status: 'provisional' },
  }),
  workshopProject({
    projectId: WIDOW_PROJECT_ID,
    members: [workshopMember('Ilyra Castell', 91000001, 'owner')],
    phases: [phase('prepare', 'current', 0, 1)],
    profit: { amount: null, status: 'awaiting_sales' },
  }),
]

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('industry workshop projects store', () => {
  it('exposes the rows read from the workshop projects endpoint, then no row at all and the failure when a refresh fails', async () => {
    const store = useIndustryWorkshopProjectsStore()
    const stateBeforeLoad = { rows: [...store.rows], isLoaded: store.isLoaded, error: store.error }
    vi.mocked(apiRequest).mockResolvedValueOnce(ROWS)
    await store.fetchWorkshopProjects()
    const loaded = { rows: [...store.rows], isLoaded: store.isLoaded, error: store.error }
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('Workshop projects service unavailable'))

    await store.fetchWorkshopProjects()

    expect({
      stateBeforeLoad,
      loaded,
      afterFailure: { rows: store.rows, isLoaded: store.isLoaded, error: store.error },
      endpoints: vi.mocked(apiRequest).mock.calls.map(([endpoint]) => endpoint),
    }).toEqual({
      stateBeforeLoad: { rows: [], isLoaded: false, error: null },
      loaded: { rows: ROWS, isLoaded: true, error: null },
      afterFailure: { rows: [], isLoaded: false, error: 'Workshop projects service unavailable' },
      endpoints: [WORKSHOP_PROJECTS_ENDPOINT, WORKSHOP_PROJECTS_ENDPOINT],
    })
  })

  it('marks the rows stale and reads nothing until the workshop is shown', async () => {
    const store = useIndustryWorkshopProjectsStore()
    vi.mocked(apiRequest).mockResolvedValue(ROWS)
    await store.fetchWorkshopProjects()
    const isStaleAfterRead = store.isStale

    useSyncStore().syncStatus['industry-project'] = {
      syncType: 'industry-project',
      status: 'notification' as never,
      progress: null,
      message: 'Nyx job delivered',
      data: { projectId: NYX_PROJECT_ID },
      timestamp: '2026-11-07T10:00:00+00:00',
    }
    await flushPromises()
    const afterSynchronisation = { reads: vi.mocked(apiRequest).mock.calls.length, isStale: store.isStale }
    await store.fetchWorkshopProjects()

    expect({ isStaleAfterRead, afterSynchronisation, isStaleAfterReread: store.isStale }).toEqual({
      isStaleAfterRead: false,
      afterSynchronisation: { reads: 1, isStale: true },
      isStaleAfterReread: false,
    })
  })

  it('stays stale when an industry project event arrives while the rows are being read', async () => {
    const store = useIndustryWorkshopProjectsStore()
    const pendingRead = deferred<typeof ROWS>()
    vi.mocked(apiRequest).mockImplementation(() => pendingRead.promise)
    const reading = store.fetchWorkshopProjects()

    useSyncStore().syncStatus['industry-project'] = {
      syncType: 'industry-project',
      status: 'notification' as never,
      progress: null,
      message: 'Nyx job delivered',
      data: { projectId: NYX_PROJECT_ID },
      timestamp: '2026-11-07T10:00:00+00:00',
    }
    await flushPromises()
    pendingRead.resolve(ROWS)
    await reading

    expect(store.isStale).toBe(true)
  })
})
