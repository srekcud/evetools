import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import PiPlannerTab from '@/components/planetary/PiPlannerTab.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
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

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

async function mountTab(catalog: PlannerCatalog = PLANNER_CATALOG) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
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
  usePlanetaryPlannerStore().setPlanetMode('perTier')
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountTab>>

async function addProduction(wrapper: Wrapper, typeId: number, targetPerDay: string | null = null) {
  await wrapper.get('[data-testid="planner-add-select"]').setValue(String(typeId))
  await flushPromises()
  if (targetPerDay !== null) {
    const inputs = wrapper.findAll('[data-testid="planner-target-input"]')
    await inputs[inputs.length - 1].setValue(targetPerDay)
    await flushPromises()
  }
}

function planetRow(wrapper: Wrapper, key: string) {
  return wrapper.get(`[data-testid="planets-row"][data-key="${key}"]`)
}

enableAutoUnmount(afterEach)

describe('PiPlannerPlanets setup drawing', () => {
  it('unfolds the drawing of the P4 planet under its row on click and folds it back on the second click', async () => {
    const wrapper = await mountTab()
    await addProduction(wrapper, BROADCAST_NODE, '144')
    const row = planetRow(wrapper, 'P4')
    const toggle = row.get('[data-testid="planets-setup-toggle"]')

    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(wrapper.find('[data-testid="planets-setup"]').exists()).toBe(false)

    await toggle.trigger('click')

    expect(toggle.attributes('aria-expanded')).toBe('true')
    const drawing = wrapper.get('[data-testid="planets-setup"]')
    expect(drawing.findAll('[data-kind="factory"]').map(factory => factory.attributes('data-tier'))).toEqual(['P4', 'P4', 'P4', 'P4', 'P4'])
    expect(drawing.findAll('[data-kind="launchpad"]')).toHaveLength(5)
    expect(drawing.findAll('[data-kind="extractor"]')).toHaveLength(0)
    expect(drawing.findAll('[data-testid="planets-setup-link"]')).toHaveLength(9)

    await toggle.trigger('click')

    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(wrapper.find('[data-testid="planets-setup"]').exists()).toBe(false)
  })

  it('redraws the unfolded P4 planet with the 2 factories a target of 48 per day needs instead of the 5 of a full planet', async () => {
    const wrapper = await mountTab()
    await addProduction(wrapper, BROADCAST_NODE, '144')
    await planetRow(wrapper, 'P4').get('[data-testid="planets-setup-toggle"]').trigger('click')
    expect(wrapper.get('[data-testid="planets-setup"]').findAll('[data-kind="factory"]')).toHaveLength(5)

    await wrapper.get('[data-testid="planner-target-input"]').setValue('48')
    await flushPromises()

    expect(planetRow(wrapper, 'P4').get('[data-testid="planets-setup-toggle"]').attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('[data-testid="planets-setup"]').findAll('[data-kind="factory"]')).toHaveLength(2)
  })

  it('offers the drawing on rows with a known layout and extraction rows, never on a tier that does not fit', async () => {
    const wrapper = await mountTab(withTypeVolume(PLANNER_CATALOG, BROADCAST_NODE, 10_000))
    await addProduction(wrapper, BROADCAST_NODE, '144')

    expect(planetRow(wrapper, 'P4').attributes('data-status')).toBe('doesNotFit')
    expect(planetRow(wrapper, 'P4').find('[data-testid="planets-setup-toggle"]').exists()).toBe(false)
    expect(planetRow(wrapper, 'P2').find('[data-testid="planets-setup-toggle"]').exists()).toBe(true)

    const extractionWrapper = await mountTab()
    await addProduction(extractionWrapper, ROBOTICS)
    for (const typeId of [WATER, REACTIVE_METALS, TOXIC_METALS]) {
      await extractionWrapper.get(`[data-testid="planner-tree-row"][data-type-id="${typeId}"] [data-choice="produce"]`).trigger('click')
    }
    await flushPromises()
    const aqueous = planetRow(extractionWrapper, String(AQUEOUS_LIQUIDS))
    await aqueous.get('[data-testid="planets-setup-toggle"]').trigger('click')

    const drawing = extractionWrapper.get('[data-testid="planets-setup"]')
    expect(drawing.findAll('[data-kind="extractor"]')).toHaveLength(1)
    expect(drawing.findAll('[data-kind="launchpad"]')).toHaveLength(1)
    expect(drawing.findAll('[data-kind="factory"]').every(factory => factory.attributes('data-tier') === 'P1')).toBe(true)
  })
})
