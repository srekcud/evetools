import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useGroupMineralPlanStore } from '@/stores/group-industry/mineralPlan'
import { mineralPlanOf } from '../mineralPlanFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-ishtar-batch'
const PLAN_PATH = `/industry/projects/${PROJECT_ID}/mineral-plan`

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('group mineral plan store', () => {
  it('reads the plan of the project, with the refinery tax percent in the query only when one is given, 0 included', async () => {
    vi.mocked(apiRequest).mockResolvedValue(mineralPlanOf(PROJECT_ID))
    const store = useGroupMineralPlanStore()

    await store.fetchMineralPlan(PROJECT_ID)
    await store.fetchMineralPlan(PROJECT_ID, 3.5)
    await store.fetchMineralPlan(PROJECT_ID, 0)

    expect(vi.mocked(apiRequest).mock.calls.map(call => call[0])).toEqual([
      PLAN_PATH,
      `${PLAN_PATH}?refineryTaxPercent=3.5`,
      `${PLAN_PATH}?refineryTaxPercent=0`,
    ])
    expect({ plan: store.plan, loading: store.loading, error: store.error }).toEqual({ plan: mineralPlanOf(PROJECT_ID), loading: false, error: null })
  })

  it('posts the chosen plan and tells it was saved', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: PROJECT_ID, plan: 'ore_mix' })
    const store = useGroupMineralPlanStore()

    const saved = await store.choosePlan(PROJECT_ID, 'ore_mix')

    expect(saved).toBe(true)
    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(PLAN_PATH, { method: 'POST', body: JSON.stringify({ plan: 'ore_mix' }) })
  })

  it('tells the choice was not saved and keeps the error and the plan already read when the post fails', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(mineralPlanOf(PROJECT_ID))
    const store = useGroupMineralPlanStore()
    await store.fetchMineralPlan(PROJECT_ID)
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('Forbidden'))

    const saved = await store.choosePlan(PROJECT_ID, 'ore_mix')

    expect({ saved, error: store.error, plan: store.plan }).toEqual({ saved: false, error: 'Forbidden', plan: mineralPlanOf(PROJECT_ID) })
  })
})
