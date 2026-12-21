import { apiRequest } from '@/services/api'
import { useStartupRefreshStore } from '@/stores/startupRefresh'
import { PRELOAD_PROJECTS_STORAGE_KEY } from '@/utils/startupPreloadPreference'
import { activeProjects, HAMMERHEAD_ID, installProjectBackend, ISHTAR_ID, PROJECTS_PATH, projectOf, RAVEN_ID } from '../projectPreloadHarness'
import { connectedSyncStore, installMercure, receiveSyncEvent, sync } from '../startupRefreshHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const STARTUP_TIMEOUT_MS = 120_000
const ASSETS_SYNC = sync('character-assets', 'started', 1, null)

function projectState(store: ReturnType<typeof useStartupRefreshStore>, projectId: string): string | undefined {
  return store.projectRows.find(row => row.projectId === projectId)?.state
}

async function settle(): Promise<void> {
  for (let tick = 0; tick < 10; tick++) await vi.advanceTimersByTimeAsync(0)
}

beforeEach(() => {
  localStorage.clear()
  installMercure()
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.useRealTimers()
  vi.unstubAllGlobals()
  localStorage.clear()
})

describe('startup refresh store, active projects', () => {
  it.each([
    { cause: 'the switch is off', preloadEnabled: false, applies: true },
    { cause: 'the screen does not apply', preloadEnabled: true, applies: false },
  ])('reads no project and shows no project section when $cause', async ({ preloadEnabled, applies }) => {
    if (preloadEnabled) localStorage.setItem(PRELOAD_PROJECTS_STORAGE_KEY, 'true')
    const backend = installProjectBackend(activeProjects())
    backend.startup = { applies, syncs: applies ? [ASSETS_SYNC] : [] }
    await connectedSyncStore()
    const store = useStartupRefreshStore()

    await store.start()
    await new Promise(resolve => setTimeout(resolve, 20))

    expect(backend.requestsTo(PROJECTS_PATH)).toBe(0)
    expect(backend.requestsOfProjects()).toEqual([])
    expect({ shown: store.projectsShown, rows: store.projectRows, listFailed: store.projectListFailed }).toEqual({ shown: false, rows: [], listFailed: false })
  })

  it('lists the active projects as lines waiting then running then loaded, and closes only once the syncs and the projects are all done', async () => {
    localStorage.setItem(PRELOAD_PROJECTS_STORAGE_KEY, 'true')
    const backend = installProjectBackend(activeProjects())
    backend.startup = { applies: true, syncs: [ASSETS_SYNC] }
    const ishtarRead = backend.hold(`${PROJECTS_PATH}/${ISHTAR_ID}`)
    await connectedSyncStore()
    const store = useStartupRefreshStore()

    await store.start()
    await vi.waitFor(() => expect(projectState(store, ISHTAR_ID)).toBe('running'))
    const whileReading = store.projectRows.map(row => [row.projectId, row.name, row.state])
    await receiveSyncEvent('character-assets', 'completed', 100)
    const syncsDoneProjectsNot = { phase: store.phase, syncState: store.rows[0].state }
    ishtarRead.resolve()
    await vi.waitFor(() => expect(store.phase).toBe('done'))

    expect(store.projectsShown).toBe(true)
    expect(whileReading).toEqual([[ISHTAR_ID, 'Ishtar batch', 'running'], [HAMMERHEAD_ID, 'Hammerhead batch', 'waiting']])
    expect(syncsDoneProjectsNot).toEqual({ phase: 'running', syncState: 'completed' })
    expect(store.projectRows.map(row => [row.projectId, row.state])).toEqual([[ISHTAR_ID, 'loaded'], [HAMMERHEAD_ID, 'loaded']])
  })

  it('keeps going after a failed project and turns the project still unanswered at the 120 seconds delay into no answer', async () => {
    localStorage.setItem(PRELOAD_PROJECTS_STORAGE_KEY, 'true')
    const backend = installProjectBackend([...activeProjects().slice(0, 2), projectOf(RAVEN_ID, 'Raven batch')])
    backend.startup = { applies: true, syncs: [ASSETS_SYNC] }
    backend.failing.add(`${PROJECTS_PATH}/${HAMMERHEAD_ID}/bom`)
    backend.hold(`${PROJECTS_PATH}/${RAVEN_ID}`)
    await connectedSyncStore()
    const store = useStartupRefreshStore()
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })

    await store.start()
    await receiveSyncEvent('character-assets', 'completed', 100)
    await settle()
    const beforeTheDelay = { phase: store.phase, states: store.projectRows.map(row => [row.projectId, row.state]) }
    await vi.advanceTimersByTimeAsync(STARTUP_TIMEOUT_MS)

    expect(beforeTheDelay).toEqual({ phase: 'running', states: [[ISHTAR_ID, 'loaded'], [HAMMERHEAD_ID, 'failed'], [RAVEN_ID, 'running']] })
    expect(projectState(store, RAVEN_ID)).toBe('timedOut')
    expect(store.phase).toBe('done')
  })
})
