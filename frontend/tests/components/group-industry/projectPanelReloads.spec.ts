import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { ref } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MaterialSourcing from '@/components/group-industry/MaterialSourcing.vue'
import ProjectCourier from '@/components/group-industry/ProjectCourier.vue'
import { GROUP_PROJECT_EVENT_COALESCE_MS } from '@/composables/useCoalescedGroupProjectEvents'
import { apiRequest } from '@/services/api'
import { useSyncStore, type GroupProjectEvent } from '@/stores/sync'
import { readyCourier } from '../../courierFixtures'
import { projectMaterialSourcing, TRITANIUM_AT_JITA } from '../../materialSourcingRows'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-ishtar-batch'
const OTHER_PROJECT_ID = 'project-drake-batch'
const SOURCING_PATH = `/industry/projects/${PROJECT_ID}/material-sourcing`
const COURIER_PATH = `/industry/projects/${PROJECT_ID}/courier`

const projectEvents = ref<Record<string, GroupProjectEvent>>({})
let visibility: 'visible' | 'hidden'

function readsOf(path: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === path).length
}

function publish(action: string): void {
  projectEvents.value = { ...projectEvents.value, [PROJECT_ID]: { action, data: null, timestamp: '2026-12-30T10:00:00+00:00' } }
}

function jobDelivered(projectId: string, timestamp: string) {
  return {
    syncType: 'industry-project',
    status: 'notification' as never,
    progress: null,
    message: 'Ishtar job delivered',
    data: { projectId },
    timestamp,
  }
}

async function mountPanel(panel: typeof MaterialSourcing | typeof ProjectCourier) {
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint === SOURCING_PATH) return projectMaterialSourcing(PROJECT_ID, [TRITANIUM_AT_JITA])
    if (endpoint === COURIER_PATH) return readyCourier(PROJECT_ID)
    return undefined
  }) as never)
  setActivePinia(createPinia())
  const syncStore = useSyncStore()
  vi.spyOn(syncStore, 'getGroupProjectEvent').mockImplementation(projectId => projectEvents.value[projectId] ?? null)
  mount(panel, {
    props: { projectId: PROJECT_ID },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
  await flushPromises()
  return syncStore
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] })
  vi.mocked(apiRequest).mockReset()
  projectEvents.value = {}
  visibility = 'visible'
  vi.spyOn(document, 'visibilityState', 'get').mockImplementation(() => visibility)
})

afterEach(() => {
  vi.useRealTimers()
  vi.restoreAllMocks()
})

describe('project panels reload only for the events that change them', () => {
  it('does not read the sourcing panel again on a sale and reads it once when a contribution is approved', async () => {
    await mountPanel(MaterialSourcing)
    const readsAtMount = readsOf(SOURCING_PATH)

    publish('sale_recorded')
    await vi.advanceTimersByTimeAsync(0)
    const readsAfterSale = readsOf(SOURCING_PATH)
    publish('contribution_approved')
    await vi.advanceTimersByTimeAsync(0)

    expect({ readsAtMount, readsAfterSale, readsAfterApproval: readsOf(SOURCING_PATH) }).toEqual({
      readsAtMount: 1,
      readsAfterSale: 1,
      readsAfterApproval: 2,
    })
  })

  it('reads the courier panel at once for a group event and waits for the end of the window to read for the job synchronisation that follows', async () => {
    const syncStore = await mountPanel(ProjectCourier)
    const readsAtMount = readsOf(COURIER_PATH)

    publish('line_reserved')
    await vi.advanceTimersByTimeAsync(0)
    const readsAfterEvent = readsOf(COURIER_PATH)
    syncStore.syncStatus['industry-project'] = jobDelivered(PROJECT_ID, '2026-12-30T10:00:01+00:00')
    await vi.advanceTimersByTimeAsync(0)
    const readsInsideWindow = readsOf(COURIER_PATH)
    await vi.advanceTimersByTimeAsync(GROUP_PROJECT_EVENT_COALESCE_MS)

    expect({ readsAtMount, readsAfterEvent, readsInsideWindow, readsAtWindowEnd: readsOf(COURIER_PATH) }).toEqual({
      readsAtMount: 1,
      readsAfterEvent: 2,
      readsInsideWindow: 2,
      readsAtWindowEnd: 3,
    })
  })

  it('does not read the sourcing panel again for the job synchronisation of another project', async () => {
    const syncStore = await mountPanel(MaterialSourcing)

    syncStore.syncStatus['industry-project'] = jobDelivered(OTHER_PROJECT_ID, '2026-12-30T10:00:01+00:00')
    await vi.advanceTimersByTimeAsync(GROUP_PROJECT_EVENT_COALESCE_MS)

    expect(readsOf(SOURCING_PATH)).toBe(1)
  })

  it('reads the courier panel only once when the tab becomes visible again after three job synchronisations of its project', async () => {
    const syncStore = await mountPanel(ProjectCourier)
    visibility = 'hidden'

    for (const second of ['01', '02', '03']) {
      syncStore.syncStatus['industry-project'] = jobDelivered(PROJECT_ID, `2026-12-30T10:00:${second}+00:00`)
      await vi.advanceTimersByTimeAsync(0)
    }
    const readsWhileHidden = readsOf(COURIER_PATH)
    visibility = 'visible'
    document.dispatchEvent(new Event('visibilitychange'))
    await vi.advanceTimersByTimeAsync(0)

    expect({ readsWhileHidden, readsAfterVisible: readsOf(COURIER_PATH) }).toEqual({ readsWhileHidden: 1, readsAfterVisible: 2 })
  })
})
