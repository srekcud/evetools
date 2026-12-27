import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import { apiRequest } from '@/services/api'
import { useSyncStore, type GroupProjectEvent } from '@/stores/sync'
import type { PlacedAction } from '@/stores/group-industry/types'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'
import {
  callsTo,
  cockpitOf,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  PLACE_ACTIONS_PATH,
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

const REFRESH_PATH = `${PROJECT_PATH}/structure-access/refresh`
const BUTTON = '[data-testid="todo-access-check"]'

const syncEvent = ref<GroupProjectEvent | null>(null)

function launchWith(access: PlacedAction['access']): PlacedAction {
  return placedAction({ id: 'launch-1', code: 'launch_job', place: AZBEL_PLACE, typeId: 11_176, typeName: 'Nomad', quantity: 1, access })
}

function mountProject(role: 'owner' | 'member', placeActions: PlacedAction[]) {
  route.query = {}
  return mountCockpitDetail({
    project: nyxProject('in_progress', role),
    cockpit: cockpitOf('in_progress', nextAction({ code: 'record_sale', tab: 'sales', quantity: 40 })),
    placeActions,
  })
}

function refreshCalls(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint, options]) => endpoint === REFRESH_PATH && options?.method === 'POST').length
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  syncEvent.value = null
  vi.spyOn(useSyncStore(), 'getGroupProjectEvent').mockImplementation(() => syncEvent.value)
  vi.mocked(apiRequest).mockReset()
})

describe('group project detail access check', () => {
  it('shows the button to the owner on a station with an unknown access', async () => {
    const wrapper = await mountProject('owner', [launchWith('unknown')])

    expect(wrapper.find(BUTTON).exists()).toBe(true)
  })

  it('shows no button when every access is granted', async () => {
    const wrapper = await mountProject('owner', [launchWith('granted')])

    expect(wrapper.find(BUTTON).exists()).toBe(false)
  })

  it('hides the button from a member who does not manage the project', async () => {
    const wrapper = await mountProject('member', [launchWith('unknown')])

    expect(wrapper.find(BUTTON).exists()).toBe(false)
  })

  it('posts the refresh once on click, then waits and reads the actions again on the event', async () => {
    const wrapper = await mountProject('owner', [launchWith('unknown')])
    const readsAtMount = callsTo(PLACE_ACTIONS_PATH)

    await wrapper.get(BUTTON).trigger('click')
    await flushPromises()
    const whileWaiting = { posts: refreshCalls(), label: wrapper.get(BUTTON).text(), disabled: wrapper.get(BUTTON).attributes('disabled') !== undefined, reads: callsTo(PLACE_ACTIONS_PATH) - readsAtMount }

    syncEvent.value = { action: 'structure_access_changed', data: null, timestamp: '2026-12-27T09:00:00+00:00' }
    await flushPromises()

    expect(whileWaiting).toEqual({ posts: 1, label: 'Check pending', disabled: true, reads: 0 })
    expect(callsTo(PLACE_ACTIONS_PATH) - readsAtMount).toBe(1)
    expect(wrapper.get(BUTTON).text()).toBe('Check access')
    expect(wrapper.get(BUTTON).attributes('disabled')).toBeUndefined()
  })
})
