import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import GroupIndustryDetail from '@/views/GroupIndustry/GroupIndustryDetail.vue'
import { apiRequest } from '@/services/api'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject } from '@/stores/group-industry/types'
import { companionProject } from '../../components/group-industry/companionFixtures'

const CURRENT_ID = 'project-ishtar'
const route = reactive<{ params: Record<string, string>; query: Record<string, string> }>({ params: { id: CURRENT_ID }, query: {} })
const router = vi.hoisted(() => ({ push: vi.fn(), replace: vi.fn() }))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => router) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const TOGGLE = '[data-testid="project-quick-switch-toggle"]'
const CHOICE = '[data-testid="project-quick-switch-choice"]'
const PROJECTS_PATH = '/industry/projects'
const OTHER_ID = 'project-hammerhead'

let servedProjects: GroupProject[]
let projectsFailure: string | null

async function mountDetail(): Promise<VueWrapper> {
  const projectStore = useGroupProjectStore()
  vi.spyOn(projectStore, 'fetchProjectDetail').mockResolvedValue(undefined as never)
  vi.spyOn(projectStore, 'fetchBom').mockResolvedValue(undefined as never)
  vi.spyOn(projectStore, 'fetchCockpit').mockResolvedValue(undefined as never)
  vi.spyOn(useGroupDistributionStore(), 'fetchMembers').mockResolvedValue(undefined as never)
  projectStore.currentProject = companionProject({ id: CURRENT_ID, name: 'Ishtar batch' })
  const wrapper = mount(GroupIndustryDetail, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        teleport: true,
        BomTable: true,
        ContainerBanner: true,
        ProjectCourier: true,
        ContributeModal: true,
        ContributionTable: true,
        FinancialSummary: true,
        DistributionTable: true,
        MemberTable: true,
        PendingRequestsTable: true,
        ShareLinkCard: true,
        LoadingSpinner: true,
        ConfirmModal: true,
      },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  router.push.mockReset()
  servedProjects = [
    companionProject({ id: CURRENT_ID, name: 'Ishtar batch' }),
    companionProject({ id: OTHER_ID, name: 'Hammerhead batch', status: 'published' }),
    companionProject({ id: 'project-done', name: 'Old batch', status: 'completed' }),
  ]
  projectsFailure = null
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === PROJECTS_PATH) {
      if (projectsFailure !== null) throw new Error(projectsFailure)
      return servedProjects
    }
    return {}
  })
})

describe('group project detail quick switch', () => {
  it('lists the ongoing projects of the user next to the project name', async () => {
    const wrapper = await mountDetail()

    await wrapper.get(TOGGLE).trigger('click')

    expect(wrapper.findAll(CHOICE).map(choice => choice.text())).toEqual(['Ishtar batch', 'Hammerhead batch'])
  })

  it('reads the same endpoint as the companion', async () => {
    await mountDetail()

    expect(vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === PROJECTS_PATH)).toHaveLength(1)
  })

  it('opens the chosen project directly', async () => {
    const wrapper = await mountDetail()
    await wrapper.get(TOGGLE).trigger('click')

    await wrapper.findAll(CHOICE)[1].trigger('click')

    expect(router.push).toHaveBeenCalledWith({ name: 'industry-project', params: { id: OTHER_ID } })
  })

  it('keeps the Projects link of the breadcrumb that goes back to the list', async () => {
    const wrapper = await mountDetail()

    const projectsLink = wrapper.findAll('button').find(button => button.text() === 'Projects')
    await projectsLink?.trigger('click')

    expect(projectsLink).toBeDefined()
    expect(router.push).toHaveBeenCalledWith({ name: 'industry-projects' })
  })

  it('has no selector when the shown project is the only ongoing one', async () => {
    servedProjects = [companionProject({ id: CURRENT_ID, name: 'Ishtar batch' })]

    const wrapper = await mountDetail()

    expect(wrapper.find(TOGGLE).exists()).toBe(false)
  })

  it('has no selector, and keeps the page, when the projects cannot be read', async () => {
    projectsFailure = 'Failed to fetch projects'

    const wrapper = await mountDetail()

    expect(wrapper.find(TOGGLE).exists()).toBe(false)
    expect(wrapper.get('[data-testid="project-header-title"]').text()).toBe('Ishtar batch')
  })
})
