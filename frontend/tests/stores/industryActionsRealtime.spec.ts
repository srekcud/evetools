import { createPinia, setActivePinia } from 'pinia'
import { GROUP_PROJECT_EVENT_COALESCE_MS } from '@/composables/useCoalescedGroupProjectEvents'
import { apiRequest } from '@/services/api'
import { useIndustryActionsStore } from '@/stores/industry/actions'
import { useSyncStore } from '@/stores/sync'
import { industryAction } from '../industryActionFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ACTIONS_ENDPOINT = '/industry/actions'
const NYX_PROJECT_ID = '0b6f3c2e-8d41-4a7b-9e15-5c2d7f80a3a1'
const QUEUE = [industryAction({ projectId: NYX_PROJECT_ID, projectName: 'Nyx batch', code: 'record_sale', tab: 'sales', quantity: 5 })]

let visibility: 'visible' | 'hidden'

function actionsReads(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === ACTIONS_ENDPOINT).length
}

function jobDelivered(second: string) {
  return {
    syncType: 'industry-project',
    status: 'notification' as never,
    progress: null,
    message: 'Nyx job delivered',
    data: { projectId: NYX_PROJECT_ID },
    timestamp: `2026-12-30T10:00:${second}+00:00`,
  }
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue(QUEUE)
  visibility = 'visible'
  vi.spyOn(document, 'visibilityState', 'get').mockImplementation(() => visibility)
})

afterEach(() => {
  vi.useRealTimers()
  vi.restoreAllMocks()
})

describe('industry actions store realtime refresh', () => {
  it('reads the queue once for three job synchronisations within a second, then once more at the end of the window', async () => {
    useIndustryActionsStore()
    const syncStore = useSyncStore()

    for (const second of ['01', '02', '03']) {
      syncStore.syncStatus['industry-project'] = jobDelivered(second)
      await vi.advanceTimersByTimeAsync(300)
    }
    const readsAfterOneSecond = actionsReads()
    await vi.advanceTimersByTimeAsync(GROUP_PROJECT_EVENT_COALESCE_MS)

    expect({ readsAfterOneSecond, readsAtWindowEnd: actionsReads() }).toEqual({ readsAfterOneSecond: 1, readsAtWindowEnd: 2 })
  })

  it('does not read the queue while the tab is hidden and reads it once when the tab becomes visible again', async () => {
    useIndustryActionsStore()
    const syncStore = useSyncStore()
    visibility = 'hidden'

    for (const second of ['01', '02', '03']) {
      syncStore.syncStatus['industry-project'] = jobDelivered(second)
      await vi.advanceTimersByTimeAsync(0)
    }
    const readsWhileHidden = actionsReads()
    visibility = 'visible'
    document.dispatchEvent(new Event('visibilitychange'))
    await vi.advanceTimersByTimeAsync(0)

    expect({ readsWhileHidden, readsAfterVisible: actionsReads() }).toEqual({ readsWhileHidden: 0, readsAfterVisible: 1 })
  })
})
