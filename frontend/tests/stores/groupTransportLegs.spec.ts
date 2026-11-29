import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useGroupTransportLegsStore } from '@/stores/group-industry/transportLegs'
import { projectTransportLegs, transportLeg } from '../components/group-industry/companionFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-nyx-batch'
const OTHER_PROJECT_ID = 'project-other'

function pathOf(projectId: string): string {
  return `/industry/projects/${projectId}/transport-legs`
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('transport legs store of the project page', () => {
  it('keeps the legs read from the endpoint of the project', async () => {
    const legs = projectTransportLegs({ legs: [transportLeg()] })
    vi.mocked(apiRequest).mockResolvedValue(legs)
    const store = useGroupTransportLegsStore()

    await store.fetchForProject(PROJECT_ID)

    expect(vi.mocked(apiRequest)).toHaveBeenCalledWith(pathOf(PROJECT_ID))
    expect({ legs: store.legs, error: store.error, loading: store.loading }).toEqual({ legs, error: null, loading: false })
  })

  it('leaves the legs unknown, never empty, when the read fails, and recovers on the next read', async () => {
    const store = useGroupTransportLegsStore()
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('Server error'))

    await store.fetchForProject(PROJECT_ID)
    const failed = { legs: store.legs, error: store.error }
    vi.mocked(apiRequest).mockResolvedValueOnce(projectTransportLegs())
    await store.fetchForProject(PROJECT_ID)

    expect(failed).toEqual({ legs: null, error: 'Server error' })
    expect({ legs: store.legs, error: store.error }).toEqual({ legs: projectTransportLegs(), error: null })
  })

  it('forgets the legs of the previous project and ignores its late answer', async () => {
    const store = useGroupTransportLegsStore()
    let answerFirst: (value: unknown) => void = () => undefined
    vi.mocked(apiRequest).mockImplementationOnce(() => new Promise((resolve) => { answerFirst = resolve }))
    const first = store.fetchForProject(PROJECT_ID)
    const otherLegs = projectTransportLegs({ legs: [transportLeg({ key: 'other' })] })
    vi.mocked(apiRequest).mockResolvedValueOnce(otherLegs)

    await store.fetchForProject(OTHER_PROJECT_ID)
    answerFirst(projectTransportLegs({ legs: [transportLeg({ key: 'late' })] }))
    await first

    expect(store.legs).toEqual(otherLegs)
  })
})
