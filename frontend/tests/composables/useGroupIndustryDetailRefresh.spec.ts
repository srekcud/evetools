import { ref } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { useGroupIndustryDetailRefresh } from '@/composables/useGroupIndustryDetailRefresh'
import { apiRequest } from '@/services/api'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useSyncStore } from '@/stores/sync'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'
import { cockpitOf, COCKPIT_PATH, DISTRIBUTION_PATH, nextAction, PROJECT_ID, PROJECT_PATH, SALES_PATH } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const CONTRIBUTIONS_PATH = `${PROJECT_PATH}/contributions`
const CONTAINER_VERIFICATION_PATH = `${PROJECT_PATH}/container-verification`
const MEMBERS_PATH = `${PROJECT_PATH}/members`
const FOUR_MINUTES_MS = 4 * 60 * 1000
const FIVE_MINUTES_MS = 5 * 60 * 1000
const ONE_SECOND_MS = 1000

interface RefreshSetup {
  activeTab?: ProjectDetailTab | null
  containerCount?: number
  financesOpenAtMount?: boolean
}

function mountRefresh({ activeTab = null, containerCount = 0, financesOpenAtMount = false }: RefreshSetup = {}) {
  const activeTabRef = ref<ProjectDetailTab | null>(activeTab)
  const loadMembers = vi.fn(async () => undefined)
  const refreshFlow = vi.fn(() => [])
  const { result } = mountComposable(() => useGroupIndustryDetailRefresh({
    projectId: ref(PROJECT_ID),
    activeTab: activeTabRef,
    canRecordSales: ref(true),
    showSettlementBlock: ref(false),
    containerCount: ref(containerCount),
    loadMembers,
    refreshFlow,
    financesOpenAtMount,
  }))
  return { refresh: result, activeTab: activeTabRef, loadMembers }
}

function requestedPaths(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(([path]) => path)
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue([])
})

