import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useGroupCompanionStore } from '@/stores/group-industry/companion'
import { useProjectPreloadStore } from '@/stores/group-industry/projectPreload'
import { bomLine } from '../components/group-industry/companionFixtures'
import { activeProjects, HAMMERHEAD_ID, installProjectBackend, ISHTAR_ID, PROJECTS_PATH } from '../projectPreloadHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const OPENING_TIME = new Date('2026-12-21T08:00:00Z')
const MINUTE_MS = 60_000

function typeNames(items: { typeName: string }[] | undefined): string[] | undefined {
  return items?.map(item => item.typeName)
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.useRealTimers()
})

describe('useGroupCompanionStore with preloaded projects', () => {
  it('fills the switched-to project from its snapshot before its reads end, then replaces it with what the reads bring', async () => {
    const backend = installProjectBackend(activeProjects())
    await useProjectPreloadStore().preloadActiveProjects()
    backend.bomOf[HAMMERHEAD_ID] = [bomLine({ id: 'bom-hammerhead-fresh', typeId: 37, typeName: 'Isogen', requiredQuantity: 900 })]
    const companion = useGroupCompanionStore()
    await companion.open(ISHTAR_ID)
    const bomRead = backend.hold(`${PROJECTS_PATH}/${HAMMERHEAD_ID}/bom`)

    const switching = companion.switchProject(HAMMERHEAD_ID)
    const whileReading = {
      projectId: companion.projectId,
      project: companion.project?.id,
      bom: typeNames(companion.bomItems),
      stockProposal: companion.stockProposal?.id,
      placedActions: companion.placedActions?.map(action => action.id),
      positions: companion.positions?.length,
    }
    bomRead.resolve()
    await switching

    expect(whileReading).toEqual({
      projectId: HAMMERHEAD_ID,
      project: HAMMERHEAD_ID,
      bom: ['Pyerite'],
      stockProposal: `proposal-${HAMMERHEAD_ID}`,
      placedActions: [`action-${HAMMERHEAD_ID}`],
      positions: 1,
    })
    expect(typeNames(companion.bomItems)).toEqual(['Isogen'])
  })

  it('writes the opened project back into its snapshot after an open and after a Mercure event, renewing its age', async () => {
    const backend = installProjectBackend(activeProjects())
    vi.useFakeTimers({ toFake: ['Date'] })
    vi.setSystemTime(OPENING_TIME)
    const preload = useProjectPreloadStore()
    await preload.preloadActiveProjects()
    const companion = useGroupCompanionStore()
    backend.bomOf[ISHTAR_ID] = [bomLine({ id: 'bom-ishtar-opened', typeId: 37, typeName: 'Isogen', requiredQuantity: 900 })]
    vi.setSystemTime(OPENING_TIME.getTime() + 9 * MINUTE_MS)

    await companion.open(ISHTAR_ID)
    vi.setSystemTime(OPENING_TIME.getTime() + 15 * MINUTE_MS)
    const afterTheOpen = typeNames(preload.snapshotOf(ISHTAR_ID)?.bomItems)
    backend.bomOf[ISHTAR_ID] = [bomLine({ id: 'bom-ishtar-event', typeId: 38, typeName: 'Megacyte', requiredQuantity: 60 })]
    await companion.handleEvent('contribution_added')

    expect(afterTheOpen).toEqual(['Isogen'])
    expect(typeNames(preload.snapshotOf(ISHTAR_ID)?.bomItems)).toEqual(['Megacyte'])
  })
})
