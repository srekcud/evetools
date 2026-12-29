import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import GroupIndustryList from '@/views/GroupIndustry/GroupIndustryList.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject, ProjectOverview } from '@/stores/group-industry/types'
import { gatedBackend, type GatedRoutes } from '../../gatedBackend'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: {}, query: {} })

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

const MY_PROJECTS_KEY = '/industry/projects'
const OVERVIEWS_KEY = '/industry/projects/overview'
const AVAILABLE_KEY = '/industry/projects/available'
const MARKER = '[data-testid="group-industry-refreshing"]'

function project(id: string, name: string, typeId: number, typeName: string, runs: number): GroupProject {
  return {
    id,
    name,
    status: 'in_progress',
    items: [{ typeId, typeName, meLevel: 10, teLevel: 20, runs }],
    ownerCharacterName: 'Aria Solberg',
    myRole: 'owner',
    myStatus: 'accepted',
  } as unknown as GroupProject
}

function overview(projectId: string, inProduction: number): ProjectOverview {
  return {
    projectId,
    myRole: 'owner',
    ownerName: 'Aria Solberg',
    team: [],
    flow: { toBring: 4, onSite: 2, inProduction, out: 1, done: 0 },
    flowReason: null,
    flowUnknown: 0,
    awaited: [],
  }
}

const ISHTAR = project('project-ishtar', 'Ishtar batch', 12005, 'Ishtar', 100)
const CARACAL = project('project-caracal', 'Caracal batch', 621, 'Caracal', 40)
const RIFTER = project('project-rifter', 'Rifter batch', 587, 'Rifter', 250)
const THORAX = project('project-thorax', 'Thorax batch', 627, 'Thorax', 60)
const KEPT_PROJECTS = [ISHTAR, CARACAL, RIFTER]
const FRESH_PROJECTS = [ISHTAR, CARACAL, RIFTER, THORAX]
const KEPT_OVERVIEWS = [overview('project-ishtar', 6), overview('project-caracal', 3), overview('project-rifter', 9)]
const FRESH_OVERVIEWS = [overview('project-ishtar', 7), overview('project-caracal', 5), overview('project-rifter', 8), overview('project-thorax', 2)]
const KEPT_AVAILABLE = [project('project-vexor', 'Vexor batch', 626, 'Vexor', 30), project('project-omen', 'Omen batch', 2006, 'Omen', 20)]
const FRESH_AVAILABLE = [project('project-vexor', 'Vexor batch', 626, 'Vexor', 30)]

const FRESH_READS: GatedRoutes = url => {
  if (url === `/api${MY_PROJECTS_KEY}`) return { body: FRESH_PROJECTS }
  if (url === `/api${OVERVIEWS_KEY}`) return { body: FRESH_OVERVIEWS }
  if (url === `/api${AVAILABLE_KEY}`) return { body: FRESH_AVAILABLE }
  return undefined
}
const OVERVIEWS_FAILING: GatedRoutes = url => {
  if (url === `/api${OVERVIEWS_KEY}`) return { status: 500 }
  return FRESH_READS(url)
}

let backend: ReturnType<typeof gatedBackend>

function keepEverything(): void {
  rememberAnswer(MY_PROJECTS_KEY, KEPT_PROJECTS)
  rememberAnswer(OVERVIEWS_KEY, KEPT_OVERVIEWS)
  rememberAnswer(AVAILABLE_KEY, KEPT_AVAILABLE)
}

function openList(): VueWrapper {
  const pinia = createPinia()
  setActivePinia(pinia)
  return mount(GroupIndustryList, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        LoadingSpinner: true,
        ProjectKpiCards: true,
        UnassignedJobsPanel: true,
        NewProjectModal: true,
        LineRentalModal: true,
        AvailableProjectCard: true,
        RouterLink: true,
      },
    },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    projectIds: wrapper.findAll('tr[data-project]').map(row => row.attributes('data-project')),
    inProduction: wrapper.findAll('[data-column="inProduction"]').map(cell => cell.text()),
    allCount: wrapper.find('.filter-pill').exists() ? wrapper.get('.filter-pill').text() : null,
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.findComponent(SkeletonRows).exists(),
  }
}

