import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectSourcingSection from '@/components/group-industry/detail/ProjectSourcingSection.vue'
import { apiRequest } from '@/services/api'
import type { ProjectContainerStation } from '@/stores/group-industry/containerStations'
import type { GroupProject } from '@/stores/group-industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-nyx'
const STATIONS_PATH = `/industry/projects/${PROJECT_ID}/container-stations`
const BADGE = '[data-testid="sourcing-to-act-badge"]'

const AWAITING: ProjectContainerStation[] = ['a4b', 'd-bamj'].map((name, index) => ({
  structureId: `structure-${name}`,
  structureName: name.toUpperCase(),
  locationId: 1_042_000_000_000 + index,
  solarSystemId: 30_000_001,
  container: null,
  proposedNames: [`1_Srek ${name}`],
  awaitsContainer: true,
}))

const PROJECT = { id: PROJECT_ID, status: 'in_progress', containerNames: ['Nyx cans'] } as unknown as GroupProject

let served: ProjectContainerStation[] = []

function mountSection(open: boolean): VueWrapper {
  return mount(ProjectSourcingSection, {
    props: { open, project: PROJECT, projectId: PROJECT_ID },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })], stubs: { ProjectSourcingBody: true } },
  })
}

function stationReads(): number {
  return vi.mocked(apiRequest).mock.calls.filter(([path]) => path === STATIONS_PATH).length
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  served = AWAITING
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (path: string) => (path === STATIONS_PATH ? served : undefined))
})

describe('sourcing section title badge', () => {
  it('shows an amber badge with the count of what needs an action while the section is closed', async () => {
    const wrapper = mountSection(false)
    await flushPromises()

    expect(wrapper.find(BADGE).text()).toBe('2 to act on')
  })

  it('shows no badge when nothing needs an action', async () => {
    served = []
    const wrapper = mountSection(false)
    await flushPromises()

    expect(wrapper.find(BADGE).exists()).toBe(false)
  })

  it('reads the stations once at mount and again when the section opens', async () => {
    const wrapper = mountSection(false)
    await flushPromises()
    const atMount = stationReads()

    await wrapper.setProps({ open: true })
    await flushPromises()

    expect([atMount, stationReads()]).toEqual([1, 2])
  })
})