describe('useGroupIndustryDetailRefresh', () => {
  it('keeps the cockpit read by the store', async () => {
    const cockpit = cockpitOf('in_progress', nextAction({ code: 'record_sale', tab: 'sales', quantity: 40 }))
    vi.mocked(apiRequest).mockImplementation(async (path: string) => (path === COCKPIT_PATH ? cockpit : []))
    const { refresh } = mountRefresh()
    expect(refresh.cockpit.value).toBeNull()

    await refresh.loadCockpit(PROJECT_ID)

    expect(refresh.cockpit.value).toEqual(cockpit)
  })

  it('loads the finances at once when the finances section is open at mount', async () => {
    mountRefresh({ financesOpenAtMount: true })
    await flushPromises()

    expect(requestedPaths()).toEqual(expect.arrayContaining([DISTRIBUTION_PATH, SALES_PATH]))
  })

  it('loads the data of a section when it is opened', async () => {
    const { activeTab, loadMembers } = mountRefresh()

    activeTab.value = 'contributions'
    await flushPromises()
    expect(requestedPaths()).toContain(CONTRIBUTIONS_PATH)

    activeTab.value = 'members'
    await flushPromises()
    expect(loadMembers).toHaveBeenCalledWith(PROJECT_ID)
  })

  it('verifies the containers once when the sourcing section opens on a project with containers', async () => {
    const { activeTab } = mountRefresh({ containerCount: 2 })

    activeTab.value = 'bom'
    await flushPromises()
    activeTab.value = 'chain'
    activeTab.value = 'bom'
    await flushPromises()

    expect(requestedPaths().filter(path => path === CONTAINER_VERIFICATION_PATH)).toHaveLength(1)
  })

  it('does not verify containers on a project without any', async () => {
    const { activeTab } = mountRefresh({ containerCount: 0 })

    activeTab.value = 'bom'
    await flushPromises()

    expect(requestedPaths()).not.toContain(CONTAINER_VERIFICATION_PATH)
  })

  describe('sections the page has just read', () => {
    function pathReads(path: string): number {
      return requestedPaths().filter(requested => requested === path).length
    }

    async function readByThePage(...reads: Array<'distribution' | 'sales' | 'members'>): Promise<void> {
      const store = useGroupDistributionStore()
      const readers = { distribution: store.fetchDistribution, sales: store.fetchSales, members: store.fetchMembers }
      await Promise.all(reads.map(read => readers[read](PROJECT_ID)))
    }

    function mountWithTheRealTimeStopped(connected: boolean) {
      vi.useFakeTimers({ toFake: ['Date'] })
      vi.setSystemTime(new Date('2026-12-30T10:00:00Z'))
      const mounted = mountRefresh()
      useSyncStore().isConnected = connected
      return mounted
    }

    afterEach(() => {
      vi.useRealTimers()
    })

    it('does not read the members, the distribution and the sales again when they were read a moment ago and the live connection is up', async () => {
      const { activeTab, loadMembers } = mountWithTheRealTimeStopped(true)
      await readByThePage('distribution', 'sales', 'members')
      vi.advanceTimersByTime(FOUR_MINUTES_MS)

      activeTab.value = 'members'
      await flushPromises()
      activeTab.value = 'distribution'
      await flushPromises()

      expect({
        members: loadMembers.mock.calls.length,
        distribution: pathReads(DISTRIBUTION_PATH),
        sales: pathReads(SALES_PATH),
      }).toEqual({ members: 0, distribution: 1, sales: 1 })
    })

    it('reads them again when the live connection is down, because an event may have been missed', async () => {
      const { activeTab, loadMembers } = mountWithTheRealTimeStopped(false)
      await readByThePage('distribution', 'sales', 'members')

      activeTab.value = 'members'
      await flushPromises()
      activeTab.value = 'distribution'
      await flushPromises()

      expect({
        members: loadMembers.mock.calls.length,
        distribution: pathReads(DISTRIBUTION_PATH),
        sales: pathReads(SALES_PATH),
      }).toEqual({ members: 1, distribution: 2, sales: 2 })
    })

    it('reads them again once the previous read is five minutes old', async () => {
      const { activeTab, loadMembers } = mountWithTheRealTimeStopped(true)
      await readByThePage('distribution', 'sales', 'members')
      vi.advanceTimersByTime(FIVE_MINUTES_MS + ONE_SECOND_MS)

      activeTab.value = 'members'
      await flushPromises()
      activeTab.value = 'distribution'
      await flushPromises()

      expect({
        members: loadMembers.mock.calls.length,
        distribution: pathReads(DISTRIBUTION_PATH),
        sales: pathReads(SALES_PATH),
      }).toEqual({ members: 1, distribution: 2, sales: 2 })
    })

    it('reads only what was never read when the distribution is fresh and the sales are not', async () => {
      const { activeTab } = mountWithTheRealTimeStopped(true)
      await readByThePage('distribution')

      activeTab.value = 'distribution'
      await flushPromises()

      expect({ distribution: pathReads(DISTRIBUTION_PATH), sales: pathReads(SALES_PATH) }).toEqual({ distribution: 1, sales: 1 })
    })

    it('reads the sections again after a failed read, never trusting a failure as fresh', async () => {
      const { activeTab, loadMembers } = mountWithTheRealTimeStopped(true)
      vi.mocked(apiRequest).mockRejectedValue(new Error('boom'))
      await readByThePage('distribution', 'sales', 'members')
      vi.mocked(apiRequest).mockResolvedValue([])

      activeTab.value = 'members'
      await flushPromises()
      activeTab.value = 'distribution'
      await flushPromises()

      expect({
        members: loadMembers.mock.calls.length,
        distribution: pathReads(DISTRIBUTION_PATH),
        sales: pathReads(SALES_PATH),
        membersRequested: pathReads(MEMBERS_PATH),
      }).toEqual({ members: 1, distribution: 2, sales: 2, membersRequested: 1 })
    })
  })
})
