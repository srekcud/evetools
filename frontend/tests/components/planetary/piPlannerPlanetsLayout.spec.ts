import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import PiPlannerTab from '@/components/planetary/PiPlannerTab.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { ValidationError, apiRequest } from '@/services/api'
import { usePlanetaryLayoutsStore, type ColonyLayout } from '@/stores/planetaryLayouts'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import type { PlanetMode } from '@/utils/planetaryPlanets'
import type { PlannerCatalog } from '@/utils/planetaryPlanner'
import {
  AQUEOUS_LIQUIDS,
  BROADCAST_NODE,
  PLANNER_ACCOUNT,
  PLANNER_CATALOG,
  PLANNER_MARKET,
  REACTIVE_METALS,
  ROBOTICS,
  TOXIC_METALS,
  WATER,
  withTypeVolume,
} from '../../planetaryPlannerFixtures'
import { COOLANT_LAYOUT } from '../../planetaryLayoutsFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const LAYOUTS_ENDPOINT = '/planetary/layouts'
const STORAGE_KEY = 'evetools_pi_layout_planet_type'
const BARREN_CPU_LIMIT = 25_415
const BARREN_POWERGRID_LIMIT = 19_000

type Load = { cpu: number, powergrid: number } | null

let postAnswer: () => ColonyLayout = () => createdLayout(null)

function createdLayout(load: Load): ColonyLayout {
  return { ...COOLANT_LAYOUT, id: 'generated-layout', name: 'Generated colony', summary: { ...COOLANT_LAYOUT.summary, load } }
}

function limitReached(): never {
  throw new ValidationError({
    '@type': 'ConstraintViolationList',
    status: 422,
    violations: [{ propertyPath: 'layouts', message: 'layout_limit_reached' }],
    description: '',
    detail: '',
  })
}

async function mountTab(catalog: PlannerCatalog = PLANNER_CATALOG, planetMode: PlanetMode = 'perTier') {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string, options?: RequestInit) => {
    if (endpoint === LAYOUTS_ENDPOINT && options?.method === 'POST') return postAnswer()
    if (endpoint === '/planetary/planner/account') return { id: 'account', ...PLANNER_ACCOUNT }
    if (endpoint === '/planetary/planner/market') return { id: 'market', ...PLANNER_MARKET }
    if (endpoint === '/planetary/templates') return []
    return { id: 'planner', ...catalog }
  }) as never)
  const wrapper = mount(PiPlannerTab, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { RouterLink: RouterLinkStub },
    },
  })
  usePlanetaryPlannerStore().setPlanetMode(planetMode)
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountTab>>

async function addProduction(wrapper: Wrapper, typeId: number, targetPerDay: string) {
  await wrapper.get('[data-testid="planner-add-select"]').setValue(String(typeId))
  await flushPromises()
  const inputs = wrapper.findAll('[data-testid="planner-target-input"]')
  await inputs[inputs.length - 1].setValue(targetPerDay)
  await flushPromises()
}

function planetRow(wrapper: Wrapper, key: string) {
  return wrapper.get(`[data-testid="planets-row"][data-key="${key}"]`)
}

function createButton(wrapper: Wrapper, key: string) {
  return planetRow(wrapper, key).find('[data-testid="planets-layout-create"]')
}

function selectedPlanetType(wrapper: Wrapper, key: string): string {
  const select = planetRow(wrapper, key).get('[data-testid="planets-layout-planet-type"]').element as HTMLSelectElement
  return select.selectedOptions[0].text
}

async function choosePlanetType(wrapper: Wrapper, key: string, name: string) {
  const select = planetRow(wrapper, key).get('[data-testid="planets-layout-planet-type"]')
  const option = select.findAll('option').find(candidate => candidate.text() === name)
  if (option === undefined) throw new Error(`Planet type ${name} is not offered on row ${key}`)
  await select.setValue((option.element as HTMLOptionElement).value)
}

async function createLayout(wrapper: Wrapper, key: string) {
  await createButton(wrapper, key).trigger('click')
  await flushPromises()
}

function postedTemplates() {
  return vi.mocked(apiRequest).mock.calls
    .filter(call => call[0] === LAYOUTS_ENDPOINT && (call[1] as RequestInit | undefined)?.method === 'POST')
    .map(call => JSON.parse(JSON.parse(String((call[1] as RequestInit).body)).template) as { Pln: number, CmdCtrLv: number, P: Array<{ S: number | null, T: number }>, L: unknown[], R: Array<{ P: number[], Q: number, T: number }> })
}

function warningFor(wrapper: Wrapper) {
  return wrapper.find('[data-testid="planets-layout-load-warning"]')
}

beforeEach(() => {
  localStorage.clear()
  postAnswer = () => createdLayout(null)
})

enableAutoUnmount(afterEach)

