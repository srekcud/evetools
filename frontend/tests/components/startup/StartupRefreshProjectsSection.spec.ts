import { nextTick } from 'vue'
import { enableAutoUnmount, mount } from '@vue/test-utils'
import type { Pinia } from 'pinia'
import StartupRefreshScreen from '@/components/startup/StartupRefreshScreen.vue'
import { useStartupRefreshStore } from '@/stores/startupRefresh'
import { PRELOAD_PROJECTS_STORAGE_KEY } from '@/utils/startupPreloadPreference'
import { activeProjects, HAMMERHEAD_ID, installProjectBackend, ISHTAR_ID, PROJECTS_PATH, projectOf, RAVEN_ID, type ProjectBackend } from '../../projectPreloadHarness'
import { connectedSyncStore, installMercure, messagesFor, receiveSyncEvent, sync } from '../../startupRefreshHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

let pinia: Pinia
let backend: ProjectBackend

function mountScreen(locale: 'en' | 'fr') {
  return mount(StartupRefreshScreen, { attachTo: document.body, global: { plugins: [pinia, messagesFor(locale)] } })
}

function projectRowText(wrapper: ReturnType<typeof mountScreen>, projectId: string): string {
  return wrapper.get(`[data-testid="startup-refresh-project-${projectId}"]`).text()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem(PRELOAD_PROJECTS_STORAGE_KEY, 'true')
  pinia = installMercure()
  backend = installProjectBackend(activeProjects())
  backend.startup = { applies: true, syncs: [sync('character-assets', 'started', 1, null)] }
})

afterEach(() => {
  vi.unstubAllGlobals()
  localStorage.clear()
  document.body.innerHTML = ''
})

describe('startup refresh screen, active projects section', () => {
  it('shows an Active projects section under the syncs with one line per project and its state, a failed project included', async () => {
    backend.projects = [...activeProjects().slice(0, 2), projectOf(RAVEN_ID, 'Raven batch')]
    backend.failing.add(`${PROJECTS_PATH}/${HAMMERHEAD_ID}/bom`)
    backend.hold(`${PROJECTS_PATH}/${RAVEN_ID}`)
    await connectedSyncStore()
    const store = useStartupRefreshStore()
    await store.start()
    await vi.waitFor(() => expect(store.projectRows.map(row => row.state)).toEqual(['loaded', 'failed', 'running']))

    const wrapper = mountScreen('fr')

    const section = wrapper.get('[data-testid="startup-refresh-projects"]')
    expect(section.get('[data-testid="startup-refresh-projects-title"]').text()).toBe('Projets actifs')
    expect(projectRowText(wrapper, ISHTAR_ID)).toContain('Ishtar batch')
    expect(projectRowText(wrapper, ISHTAR_ID)).toContain('chargé')
    expect(projectRowText(wrapper, HAMMERHEAD_ID)).toContain('Hammerhead batch')
    expect(projectRowText(wrapper, HAMMERHEAD_ID)).toContain('échec')
    expect(projectRowText(wrapper, RAVEN_ID)).toContain('Raven batch')
    expect(projectRowText(wrapper, RAVEN_ID)).toContain('en cours')
    const syncRow = wrapper.get('[data-testid="startup-refresh-row-character-assets"]')
    expect(syncRow.element.compareDocumentPosition(section.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('says there is no active project when the list holds only completed projects', async () => {
    backend.projects = [projectOf('project-old', 'Old batch', { status: 'completed' })]
    await connectedSyncStore()
    const store = useStartupRefreshStore()
    await store.start()
    await vi.waitFor(() => expect(store.projectsShown).toBe(true))

    const wrapper = mountScreen('en')

    expect(wrapper.get('[data-testid="startup-refresh-projects-title"]').text()).toBe('Active projects')
    expect(wrapper.get('[data-testid="startup-refresh-projects-empty"]').text()).toBe('No active project')
    expect(wrapper.find('[data-testid^="startup-refresh-project-project-"]').exists()).toBe(false)
  })

  it('shows a failed Active projects line when the list cannot be read, without holding the screen once the syncs are done', async () => {
    backend.failing.add(PROJECTS_PATH)
    await connectedSyncStore()
    const store = useStartupRefreshStore()
    await store.start()
    await vi.waitFor(() => expect(store.projectListFailed).toBe(true))

    const wrapper = mountScreen('fr')
    const failedLine = wrapper.get('[data-testid="startup-refresh-projects-list-failed"]').text()
    await receiveSyncEvent('character-assets', 'completed', 100)
    await nextTick()

    expect(failedLine).toContain('Projets actifs')
    expect(failedLine).toContain('échec')
    expect(wrapper.find('[data-testid="startup-refresh-screen"]').exists()).toBe(false)
  })
})
