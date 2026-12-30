import { enableAutoUnmount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { cockpitOf, mountCockpitDetail, nyxProject, route, sectionSelector } from './projectCockpitFixtures'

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

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  route.query = { tab: 'sales' }
})

describe('project page section open at mount', () => {
  it('loads and shows the body of the open section only', async () => {
    const wrapper = await mountCockpitDetail({ project: nyxProject('selling', 'owner', { membersCount: 3 }), cockpit: cockpitOf('selling') })

    expect(loadedBodies).toEqual(['sales'])
    expect(wrapper.find(`${sectionSelector('sales')} [data-testid="body-sales"]`).exists()).toBe(true)
    expect(wrapper.findAll('[data-testid^="body-"]')).toHaveLength(1)
  })
})
