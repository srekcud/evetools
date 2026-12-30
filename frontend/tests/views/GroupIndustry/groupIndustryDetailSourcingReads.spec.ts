import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import type { BomItem, ProjectCockpit } from '@/stores/group-industry/types'
import { deferred, type Deferred } from '../../deferred'
import { projectMaterialSourcing } from '../../materialSourcingRows'
import { unavailableMineralPlanOf } from '../../mineralPlanFixtures'
import { bomLine, callsTo, cockpitOf, MATERIAL_SOURCING_PATH, MINERAL_PLAN_PATH, mountCockpitDetail, nyxProject, PROJECT_ID, route } from './projectCockpitFixtures'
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

const SOURCING_SECTION = '[data-testid="material-sourcing"]'
const MINERAL_PLAN_SECTION = '[data-testid="mineral-plan"]'

const COVERED_MATERIALS: BomItem[] = [
  bomLine({ id: 'tritanium', typeId: 34, typeName: 'Tritanium', fulfilledQuantity: 1000, remainingQuantity: 0, fulfillmentPercent: 100, isFulfilled: true }),
]
const OPEN_MATERIALS: BomItem[] = [
  bomLine({ id: 'tritanium', typeId: 34, typeName: 'Tritanium' }),
]

function heldAnswer<T>(pending: Deferred<T>): T {
  return pending.promise as unknown as T
}

beforeAll(loadSectionBodies)

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = { tab: 'bom' }
  localStorage.clear()
  vi.mocked(apiRequest).mockReset()
})

describe('sourcing reads of the project page', () => {
  it('reads neither the sourcing nor the mineral plan while the cockpit has not said whether the sourcing is complete', async () => {
    const cockpit = deferred<ProjectCockpit>()

    await mountCockpitDetail({ project: nyxProject('in_progress'), bom: COVERED_MATERIALS, cockpit: heldAnswer(cockpit) })

    expect({ sourcing: callsTo(MATERIAL_SOURCING_PATH), mineralPlan: callsTo(MINERAL_PLAN_PATH) }).toEqual({ sourcing: 0, mineralPlan: 0 })
  })

  it('never reads the sourcing of a project whose cockpit says every material is covered', async () => {
    await mountCockpitDetail({ project: nyxProject('in_progress'), bom: COVERED_MATERIALS, cockpit: cockpitOf('in_progress') })

    expect({ sourcing: callsTo(MATERIAL_SOURCING_PATH), mineralPlan: callsTo(MINERAL_PLAN_PATH) }).toEqual({ sourcing: 0, mineralPlan: 0 })
  })

  it('reads the sourcing once the cockpit says a material is still missing', async () => {
    const cockpit = deferred<ProjectCockpit>()
    const wrapper = await mountCockpitDetail({ project: nyxProject('in_progress'), bom: OPEN_MATERIALS, cockpit: heldAnswer(cockpit) })

    cockpit.resolve(cockpitOf('in_progress'))
    await flushPromises()

    expect({ sourcing: callsTo(MATERIAL_SOURCING_PATH), shown: wrapper.find(SOURCING_SECTION).exists() }).toEqual({ sourcing: 1, shown: true })
  })

  it('reads the sourcing anyway when the cockpit read fails', async () => {
    const wrapper = await mountCockpitDetail({ project: nyxProject('in_progress'), bom: OPEN_MATERIALS, cockpitFailure: 'cockpit down' })

    expect({ sourcing: callsTo(MATERIAL_SOURCING_PATH), shown: wrapper.find(SOURCING_SECTION).exists() }).toEqual({ sourcing: 1, shown: true })
  })
})

describe('mineral plan read of the project page', () => {
  it('does not read the mineral plan of a project whose sourcing says it needs no mineral', async () => {
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress'),
      bom: OPEN_MATERIALS,
      cockpit: cockpitOf('in_progress'),
      materialSourcing: projectMaterialSourcing(PROJECT_ID, [], { hasMinerals: false }),
    })

    expect({ mineralPlan: callsTo(MINERAL_PLAN_PATH), shown: wrapper.find(MINERAL_PLAN_SECTION).exists() }).toEqual({ mineralPlan: 0, shown: false })
  })

  it('reads the mineral plan of a project whose sourcing says it needs minerals', async () => {
    const wrapper = await mountCockpitDetail({
      project: nyxProject('in_progress'),
      bom: OPEN_MATERIALS,
      cockpit: cockpitOf('in_progress'),
      materialSourcing: projectMaterialSourcing(PROJECT_ID, [], { hasMinerals: true }),
      mineralPlan: unavailableMineralPlanOf(PROJECT_ID, 'uncovered_mineral'),
    })

    expect({ mineralPlan: callsTo(MINERAL_PLAN_PATH), shown: wrapper.find(MINERAL_PLAN_SECTION).exists() }).toEqual({ mineralPlan: 1, shown: true })
  })

  it('reads the mineral plan when the sourcing read failed, since the need for minerals is then unknown', async () => {
    await mountCockpitDetail({
      project: nyxProject('in_progress'),
      bom: OPEN_MATERIALS,
      cockpit: cockpitOf('in_progress'),
      materialSourcing: new Error('sourcing down'),
      mineralPlan: unavailableMineralPlanOf(PROJECT_ID, 'uncovered_mineral'),
    })

    expect(callsTo(MINERAL_PLAN_PATH)).toBe(1)
  })
})
