import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ApiError, apiRequest } from '@/services/api'
import { useProjectSetupStore } from '@/stores/group-industry/projectSetup'
import { deferred } from '../deferred'
import {
  BASE_TYPE_ID,
  projectWorkStations,
  REACTION_TYPE_ID,
  requestsOf,
  sourcingDecisions,
} from '../projectSetupFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-setup-batch'
const PROJECT_PATH = `/industry/projects/${PROJECT_ID}`
const SOURCING_PATH = `${PROJECT_PATH}/sourcing-decisions`
const SETUP_PATH = `${PROJECT_PATH}/setup`

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('project setup store reads', () => {
  it('reads the work stations and the sourcing decisions with the buy and build ids, keeps the first total as baseline and the answer of the latest request', async () => {
    vi.mocked(apiRequest)
      .mockResolvedValueOnce(projectWorkStations())
      .mockResolvedValueOnce(sourcingDecisions(1000))
      .mockResolvedValueOnce(sourcingDecisions(950))
    const store = useProjectSetupStore()

    await store.fetchWorkStations(PROJECT_ID)
    await store.fetchSourcingDecisions(PROJECT_ID, { buy: [], build: [] })
    await store.fetchSourcingDecisions(PROJECT_ID, { buy: [1, 2], build: [3] })

    expect(requestsOf(vi.mocked(apiRequest)).map(request => request.path)).toEqual([
      `${PROJECT_PATH}/work-stations`,
      SOURCING_PATH,
      `${SOURCING_PATH}?buy=1,2&build=3`,
    ])
    expect({ workStations: store.workStations, total: store.decisions?.totals.total, baselineTotal: store.baselineTotal }).toEqual({
      workStations: projectWorkStations(),
      total: 950,
      baselineTotal: 1000,
    })

    const older = deferred<unknown>()
    const latest = deferred<unknown>()
    vi.mocked(apiRequest).mockReturnValueOnce(older.promise).mockReturnValueOnce(latest.promise)
    void store.fetchSourcingDecisions(PROJECT_ID, { buy: [1], build: [] })
    void store.fetchSourcingDecisions(PROJECT_ID, { buy: [2], build: [] })
    latest.resolve(sourcingDecisions(800))
    await flushPromises()
    older.resolve(sourcingDecisions(700))
    await flushPromises()

    expect(store.decisions?.totals.total).toBe(800)
  })
})

describe('project setup store save', () => {
  it('saves the stations, the blacklist and the markets with one POST of the setup', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: PROJECT_ID, bomRebuilt: true, marketsApplied: 2 })
    const store = useProjectSetupStore()

    const saved = await store.saveSetup(PROJECT_ID, {
      workStations: { reaction: '1002' },
      blacklistTypeIds: [REACTION_TYPE_ID],
      markets: [
        { typeId: REACTION_TYPE_ID, market: 'structure' },
        { typeId: BASE_TYPE_ID, market: 'jita' },
      ],
    })

    expect(requestsOf(vi.mocked(apiRequest))).toEqual([
      {
        method: 'POST',
        path: SETUP_PATH,
        body: {
          workStations: { reaction: '1002' },
          blacklistTypeIds: [REACTION_TYPE_ID],
          markets: { [REACTION_TYPE_ID]: 'structure', [BASE_TYPE_ID]: 'jita' },
        },
      },
    ])
    expect({ saved, saveError: store.saveError, saving: store.saving }).toEqual({ saved: true, saveError: null, saving: false })
  })

  it('omits the blacklist when it is null and sends an empty object of markets when there is none', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: PROJECT_ID, bomRebuilt: false, marketsApplied: 0 })
    const store = useProjectSetupStore()

    const saved = await store.saveSetup(PROJECT_ID, { workStations: {}, blacklistTypeIds: null, markets: [] })

    expect(requestsOf(vi.mocked(apiRequest))).toEqual([
      { method: 'POST', path: SETUP_PATH, body: { workStations: {}, markets: {} } },
    ])
    expect(saved).toBe(true)
  })

  it('returns false with the message of the server and stops saving when the POST is refused', async () => {
    const refusal = 'No material line of the project buys the type 99'
    vi.mocked(apiRequest).mockRejectedValue(new ApiError(refusal, 422))
    const store = useProjectSetupStore()

    const saved = await store.saveSetup(PROJECT_ID, {
      workStations: { reaction: '1002' },
      blacklistTypeIds: [REACTION_TYPE_ID],
      markets: [{ typeId: 99, market: 'jita' }],
    })

    expect(requestsOf(vi.mocked(apiRequest)).map(request => `${request.method} ${request.path}`)).toEqual([`POST ${SETUP_PATH}`])
    expect({ saved, saveError: store.saveError, saving: store.saving }).toEqual({ saved: false, saveError: refusal, saving: false })
  })
})
