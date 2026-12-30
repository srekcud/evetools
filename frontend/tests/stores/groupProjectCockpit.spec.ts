import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { ProjectCockpit } from '@/stores/group-industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-nyx-batch'
const COCKPIT_URL = `/industry/projects/${PROJECT_ID}/cockpit`

const NYX_COCKPIT: ProjectCockpit = {
  projectId: PROJECT_ID,
  status: 'in_progress',
  priceAlert: null,
  undercutOrders: [],
  purchasesToDeliverCount: 0,
  purchasesToDeliverUnknownCount: 0,
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('group project store cockpit', () => {
  it('loads the cockpit of the project from its cockpit route', async () => {
    vi.mocked(apiRequest).mockImplementation((async (url: string) => (url === COCKPIT_URL ? NYX_COCKPIT : [])) as never)
    const store = useGroupProjectStore()

    await store.fetchCockpit(PROJECT_ID)

    expect({ requested: vi.mocked(apiRequest).mock.calls.map(([url]) => url), cockpit: store.cockpit }).toEqual({
      requested: [COCKPIT_URL],
      cockpit: NYX_COCKPIT,
    })
  })

  it('keeps no cockpit and sets a dedicated error when the cockpit cannot be loaded', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Access denied'))
    const store = useGroupProjectStore()

    await store.fetchCockpit(PROJECT_ID)

    expect({ cockpit: store.cockpit, cockpitError: store.cockpitError, error: store.error }).toEqual({
      cockpit: null,
      cockpitError: 'Access denied',
      error: null,
    })
  })
})
