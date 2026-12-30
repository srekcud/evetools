import { ref } from 'vue'
import { useGroupIndustryDetailFlowData } from '@/composables/useGroupIndustryDetailFlowData'
import { apiRequest } from '@/services/api'
import { transportCollapsedStorageKey } from '@/views/GroupIndustry/transportCollapse'
import { nyxProject, PLACE_ACTIONS_PATH, PROJECT_ID, SALES_PATH, DISTRIBUTION_PATH, SELL_FORECAST_PATH } from '../views/GroupIndustry/projectCockpitFixtures'
import { flushPromises } from '@vue/test-utils'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function mountFlowData(financesOpenAtMount: boolean, refreshCardDetail: () => Promise<void>[] = () => [], project = nyxProject('draft')) {
  return mountComposable(() => useGroupIndustryDetailFlowData({
    projectId: ref(PROJECT_ID),
    project: ref(project),
    refreshCardDetail,
    financesOpenAtMount,
  })).result
}

function mountFlowDataWithHandles() {
  const projectId = ref(PROJECT_ID)
  const { result, wrapper } = mountComposable(() => useGroupIndustryDetailFlowData({
    projectId,
    project: ref(nyxProject('draft')),
    refreshCardDetail: () => [],
    financesOpenAtMount: false,
  }))
  return { flow: result, projectId, wrapper }
}

function requestedPaths(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(([path]) => path)
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue([])
  localStorage.clear()
})

describe('useGroupIndustryDetailFlowData', () => {
  it('reads nothing before the primary reads started the secondary ones', () => {
    const flow = mountFlowData(false)

    expect(flow.refreshFlow(PROJECT_ID)).toEqual([])
    expect(vi.mocked(apiRequest)).not.toHaveBeenCalled()
  })

  it('loads the flow reads once and flags the flow as loaded', async () => {
    const flow = mountFlowData(false)
    expect(flow.flowLoaded.value).toBe(false)

    flow.startSecondaryReads(PROJECT_ID)
    flow.startSecondaryReads(PROJECT_ID)
    await flushPromises()

    expect(flow.flowLoaded.value).toBe(true)
    expect(requestedPaths().filter(path => path === PLACE_ACTIONS_PATH)).toHaveLength(1)
    expect(requestedPaths()).toContain(SALES_PATH)
  })

  it('reads the sell forecast along with the other secondary reads, once', async () => {
    const flow = mountFlowData(false)

    flow.startSecondaryReads(PROJECT_ID)
    await flushPromises()

    expect(requestedPaths().filter(path => path === SELL_FORECAST_PATH)).toHaveLength(1)
  })

  it('reads no sell forecast for a project used personally', async () => {
    const flow = mountFlowData(false, () => [], nyxProject('draft', 'owner', { personalUse: true }))

    flow.startSecondaryReads(PROJECT_ID)
    await flushPromises()

    expect(requestedPaths()).not.toContain(SELL_FORECAST_PATH)
  })

  it('leaves the sales and the distribution to the finances section when it is open at mount', async () => {
    const flow = mountFlowData(true)

    flow.startSecondaryReads(PROJECT_ID)
    await flushPromises()

    expect(requestedPaths()).toContain(PLACE_ACTIONS_PATH)
    expect(requestedPaths()).not.toContain(SALES_PATH)
    expect(requestedPaths()).not.toContain(DISTRIBUTION_PATH)
  })

  it('refreshes the open card detail along with the reads', async () => {
    const refreshCardDetail = vi.fn(() => [Promise.resolve()])
    const flow = mountFlowData(false, refreshCardDetail)
    flow.startSecondaryReads(PROJECT_ID)
    await flushPromises()
    refreshCardDetail.mockClear()

    await Promise.all(flow.refreshFlow(PROJECT_ID))
    expect(refreshCardDetail).toHaveBeenCalledTimes(1)

    await Promise.all(flow.refreshFlow(PROJECT_ID, []))
    expect(refreshCardDetail).toHaveBeenCalledTimes(1)
  })

  it('reads the id it is given, not the route id at the time the reads start', async () => {
    const { flow, projectId } = mountFlowDataWithHandles()
    projectId.value = undefined as never

    flow.startSecondaryReads(PROJECT_ID)
    await flushPromises()

    expect(requestedPaths()).toContain(PLACE_ACTIONS_PATH)
    expect(requestedPaths().filter(path => path.includes('undefined'))).toEqual([])
  })

  it('sends no read when the page is left before the secondary reads start', async () => {
    const { flow, wrapper } = mountFlowDataWithHandles()
    wrapper.unmount()

    flow.startSecondaryReads(PROJECT_ID)
    await flushPromises()

    expect(requestedPaths()).toEqual([])
  })

  it('stores the collapsed state of the transport section per project', () => {
    const flow = mountFlowData(false)
    expect(flow.transportCollapsed.value).toBe(false)

    flow.toggleTransport()

    expect(flow.transportCollapsed.value).toBe(true)
    expect(localStorage.getItem(transportCollapsedStorageKey(PROJECT_ID))).not.toBeNull()
  })
})
