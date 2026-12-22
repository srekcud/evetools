import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupMember, GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'
import {
  cockpitOf,
  isSectionOpen,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  route,
} from './projectCockpitFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function pilot(id: string, role: GroupMember['role']): GroupMember {
  return {
    id,
    characterName: `Pilot ${id}`,
    characterId: 2112000000 + id.length,
    corporationId: 98_000_007,
    corporationName: 'Sabre Doctrine Corp',
    role,
    status: 'accepted',
    totalContributionValue: 0,
    contributionCount: 0,
    joinedAt: '2026-11-02T08:30:00+00:00',
  }
}

function sectionOrderOf(wrapper: VueWrapper): (string | undefined)[] {
  return wrapper.findAll('[data-section]').map(section => section.attributes('data-section'))
}

async function mountTeamProject(status: GroupProjectStatus, query: Record<string, string> = {}, overrides: Partial<GroupProject> = {}): Promise<VueWrapper> {
  route.query = query
  return mountCockpitDetail({
    project: nyxProject(status, 'owner', { membersCount: 2, pendingContributionCount: 0, ...overrides }),
    cockpit: cockpitOf(status, nextAction({ code: 'nothing_to_do' })),
    members: [pilot('owner-1', 'owner'), pilot('pilot-3', 'member')],
  })
}

async function mountSoloProject(status: GroupProjectStatus, query: Record<string, string> = {}): Promise<VueWrapper> {
  route.query = query
  return mountCockpitDetail({
    project: nyxProject(status, 'owner', { membersCount: 1, pendingContributionCount: 0 }),
    cockpit: cockpitOf(status, nextAction({ code: 'nothing_to_do' })),
  })
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

describe('section order of the project detail page', () => {
  it('renders the sales before the sourcing in the DOM of a project selling', async () => {
    const selling = await mountTeamProject('selling')

    expect(sectionOrderOf(selling)).toEqual(['sales', 'distribution', 'journal', 'contributions', 'chain', 'members', 'invention', 'bom'])
  })

  it('renders the sourcing before the sales in the DOM of a project in draft', async () => {
    const draft = await mountTeamProject('draft')

    expect(sectionOrderOf(draft)).toEqual(['bom', 'contributions', 'members', 'invention', 'chain', 'distribution', 'sales', 'journal'])
  })

  it('keeps the contributions and the members hidden on a solo project selling and orders the others by the sale phase', async () => {
    const solo = await mountSoloProject('selling')

    expect(sectionOrderOf(solo)).toEqual(['sales', 'distribution', 'journal', 'chain', 'invention', 'bom'])
  })

  it('opens the sourcing requested by the tab query and keeps it in last position while the project is selling', async () => {
    const selling = await mountTeamProject('selling', { tab: 'bom' })
    const order = sectionOrderOf(selling)

    expect({
      sourcingOpen: isSectionOpen(selling, 'bom'),
      lastSection: order[order.length - 1],
    }).toEqual({ sourcingOpen: true, lastSection: 'bom' })
  })

  it.each([
    ['in_progress', ['chain', 'bom', 'contributions', 'invention', 'journal', 'members', 'sales', 'distribution']],
    ['completed', ['sales', 'distribution', 'journal', 'contributions', 'chain', 'members', 'invention', 'bom']],
  ] as const)('renders the sections of a team project %s in the order of its phase', async (status, expectedOrder) => {
    const team = await mountTeamProject(status)

    expect(sectionOrderOf(team)).toEqual(expectedOrder)
  })

  it('starts the order of the sale phase with the distribution on a personal use project selling', async () => {
    const personal = await mountTeamProject('selling', {}, { personalUse: true })

    expect(sectionOrderOf(personal)).toEqual(['distribution', 'journal', 'contributions', 'chain', 'members', 'invention', 'bom'])
  })

  it('keeps the sourcing open while the project moves from in progress to selling and reorders the sections', async () => {
    const team = await mountTeamProject('in_progress', { tab: 'bom' })
    const productionOrder = sectionOrderOf(team)
    const projectStore = useGroupProjectStore()
    projectStore.currentProject = nyxProject('selling', 'owner', { membersCount: 2, pendingContributionCount: 0 })
    await flushPromises()

    expect({
      productionOrder,
      saleOrder: sectionOrderOf(team),
      sourcingOpen: isSectionOpen(team, 'bom'),
    }).toEqual({
      productionOrder: ['chain', 'bom', 'contributions', 'invention', 'journal', 'members', 'sales', 'distribution'],
      saleOrder: ['sales', 'distribution', 'journal', 'contributions', 'chain', 'members', 'invention', 'bom'],
      sourcingOpen: true,
    })
  })
})
