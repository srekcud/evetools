import { GROUP_PROJECT_EVENT_COALESCE_MS } from '@/composables/useCoalescedGroupProjectEvents'
import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useSyncStore } from '@/stores/sync'
import {
  answerApi,
  callsTo,
  COCKPIT_PATH,
  cockpitOf,
  FLOW_PLAN_READS_PATH,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  PROJECT_ID,
  PROJECT_PATH,
  route,
} from './projectCockpitFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const CONTENT = '[data-testid="project-content"]'
const RELOADED_ENDPOINTS = [PROJECT_PATH, `${PROJECT_PATH}/bom`, COCKPIT_PATH, FLOW_PLAN_READS_PATH]

function answersWith(planStatus: 'ready' | 'computing') {
  const project = { ...nyxProject('in_progress'), planStatus, planError: null }
  return { project, cockpit: cockpitOf('in_progress', nextAction({ code: 'launch_job', tab: 'materials', quantity: 3 })) }
}

function isContentInert(wrapper: VueWrapper): boolean {
  const content = wrapper.find(CONTENT)
  expect(content.exists()).toBe(true)
  return content.element.hasAttribute('inert')
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  setActivePinia(createPinia())
  route.query = {}
  window.HTMLElement.prototype.scrollIntoView = vi.fn()
  vi.mocked(apiRequest).mockReset()
})

describe('project page during a plan computation', () => {
  it('makes the sections of the project inert while computing and leaves the navigation usable', async () => {
    const wrapper = await mountCockpitDetail(answersWith('computing'))

    expect(isContentInert(wrapper)).toBe(true)
    expect(wrapper.find(`${CONTENT} [data-testid^="project-section-"]`).exists()).toBe(true)
    expect(wrapper.find('button[aria-label="Back"]').element.closest('[inert]')).toBeNull()
    expect(wrapper.find('industry-module-tabs-stub').element.closest('[inert]')).toBeNull()
  })

  it('shows the computation banner above the inert content', async () => {
    const wrapper = await mountCockpitDetail(answersWith('computing'))
    const banner = wrapper.find('[data-testid="project-plan-banner"]')

    expect(banner.exists()).toBe(true)
    expect(banner.element.closest('[inert]')).toBeNull()
  })

  it('leaves the content usable when the plan is ready', async () => {
    const wrapper = await mountCockpitDetail(answersWith('ready'))

    expect(isContentInert(wrapper)).toBe(false)
  })

  it('reads the project, BOM, cockpit and flow again on the industry-project event and releases the content', async () => {
    const wrapper = await mountCockpitDetail(answersWith('computing'))
    const inertBefore = isContentInert(wrapper)
    const readsBefore = RELOADED_ENDPOINTS.map(callsTo)
    answerApi(answersWith('ready'))
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })

    useSyncStore().syncStatus['industry-project'] = {
      syncType: 'industry-project',
      status: 'completed',
      progress: null,
      message: null,
      data: { projectId: PROJECT_ID },
      timestamp: '2026-12-28T10:00:00+00:00',
    }
    await flushPromises()
    await vi.advanceTimersByTimeAsync(GROUP_PROJECT_EVENT_COALESCE_MS)
    await flushPromises()
    vi.useRealTimers()

    expect(RELOADED_ENDPOINTS.map((endpoint, index) => callsTo(endpoint) - readsBefore[index])).toEqual([1, 1, 1, 1])
    expect([inertBefore, isContentInert(wrapper)]).toEqual([true, false])
  })
})
