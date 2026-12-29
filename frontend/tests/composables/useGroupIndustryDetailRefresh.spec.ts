import { ref } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { useGroupIndustryDetailRefresh } from '@/composables/useGroupIndustryDetailRefresh'
import { apiRequest } from '@/services/api'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'
import { cockpitOf, COCKPIT_PATH, DISTRIBUTION_PATH, nextAction, PROJECT_ID, PROJECT_PATH, SALES_PATH } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const CONTRIBUTIONS_PATH = `${PROJECT_PATH}/contributions`
const CONTAINER_VERIFICATION_PATH = `${PROJECT_PATH}/container-verification`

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
})
