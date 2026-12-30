import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { cockpitOf, mountCockpitDetail, nyxProject, route, sectionSelector, sectionToggleSelector } from './projectCockpitFixtures'

const loadedBodies = vi.hoisted(() => [] as string[])
const bodyStub = vi.hoisted(() => (key: string) => {
  loadedBodies.push(key)
  return { __esModule: true, default: { template: `<div data-testid="body-${key}" />` } }
})

vi.mock('@/components/group-industry/detail/ProjectChainBody.vue', () => bodyStub('chain'))
vi.mock('@/components/group-industry/detail/ProjectContributionsBody.vue', () => bodyStub('contributions'))
vi.mock('@/components/group-industry/detail/ProjectFinancesBody.vue', () => bodyStub('distribution'))
vi.mock('@/components/group-industry/detail/ProjectInventionBody.vue', () => bodyStub('invention'))
vi.mock('@/components/group-industry/detail/ProjectJournalBody.vue', () => bodyStub('journal'))
vi.mock('@/components/group-industry/detail/ProjectSalesBody.vue', () => bodyStub('sales'))
vi.mock('@/components/group-industry/detail/ProjectSourcingBody.vue', () => bodyStub('bom'))
vi.mock('@/components/group-industry/detail/ProjectTeamBody.vue', () => bodyStub('members'))

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SECTION_KEYS = ['bom', 'chain', 'sales', 'distribution', 'journal']

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  route.query = {}
})

describe('project page sections with no tab open', () => {
  it('shows every section title and the sourcing count without loading any section body, then loads a body on pointer enter, on focus and on opening', async () => {
    const wrapper = await mountCockpitDetail({ project: nyxProject('selling', 'owner', { membersCount: 3 }), cockpit: cockpitOf('selling') })

    expect(SECTION_KEYS.every(key => wrapper.find(sectionSelector(key)).exists())).toBe(true)
    expect(wrapper.find(sectionToggleSelector('bom')).text()).toMatch(/Sourcing\s*0 items/)
    expect(wrapper.find('[data-testid^="body-"]').exists()).toBe(false)
    expect(loadedBodies).toEqual([])

    await wrapper.find(sectionToggleSelector('chain')).trigger('mouseenter')
    await flushPromises()
    expect(loadedBodies).toEqual(['chain'])
    expect(wrapper.find('[data-testid="body-chain"]').exists()).toBe(false)

    await wrapper.find(sectionToggleSelector('sales')).trigger('focus')
    await flushPromises()
    expect(loadedBodies).toEqual(['chain', 'sales'])
    expect(wrapper.find('[data-testid="body-sales"]').exists()).toBe(false)

    await wrapper.find(sectionToggleSelector('chain')).trigger('click')
    await flushPromises()
    expect(wrapper.find('[data-testid="body-chain"]').exists()).toBe(true)
    expect(loadedBodies).toEqual(['chain', 'sales'])
  })
})