describe('PiPlannerPlanets generated colony layout', () => {
  it('offers the button on tier rows and chain rows that fit, never on an extraction row or a tier that does not fit', async () => {
    const extraction = await mountTab()
    await addProduction(extraction, ROBOTICS, '30')
    for (const typeId of [WATER, REACTIVE_METALS, TOXIC_METALS]) {
      await extraction.get(`[data-testid="planner-tree-row"][data-type-id="${typeId}"] [data-choice="produce"]`).trigger('click')
    }
    await flushPromises()

    expect(planetRow(extraction, String(AQUEOUS_LIQUIDS)).attributes('data-role')).toBe('extraction')
    expect(createButton(extraction, String(AQUEOUS_LIQUIDS)).exists()).toBe(false)
    expect(createButton(extraction, 'P3').exists()).toBe(true)

    const doesNotFit = await mountTab(withTypeVolume(PLANNER_CATALOG, BROADCAST_NODE, 10_000))
    await addProduction(doesNotFit, BROADCAST_NODE, '144')

    expect(planetRow(doesNotFit, 'P4').attributes('data-status')).toBe('doesNotFit')
    expect(createButton(doesNotFit, 'P4').exists()).toBe(false)
    expect(createButton(doesNotFit, 'P2').exists()).toBe(true)

    const chain = await mountTab(PLANNER_CATALOG, 'wholeChain')
    await addProduction(chain, BROADCAST_NODE, '144')

    expect(planetRow(chain, 'chain').attributes('data-status')).toBe('ok')
    expect(createButton(chain, 'chain').exists()).toBe(true)
  })

  it('creates the layout of the P4 planet on the chosen Temperate type, links to the Layouts tab and offers Temperate on the next row', async () => {
    const wrapper = await mountTab()
    await addProduction(wrapper, BROADCAST_NODE, '144')
    expect(selectedPlanetType(wrapper, 'P4')).toBe('Barren')

    await choosePlanetType(wrapper, 'P4', 'Temperate')
    await createLayout(wrapper, 'P4')

    const [template, ...others] = postedTemplates()
    expect(others).toHaveLength(0)
    expect(template.Pln).toBe(11)
    expect(template.CmdCtrLv).toBe(5)
    expect(template.P).toHaveLength(10)
    expect(template.P.slice(0, 5).map(pin => ({ S: pin.S, T: pin.T }))).toEqual(Array.from({ length: 5 }, () => ({ S: null, T: 2546 })))
    expect(template.P.slice(5).map(pin => ({ S: pin.S, T: pin.T }))).toEqual(Array.from({ length: 5 }, () => ({ S: BROADCAST_NODE, T: 2492 })))
    expect(template.L).toHaveLength(9)
    expect(template.R).toHaveLength(10)
    expect(template.R).toContainEqual({ P: [1, 6], Q: 6, T: ROBOTICS })
    expect(template.R).toContainEqual({ P: [6, 1], Q: 1, T: BROADCAST_NODE })

    const result = wrapper.get('[data-testid="planets-layout-result"]')
    expect(result.findComponent(RouterLinkStub).props('to')).toMatchObject({ query: { tab: 'layouts' } })
    expect(wrapper.find('[data-testid="planets-layout-errors"]').exists()).toBe(false)
    expect(localStorage.getItem(STORAGE_KEY)).toBe('Temperate')
    expect(selectedPlanetType(wrapper, 'P2')).toBe('Temperate')
  })

  it('lists the limit error under the button and adds nothing when the account already holds 100 layouts', async () => {
    postAnswer = limitReached
    const wrapper = await mountTab()
    await addProduction(wrapper, BROADCAST_NODE, '144')

    await createLayout(wrapper, 'P4')

    expect(wrapper.get('[data-testid="planets-layout-errors"]').text()).toContain('You already have 100 layouts, delete one first.')
    expect(wrapper.find('[data-testid="planets-layout-result"]').exists()).toBe(false)
    expect(usePlanetaryLayoutsStore().layouts).toHaveLength(0)
  })

  it('warns, without blocking, when the CPU or the powergrid of the created layout is above the command center of the chosen type', async () => {
    const wrapper = await mountTab()
    await addProduction(wrapper, BROADCAST_NODE, '144')
    const loads: Array<{ load: Load, warned: boolean }> = [
      { load: { cpu: BARREN_CPU_LIMIT + 1, powergrid: 1_000 }, warned: true },
      { load: { cpu: 1_000, powergrid: BARREN_POWERGRID_LIMIT + 1 }, warned: true },
      { load: { cpu: BARREN_CPU_LIMIT, powergrid: BARREN_POWERGRID_LIMIT }, warned: false },
      { load: null, warned: false },
    ]

    for (const { load, warned } of loads) {
      postAnswer = () => createdLayout(load)
      await createLayout(wrapper, 'P4')

      expect(wrapper.find('[data-testid="planets-layout-result"]').exists()).toBe(true)
      expect(warningFor(wrapper).exists()).toBe(warned)
    }
    expect(postedTemplates()).toHaveLength(loads.length)
  })

  it('ignores a remembered planet type the row cannot host and still creates the layout when the browser refuses its storage', async () => {
    localStorage.setItem(STORAGE_KEY, 'Lava')
    const remembered = await mountTab()
    await addProduction(remembered, BROADCAST_NODE, '144')

    expect(selectedPlanetType(remembered, 'P4')).toBe('Barren')
    expect(selectedPlanetType(remembered, 'P2')).toBe('Lava')

    const getItem = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError') })
    const setItem = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => { throw new DOMException('denied', 'SecurityError') })
    const refused = await mountTab()
    await addProduction(refused, BROADCAST_NODE, '144')
    await choosePlanetType(refused, 'P4', 'Temperate')
    await createLayout(refused, 'P4')
    getItem.mockRestore()
    setItem.mockRestore()

    expect(postedTemplates().map(template => template.Pln)).toEqual([11])
    expect(refused.find('[data-testid="planets-layout-errors"]').exists()).toBe(false)
    expect(refused.find('[data-testid="planets-layout-result"]').exists()).toBe(true)
  })
})
