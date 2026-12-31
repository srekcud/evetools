import { enableAutoUnmount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import BomTable from '@/components/group-industry/BomTable.vue'
import ContainerBanner from '@/components/group-industry/ContainerBanner.vue'
import MaterialSourcing from '@/components/group-industry/MaterialSourcing.vue'
import MineralPlanPanel from '@/components/group-industry/MineralPlanPanel.vue'
import ProjectCourier from '@/components/group-industry/ProjectCourier.vue'
import ProjectInventionExclusionToggle from '@/components/group-industry/ProjectInventionExclusionToggle.vue'
import ProjectPurchasesToDeliver from '@/components/group-industry/ProjectPurchasesToDeliver.vue'
import { apiRequest } from '@/services/api'
import type { GroupMemberRole } from '@/stores/group-industry/types'
import { mineralPlanOf } from '../../mineralPlanFixtures'
import { cockpitOf, mountCockpitDetail, nyxProject, PROJECT_ID, route } from './projectCockpitFixtures'
import { loadSectionBodies } from './loadSectionBodies'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

async function mountSourcingWithContainers(myRole: GroupMemberRole = 'owner') {
  route.query = { tab: 'bom' }
  return mountCockpitDetail({
    project: nyxProject('in_progress', myRole, { containerNames: ['Nyx cans'] }),
    cockpit: cockpitOf('in_progress'),
    mineralPlan: mineralPlanOf(PROJECT_ID),
  })
}

function precedes(first: Element, second: Element): boolean {
  return Boolean(first.compareDocumentPosition(second) & Node.DOCUMENT_POSITION_FOLLOWING)
}

beforeAll(loadSectionBodies)

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

describe('sourcing tab card order', () => {
  it('lists the materials table, where to buy, the mineral plan, purchases to deliver, the courier and the containers in that order', async () => {
    const sourcing = await mountSourcingWithContainers()
    const cards = [
      ['materials table', sourcing.findComponent(BomTable)],
      ['where to buy', sourcing.findComponent(MaterialSourcing)],
      ['mineral plan', sourcing.findComponent(MineralPlanPanel)],
      ['purchases to deliver', sourcing.findComponent(ProjectPurchasesToDeliver)],
      ['courier', sourcing.findComponent(ProjectCourier)],
      ['containers', sourcing.findComponent(ContainerBanner)],
    ] as const

    const orderedPairs = cards.slice(1).map(([name, card], index) => ({
      after: cards[index][0],
      name,
      exists: card.exists() && cards[index][1].exists(),
      inOrder: card.exists() && cards[index][1].exists() && precedes(cards[index][1].element, card.element),
    }))

    expect(orderedPairs.filter(pair => !pair.exists || !pair.inOrder)).toEqual([])
  })

  it('lets the owner choose the mineral plan and not a plain member', async () => {
    const canChoose: boolean[] = []
    for (const role of ['owner', 'member'] as const) {
      const sourcing = await mountSourcingWithContainers(role)
      canChoose.push(sourcing.findComponent(MineralPlanPanel).props('canChoose'))
      setActivePinia(createPinia())
    }

    expect(canChoose).toEqual([true, false])
  })

  it('keeps the preparation cards above the materials table', async () => {
    const sourcing = await mountSourcingWithContainers()
    await sourcing.find('[data-testid="startup-choices-expand"]').trigger('click')
    const invention = sourcing.findComponent(ProjectInventionExclusionToggle)
    const table = sourcing.findComponent(BomTable)

    expect(invention.exists() && precedes(invention.element, table.element)).toBe(true)
  })
})
