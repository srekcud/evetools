import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectSetup from '@/views/GroupIndustry/ProjectSetup.vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupMemberRole, GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'
import { projectWorkStations, requestsOf, setupPlanReads, sourcingDecisions } from '../../projectSetupFixtures'
import { nyxProject, PROJECT_ID, PROJECT_PATH } from './projectCockpitFixtures'

const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: PROJECT_ID }, query: {} })
const push = vi.fn()
const replace = vi.fn()

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push, replace })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SETUP_READS_PATH = `${PROJECT_PATH}/plan-reads?parts=workStations,sourcingDecisions`
const STATIONS_READS_PATH = `${PROJECT_PATH}/plan-reads?parts=workStations`

let releaseProjectDetail: () => void = () => {}

function answerWithSlowProjectDetail(detail: GroupProject): void {
  const detailAnswered = new Promise<void>(resolve => {
    releaseProjectDetail = resolve
  })
  vi.mocked(apiRequest).mockImplementation((async (path: string, options?: { method?: string }) => {
    if (options?.method !== undefined) return {}
    if (path === PROJECT_PATH) {
      await detailAnswered
      return detail
    }
    if (path === SETUP_READS_PATH) return setupPlanReads({ workStations: projectWorkStations(), sourcingDecisions: sourcingDecisions(1000) })
    if (path === STATIONS_READS_PATH) return setupPlanReads({ workStations: projectWorkStations() })
    if (path === `${PROJECT_PATH}/work-stations`) return projectWorkStations()
    if (path.startsWith(`${PROJECT_PATH}/sourcing-decisions`)) return sourcingDecisions(1000)
    return []
  }) as never)
}

function knownByTheList(status: GroupProjectStatus, myRole: GroupMemberRole): GroupProject {
  const project = nyxProject(status, myRole, { blacklistTypeIds: [] })
  useGroupProjectStore().myProjects = [project]
  return project
}

function mountSetup(): void {
  mount(ProjectSetup, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, IndustryModuleTabs: true, teleport: true, LoadingSpinner: true },
    },
  })
}

function readsSoFar(): string[] {
  return requestsOf(vi.mocked(apiRequest)).filter(request => request.method === 'GET').map(request => request.path)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.params = { id: PROJECT_ID }
  route.query = {}
  push.mockReset()
  replace.mockReset()
  vi.mocked(apiRequest).mockReset()
})

describe('ProjectSetup early reads', () => {
  it('reads the work stations and the sourcing decisions of a project just created by its owner without waiting for the project detail', async () => {
    answerWithSlowProjectDetail(knownByTheList('draft', 'owner'))

    mountSetup()
    await flushPromises()

    expect(readsSoFar()).toEqual([PROJECT_PATH, SETUP_READS_PATH])
    releaseProjectDetail()
    await flushPromises()
  })

  it('reads only the work stations without waiting when the setup edits the stations of a started project', async () => {
    route.query = { edit: 'stations' }
    answerWithSlowProjectDetail(knownByTheList('in_progress', 'admin'))

    mountSetup()
    await flushPromises()

    expect(readsSoFar()).toEqual([PROJECT_PATH, STATIONS_READS_PATH])
    releaseProjectDetail()
    await flushPromises()
  })

  it('waits for the project detail before reading when the list knows the project only as a member', async () => {
    answerWithSlowProjectDetail(knownByTheList('draft', 'member'))

    mountSetup()
    await flushPromises()

    expect(readsSoFar()).toEqual([PROJECT_PATH])
    releaseProjectDetail()
    await flushPromises()
  })

  it('waits for the project detail before reading when the list does not know the project', async () => {
    answerWithSlowProjectDetail(nyxProject('draft', 'owner', { blacklistTypeIds: [] }))

    mountSetup()
    await flushPromises()

    expect(readsSoFar()).toEqual([PROJECT_PATH])
    releaseProjectDetail()
    await flushPromises()
    expect(readsSoFar()).toEqual([PROJECT_PATH, SETUP_READS_PATH])
  })
})