function idsOf(projects: GroupProject[]): string[] {
  return projects.map(kept => kept.id)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  sessionStorage.clear()
  localStorage.clear()
  localStorage.setItem('jwt_token', 'token-a')
  route.query = {}
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('GroupIndustryList kept projects', () => {
  it('shows the kept projects, overviews and available projects with the marker and no skeleton while the server is silent, then the fresh ones without the marker', async () => {
    keepEverything()

    const wrapper = openList()
    await flushPromises()

    expect(shown(wrapper)).toEqual({
      projectIds: ['project-ishtar', 'project-caracal', 'project-rifter'],
      inProduction: ['6', '3', '9'],
      allCount: 'All 3',
      marker: true,
      skeleton: false,
    })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')
    expect(idsOf(useGroupProjectStore().availableProjects)).toEqual(['project-vexor', 'project-omen'])

    await serve(FRESH_READS)

    expect(shown(wrapper)).toEqual({
      projectIds: ['project-ishtar', 'project-caracal', 'project-rifter', 'project-thorax'],
      inProduction: ['7', '5', '8', '2'],
      allCount: 'All 4',
      marker: false,
      skeleton: false,
    })
    expect(idsOf(useGroupProjectStore().availableProjects)).toEqual(['project-vexor'])
  })

  it('sets the overviews error without the kept overviews when their read fails, and keeps nothing for the next visit', async () => {
    keepEverything()
    const wrapper = openList()
    await flushPromises()

    await serve(OVERVIEWS_FAILING)

    const store = useGroupProjectStore()
    expect(store.projectOverviewsError).toBe('API error: 500')
    expect(store.projectOverviews).toEqual([])
    expect(recallAnswer(OVERVIEWS_KEY)).toBeUndefined()
    expect(shown(wrapper)).toEqual({
      projectIds: ['project-ishtar', 'project-caracal', 'project-rifter', 'project-thorax'],
      inProduction: ['?', '?', '?', '?'],
      allCount: 'All 4',
      marker: false,
      skeleton: false,
    })
  })

  it('shows the skeleton without the marker on a first visit and when the kept answers belong to another session, and the kept ones again for their own session', async () => {
    const firstVisit = openList()
    await flushPromises()
    expect(shown(firstVisit)).toEqual({ projectIds: [], inProduction: [], allCount: null, marker: false, skeleton: true })
    firstVisit.unmount()

    keepEverything()
    localStorage.setItem('jwt_token', 'token-b')
    const otherSession = openList()
    await flushPromises()

    expect(shown(otherSession)).toEqual({ projectIds: [], inProduction: [], allCount: null, marker: false, skeleton: true })
    otherSession.unmount()

    localStorage.setItem('jwt_token', 'token-a')
    const sameSession = openList()
    await flushPromises()

    expect(shown(sameSession)).toEqual({
      projectIds: ['project-ishtar', 'project-caracal', 'project-rifter'],
      inProduction: ['6', '3', '9'],
      allCount: 'All 3',
      marker: true,
      skeleton: false,
    })
  })

  it('takes the kept answers out of the store when the page closes before the fresh ones arrive, and keeps them for the next visit', async () => {
    keepEverything()
    const wrapper = openList()
    await flushPromises()
    const store = useGroupProjectStore()
    expect(idsOf(store.myProjects)).toEqual(['project-ishtar', 'project-caracal', 'project-rifter'])

    wrapper.unmount()

    expect(store.myProjects).toEqual([])
    expect(store.availableProjects).toEqual([])
    expect(store.projectOverviews).toEqual([])
    expect(store.isShowingKeptGroupList).toBe(false)
    expect(idsOf(recallAnswer<GroupProject[]>(MY_PROJECTS_KEY) ?? [])).toEqual(['project-ishtar', 'project-caracal', 'project-rifter'])
    expect(recallAnswer(OVERVIEWS_KEY)).toEqual(KEPT_OVERVIEWS)
    expect(idsOf(recallAnswer<GroupProject[]>(AVAILABLE_KEY) ?? [])).toEqual(['project-vexor', 'project-omen'])
  })
})
