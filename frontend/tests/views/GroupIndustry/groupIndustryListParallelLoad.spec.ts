import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import GroupIndustryList from '@/views/GroupIndustry/GroupIndustryList.vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject, ProjectOverview } from '@/stores/group-industry/types'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: {}, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const LIST_URL = '/industry/projects'
const AVAILABLE_URL = '/industry/projects/available'
const OVERVIEW_URL = '/industry/projects/overview'
const PROJECT_READ_URLS = [LIST_URL, AVAILABLE_URL, OVERVIEW_URL]

const ISHTAR_PROJECT = {
  id: 'project-ishtar',
  name: 'Ishtar batch',
  status: 'in_progress',
  items: [{ typeId: 12005, typeName: 'Ishtar', meLevel: 10, teLevel: 20, runs: 100 }],
  ownerCharacterName: 'Aria Solberg',
  myRole: 'owner',
  myStatus: 'accepted',
} as unknown as GroupProject

const HECATE_PROJECT = {
  id: 'project-hecate',
  name: 'Hecate batch',
  status: 'published',
  items: [{ typeId: 35683, typeName: 'Hecate', meLevel: 8, teLevel: 16, runs: 40 }],
  ownerCharacterName: 'Corin Vale',
  myRole: null,
  myStatus: null,
} as unknown as GroupProject

const ISHTAR_OVERVIEW: ProjectOverview = {
  projectId: 'project-ishtar',
  myRole: 'owner',
  ownerName: 'Aria Solberg',
  team: [{ name: 'Brann Holt', role: 'member' }],
  flow: { toBring: 4, onSite: 2, inProduction: 6, out: 1, done: 0 },
  flowReason: null,
  flowUnknown: 0,
  awaited: [{ name: 'Brann Holt', mine: false, count: 2 }],
}

interface Deferred<T> {
  promise: Promise<T>
  resolve: (value: T) => void
  reject: (reason: Error) => void
}

function deferred<T>(): Deferred<T> {
  let resolve!: (value: T) => void
  let reject!: (reason: Error) => void
  const promise = new Promise<T>((res, rej) => {
    resolve = res
    reject = rej
  })
  return { promise, resolve, reject }
}

function answerWith(responses: Record<string, () => Promise<unknown>>): void {
  vi.mocked(apiRequest).mockImplementation((async (url: string) => {
    const response = responses[url]
    return response ? response() : []
  }) as never)
}

function readsOf(url: string): number {
  return vi.mocked(apiRequest).mock.calls.filter(([requested]) => requested === url).length
}

function mountList(): VueWrapper {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(GroupIndustryList, {
    global: {
      plugins: [i18n],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        LoadingSpinner: true,
        ProjectKpiCards: true,
        UnassignedJobsPanel: true,
        NewProjectModal: true,
        LineRentalModal: true,
        AvailableProjectCard: true,
      },
    },
  })
}

function retryButton(wrapper: VueWrapper) {
  return wrapper.findAll('button').filter(button => button.text() === en.common.actions.retry)[0]
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

describe('GroupIndustryList parallel load of the projects tab', () => {
  it('requests the list, the available projects and the overview before the first one is answered and keeps the skeleton until the three are done', async () => {
    const list = deferred<GroupProject[]>()
    const available = deferred<GroupProject[]>()
    const overview = deferred<ProjectOverview[]>()
    answerWith({
      [LIST_URL]: () => list.promise,
      [AVAILABLE_URL]: () => available.promise,
      [OVERVIEW_URL]: () => overview.promise,
    })

    const wrapper = mountList()
    await flushPromises()

    expect(PROJECT_READ_URLS.map(readsOf)).toEqual([1, 1, 1])
    expect(wrapper.find('[data-testid="skeleton-row"]').exists()).toBe(true)

    list.resolve([ISHTAR_PROJECT])
    available.resolve([HECATE_PROJECT])
    await flushPromises()

    expect(wrapper.find('[data-testid="skeleton-row"]').exists()).toBe(true)

    overview.resolve([ISHTAR_OVERVIEW])
    await flushPromises()

    expect(wrapper.find('[data-testid="skeleton-row"]').exists()).toBe(false)
    expect(wrapper.find('tr[data-project="project-ishtar"]').exists()).toBe(true)
  })

  it('shows the error of the list and keeps the available projects and the overview when only the list fails', async () => {
    answerWith({
      [LIST_URL]: () => Promise.reject(new Error('Projects list unavailable')),
      [AVAILABLE_URL]: () => Promise.resolve([HECATE_PROJECT]),
      [OVERVIEW_URL]: () => Promise.resolve([ISHTAR_OVERVIEW]),
    })

    const wrapper = mountList()
    await flushPromises()

    expect(wrapper.find('p.text-red-400').text()).toBe('Projects list unavailable')
    const store = useGroupProjectStore()
    expect(store.availableProjects.map(project => project.id)).toEqual(['project-hecate'])
    expect(store.projectOverviews.map(entry => entry.projectId)).toEqual(['project-ishtar'])
  })

  it('shows the error of the list rather than the one of the available projects when both fail', async () => {
    answerWith({
      [LIST_URL]: () => Promise.reject(new Error('Projects list unavailable')),
      [AVAILABLE_URL]: () => Promise.reject(new Error('Available projects unavailable')),
      [OVERVIEW_URL]: () => Promise.resolve([ISHTAR_OVERVIEW]),
    })

    const wrapper = mountList()
    await flushPromises()

    expect(wrapper.find('p.text-red-400').text()).toBe('Projects list unavailable')
  })

  it('shows the error of the available projects when only they fail', async () => {
    answerWith({
      [LIST_URL]: () => Promise.resolve([ISHTAR_PROJECT]),
      [AVAILABLE_URL]: () => Promise.reject(new Error('Available projects unavailable')),
      [OVERVIEW_URL]: () => Promise.resolve([ISHTAR_OVERVIEW]),
    })

    const wrapper = mountList()
    await flushPromises()

    expect(wrapper.find('p.text-red-400').text()).toBe('Available projects unavailable')
  })

  it('requests the three reads again at once when the retry button is clicked', async () => {
    answerWith({ [LIST_URL]: () => Promise.reject(new Error('Projects list unavailable')) })
    const wrapper = mountList()
    await flushPromises()
    expect(PROJECT_READ_URLS.map(readsOf)).toEqual([1, 1, 1])

    const list = deferred<GroupProject[]>()
    const available = deferred<GroupProject[]>()
    const overview = deferred<ProjectOverview[]>()
    answerWith({
      [LIST_URL]: () => list.promise,
      [AVAILABLE_URL]: () => available.promise,
      [OVERVIEW_URL]: () => overview.promise,
    })
    await retryButton(wrapper)?.trigger('click')
    await flushPromises()

    expect(PROJECT_READ_URLS.map(readsOf)).toEqual([2, 2, 2])
    expect(wrapper.find('[data-testid="skeleton-row"]').exists()).toBe(true)
  })

  it('shows my projects without waiting for the available ones', async () => {
    answerWith({
      [LIST_URL]: () => Promise.resolve([ISHTAR_PROJECT]),
      [AVAILABLE_URL]: () => new Promise(() => {}),
      [OVERVIEW_URL]: () => Promise.resolve([ISHTAR_OVERVIEW]),
    })

    const wrapper = mountList()
    await flushPromises()

    expect(wrapper.find('[data-testid="skeleton-row"]').exists()).toBe(false)
    expect(wrapper.find('tr[data-project="project-ishtar"]').exists()).toBe(true)
  })
})
