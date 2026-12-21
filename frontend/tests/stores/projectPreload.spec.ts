import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { PROJECT_SNAPSHOT_MAX_AGE_MS, useProjectPreloadStore } from '@/stores/group-industry/projectPreload'
import { activeProjects, DONE_ID, HAMMERHEAD_ID, installProjectBackend, ISHTAR_ID, POSITIONS_PATH, PROJECT_READ_SUFFIXES, PROJECTS_PATH, projectOf, RAVEN_ID } from '../projectPreloadHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const TEN_MINUTES_MS = 600_000
const OPENING_TIME = new Date('2026-12-21T08:00:00Z')

function readsOf(requested: string[], projectId: string): string[] {
  return requested.filter(endpoint => endpoint.startsWith(`${PROJECTS_PATH}/${projectId}`)).sort()
}

function expectedReadsOf(projectId: string): string[] {
  return PROJECT_READ_SUFFIXES.map(suffix => `${PROJECTS_PATH}/${projectId}${suffix}`).sort()
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('project preload store', () => {
  it('reads the list once, skips the completed projects, and keeps one snapshot per active project from the eight reads with the character positions read once', async () => {
    const backend = installProjectBackend(activeProjects())
    const store = useProjectPreloadStore()

    const rows = await store.preloadActiveProjects()

    expect(rows).toEqual([
      { projectId: ISHTAR_ID, name: 'Ishtar batch', state: 'loaded' },
      { projectId: HAMMERHEAD_ID, name: 'Hammerhead batch', state: 'loaded' },
    ])
    expect(backend.requestsTo(PROJECTS_PATH)).toBe(1)
    expect(backend.requestsTo(POSITIONS_PATH)).toBe(1)
    expect(readsOf(backend.requested(), ISHTAR_ID)).toEqual(expectedReadsOf(ISHTAR_ID))
    expect(readsOf(backend.requested(), HAMMERHEAD_ID)).toEqual(expectedReadsOf(HAMMERHEAD_ID))
    expect(readsOf(backend.requested(), DONE_ID)).toEqual([])
    expect([ISHTAR_ID, HAMMERHEAD_ID].map((id) => {
      const snapshot = store.snapshotOf(id)
      return [snapshot?.project.id, snapshot?.bomItems.map(line => `${line.typeName} ${line.requiredQuantity}`), snapshot?.stockProposal?.id, snapshot?.placedActions.map(action => action.id), snapshot?.transfers.map(transfer => transfer.id), snapshot?.chainNodes, snapshot?.positions.length]
    })).toEqual([
      [ISHTAR_ID, ['Tritanium 4000'], `proposal-${ISHTAR_ID}`, [`action-${ISHTAR_ID}`], [`transfer-${ISHTAR_ID}`], [], 1],
      [HAMMERHEAD_ID, ['Pyerite 2500'], `proposal-${HAMMERHEAD_ID}`, [`action-${HAMMERHEAD_ID}`], [`transfer-${HAMMERHEAD_ID}`], [], 1],
    ])
    expect(store.snapshotOf(DONE_ID)).toBeNull()
  })

  it('leaves no partial snapshot for a project whose read fails, marks it failed, and still loads the next project', async () => {
    const backend = installProjectBackend([...activeProjects().slice(0, 2), projectOf(RAVEN_ID, 'Raven batch')])
    backend.failing.add(`${PROJECTS_PATH}/${HAMMERHEAD_ID}/chain`)
    const store = useProjectPreloadStore()

    const rows = await store.preloadActiveProjects()

    expect(rows.map(row => [row.projectId, row.state])).toEqual([[ISHTAR_ID, 'loaded'], [HAMMERHEAD_ID, 'failed'], [RAVEN_ID, 'loaded']])
    expect(store.snapshotOf(HAMMERHEAD_ID)).toBeNull()
    expect(store.snapshotOf(ISHTAR_ID)?.bomItems.map(line => line.typeName)).toEqual(['Tritanium'])
    expect(store.snapshotOf(RAVEN_ID)?.bomItems.map(line => line.typeName)).toEqual(['Mexallon'])
  })

  it('serves a snapshot up to ten minutes old and no longer after', async () => {
    installProjectBackend(activeProjects())
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(OPENING_TIME)
    const store = useProjectPreloadStore()
    await store.preloadActiveProjects()

    vi.setSystemTime(OPENING_TIME.getTime() + TEN_MINUTES_MS)
    const atTenMinutes = store.snapshotOf(ISHTAR_ID)?.project.id
    vi.setSystemTime(OPENING_TIME.getTime() + TEN_MINUTES_MS + 1)
    const afterTenMinutes = store.snapshotOf(ISHTAR_ID)

    expect(PROJECT_SNAPSHOT_MAX_AGE_MS).toBe(TEN_MINUTES_MS)
    expect(atTenMinutes).toBe(ISHTAR_ID)
    expect(afterTenMinutes).toBeNull()
  })
})
