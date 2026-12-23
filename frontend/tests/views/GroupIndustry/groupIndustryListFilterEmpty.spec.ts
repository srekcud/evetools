import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { reactive } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import GroupIndustryList from '@/views/GroupIndustry/GroupIndustryList.vue'
import { apiRequest } from '@/services/api'
import type { GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'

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

const GLOBAL_EMPTY_TITLE = 'No projects yet'
const FILTER_EMPTY_TITLE = 'No project matches this filter'
const SHOW_ALL = 'Show all projects'

function project(id: string, status: GroupProjectStatus): GroupProject {
  return { id, status, items: [], myStatus: 'accepted', myRole: 'owner' } as unknown as GroupProject
}

async function mountList(projects: GroupProject[]): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (url: string) => (url === '/industry/projects' ? projects : [])) as never)
  const wrapper = mount(GroupIndustryList, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        LoadingSpinner: true,
        ProjectSummaryBand: true,
        NewProjectModal: true,
        LineRentalModal: true,
        AvailableProjectCard: true,
        ProjectsOverviewTable: { props: ['projects'], template: '<div><div v-for="project in projects" :key="project.id" class="project-card">{{ project.id }}</div></div>' },
      },
    },
  })
  await flushPromises()
  return wrapper
}

function filterPill(wrapper: VueWrapper, label: string) {
  const pill = wrapper.findAll('button.filter-pill').find(candidate => candidate.text().startsWith(label))
  if (pill === undefined) throw new Error(`filter ${label} not found`)
  return pill
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
})

describe('GroupIndustryList empty states', () => {
  it('tells a filter matching nothing apart from having no project, and Show all projects clears the filter', async () => {
    const wrapper = await mountList([project('project-ferox-draft', 'draft')])

    await filterPill(wrapper, en.groupIndustry.status.completed).trigger('click')

    expect(wrapper.text()).toContain(FILTER_EMPTY_TITLE)
    expect(wrapper.text()).not.toContain(GLOBAL_EMPTY_TITLE)
    expect(wrapper.find('.project-card').exists()).toBe(false)

    const showAll = wrapper.findAll('button').find(button => button.text() === SHOW_ALL)
    await showAll?.trigger('click')

    expect(wrapper.text()).not.toContain(FILTER_EMPTY_TITLE)
    expect(wrapper.findAll('.project-card').map(card => card.text())).toEqual(['project-ferox-draft'])
  })

  it('keeps the global empty state and its create button when the player has no project', async () => {
    const wrapper = await mountList([])

    expect(wrapper.text()).toContain(GLOBAL_EMPTY_TITLE)
    expect(wrapper.text()).not.toContain(FILTER_EMPTY_TITLE)
    expect(wrapper.text()).not.toContain(SHOW_ALL)
  })
})
