import { reactive, ref } from 'vue'
import type { LocationQuery } from 'vue-router'
import { useGroupIndustryDetailContribute } from '@/composables/useGroupIndustryDetailContribute'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useSyncStore } from '@/stores/sync'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'
import { bomLine, PROJECT_ID, PROJECT_PATH } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

const route = reactive<{ query: LocationQuery }>({ query: {} })
const routerReplace = vi.fn()

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace: routerReplace })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const TRITANIUM_LINE = bomLine({ id: 'line-tritanium', typeId: 34, typeName: 'Tritanium' })
const BOM_PATH = `${PROJECT_PATH}/bom`

function mountContribute(activeTab: ProjectDetailTab | null = null) {
  const loadCockpit = vi.fn(async () => undefined)
  const { result } = mountComposable(() => {
    useGroupProjectStore().bomItems = [TRITANIUM_LINE]
    return useGroupIndustryDetailContribute({ projectId: ref(PROJECT_ID), activeTab: ref(activeTab), loadCockpit })
  })
  return { contribute: result, loadCockpit }
}

function requestedPaths(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(([path]) => path)
}

beforeEach(() => {
  route.query = {}
  routerReplace.mockReset()
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue([])
})

describe('useGroupIndustryDetailContribute', () => {
  it('opens the contribute modal on the chosen line', () => {
    const { contribute } = mountContribute()

    contribute.openContributeModal(TRITANIUM_LINE)

    expect(contribute.showContributeModal.value).toBe(true)
    expect(contribute.prefilledBomItem.value).toEqual(TRITANIUM_LINE)
  })

  it('opens the modal on the line of the query and removes the query parameter', () => {
    route.query = { contribute: TRITANIUM_LINE.id, tab: 'bom' }
    const { contribute } = mountContribute()

    contribute.openContributionOfQuery()

    expect(contribute.prefilledBomItem.value).toEqual(TRITANIUM_LINE)
    expect(routerReplace).toHaveBeenCalledWith({ query: { tab: 'bom' } })
  })

  it('leaves the modal closed when the query line is unknown', () => {
    route.query = { contribute: 'unknown-line' }
    const { contribute } = mountContribute()

    contribute.openContributionOfQuery()

    expect(contribute.showContributeModal.value).toBe(false)
  })

  it('ignores a route without contribute parameter', () => {
    const { contribute } = mountContribute()

    contribute.openContributionOfQuery()

    expect(routerReplace).not.toHaveBeenCalled()
  })

  it('closes the modal and refetches the project when no live connection is open', () => {
    const { contribute, loadCockpit } = mountContribute()
    contribute.openContributeModal()

    contribute.onContributionSubmitted()

    expect(contribute.showContributeModal.value).toBe(false)
    expect(requestedPaths()).toContain(BOM_PATH)
    expect(loadCockpit).toHaveBeenCalledWith(PROJECT_ID)
  })

  it('closes the modal and leaves the refetch to the live connection when it is open', () => {
    const { contribute, loadCockpit } = mountContribute()
    useSyncStore().isConnected = true
    contribute.openContributeModal()

    contribute.onContributionSubmitted()

    expect(contribute.showContributeModal.value).toBe(false)
    expect(vi.mocked(apiRequest)).not.toHaveBeenCalled()
    expect(loadCockpit).not.toHaveBeenCalled()
  })
})
