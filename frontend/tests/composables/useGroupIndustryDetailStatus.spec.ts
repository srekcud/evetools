import { ref } from 'vue'
import { flushPromises } from '@vue/test-utils'
import { useGroupIndustryDetailStatus } from '@/composables/useGroupIndustryDetailStatus'
import { apiRequest } from '@/services/api'
import type { GroupProject } from '@/stores/group-industry/types'
import type { ProjectDetailTab } from '@/views/GroupIndustry/projectDetailTabs'
import { PROJECTS_HOME } from '@/views/GroupIndustry/projectsHome'
import { nyxProject, PROJECT_ID, PROJECT_PATH } from '../views/GroupIndustry/projectCockpitFixtures'
import { mountComposable } from './mountComposable'

const routerPush = vi.fn()

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRouter: (() => ({ push: routerPush })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function mountStatus(project: GroupProject) {
  const activeTab = ref<ProjectDetailTab | null>(null)
  const loadCockpit = vi.fn(async () => undefined)
  const { result } = mountComposable(() => useGroupIndustryDetailStatus({ projectId: ref(PROJECT_ID), project: ref(project), activeTab, loadCockpit }))
  return { status: result, activeTab, loadCockpit }
}

function sentStatusPatch(): Record<string, unknown> | null {
  const call = vi.mocked(apiRequest).mock.calls.find(([path, options]) => path === PROJECT_PATH && options?.method === 'PATCH')
  return call === undefined ? null : JSON.parse(String(call[1]?.body))
}

beforeEach(() => {
  routerPush.mockReset()
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue({})
})

describe('useGroupIndustryDetailStatus', () => {
  it('offers the next statuses of the project', () => {
    const { status } = mountStatus(nyxProject('draft'))

    expect(status.nextStatuses.value).toContain('published')
  })

  it('asks for a confirmation before starting a draft project', () => {
    const { status } = mountStatus(nyxProject('draft'))

    status.requestNextStatus('in_progress')

    expect(status.showStartConfirm.value).toBe(true)
    expect(sentStatusPatch()).toBeNull()
  })

  it('asks for a confirmation before selling', () => {
    const { status } = mountStatus(nyxProject('in_progress'))

    status.requestNextStatus('selling')

    expect(status.showSellingConfirm.value).toBe(true)
    expect(sentStatusPatch()).toBeNull()
  })

  it('reads the settlement and asks for a confirmation before completing', () => {
    const { status } = mountStatus(nyxProject('selling'))

    status.requestNextStatus('completed')

    expect(status.showCompleteConfirm.value).toBe(true)
    expect(vi.mocked(apiRequest).mock.calls.map(([path]) => path)).toContain(`${PROJECT_PATH}/settlement`)
  })

  it('advances the status at once when no confirmation is needed', async () => {
    const { status } = mountStatus(nyxProject('draft'))

    status.requestNextStatus('published')
    await flushPromises()

    expect(sentStatusPatch()).toEqual({ status: 'published' })
  })

  it('closes the confirmation, opens the finances and refetches the cockpit once the project is completed', async () => {
    const { status, activeTab, loadCockpit } = mountStatus(nyxProject('selling'))
    status.requestNextStatus('completed')

    await status.advanceStatus()

    expect(sentStatusPatch()).toEqual({ status: 'completed' })
    expect(status.showCompleteConfirm.value).toBe(false)
    expect(activeTab.value).toBe('distribution')
    expect(loadCockpit).toHaveBeenCalledWith(PROJECT_ID)
    expect(status.isAdvancingStatus.value).toBe(false)
  })

  it('keeps the confirmation open and shows the error when the status change fails', async () => {
    vi.mocked(apiRequest).mockImplementation(async (path: string, options?: RequestInit) => {
      if (path === PROJECT_PATH && options?.method === 'PATCH') throw new Error('not allowed')
      return {}
    })
    const { status } = mountStatus(nyxProject('in_progress'))
    status.requestNextStatus('selling')

    await status.advanceStatus()

    expect(status.showSellingConfirm.value).toBe(true)
    expect(status.statusError.value).toBe('not allowed')
    expect(status.headerStatusError.value).toBeNull()
  })

  it('shows the status error in the header when no confirmation is open', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('not allowed'))
    const { status } = mountStatus(nyxProject('draft'))

    status.requestNextStatus('published')
    await flushPromises()

    expect(status.headerStatusError.value).toBe('not allowed')
  })

  it('goes back to the projects home after deleting the project', async () => {
    const { status } = mountStatus(nyxProject('draft'))

    await status.handleDeleteProject()

    expect(vi.mocked(apiRequest)).toHaveBeenCalledWith(PROJECT_PATH, { method: 'DELETE' })
    expect(routerPush).toHaveBeenCalledWith(PROJECTS_HOME)
    expect(status.isDeleting.value).toBe(false)
  })

  it('stays on the project when the deletion fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('cannot delete'))
    const { status } = mountStatus(nyxProject('draft'))

    await status.handleDeleteProject()

    expect(routerPush).not.toHaveBeenCalled()
  })
})
