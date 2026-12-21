import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiSupplyTab from '@/components/planetary/PiSupplyTab.vue'
import { apiRequest } from '@/services/api'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import type { PlannerCatalog, SaleSource } from '@/utils/planetaryPlanner'
import type { PendingOutput } from '@/utils/planetaryPickup'
import {
  coolantFromAmarr,
  mechanicalPartsFromAmarr,
  pendingStockResponse,
  unknownFertilizerFromAmarrVIII,
  waterFromAmarr,
} from '../../planetaryPendingStockFixtures'
import { PLANNER_CATALOG } from '../../planetaryPlannerFixtures'
import {
  COOLANT,
  MECHANICAL_PARTS,
  referenceLaunchpad,
  supplyResponse,
} from '../../planetarySupplyFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function priceCatalog(): PlannerCatalog {
  return {
    ...PLANNER_CATALOG,
    types: [],
    prices: [
      { typeId: COOLANT, sell: 1000, buy: 900, hub: 1100, paid: null },
      { typeId: MECHANICAL_PARTS, sell: 2200, buy: 2000, hub: null, paid: null },
    ],
  }
}

async function mountTab(outputs: PendingOutput[], catalog: PlannerCatalog | null = priceCatalog(), saleSource: SaleSource = 'jita-sell') {
  setActivePinia(createPinia())
  const planner = usePlanetaryPlannerStore()
  planner.catalog = catalog
  planner.setSaleSource(saleSource)
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse([referenceLaunchpad()]))
    if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse(outputs))
    return new Promise(() => {})
  })
  const wrapper = mount(PiSupplyTab, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountTab>>

function valueTexts(wrapper: Wrapper): string[] {
  return wrapper.findAll('[data-testid="pi-bringback-value"]').map(cell => cell.text())
}

function totalText(wrapper: Wrapper): string {
  return wrapper.get('[data-testid="pi-bringback-total-value"]').text()
}

function headerText(wrapper: Wrapper): string {
  return wrapper.get('[data-testid="pi-bringback-value-header"]').text()
}

const UNKNOWN = en.pi.supply.bringBack.unknown

enableAutoUnmount(afterEach)

describe('PiSupplyTab bring back value', () => {
  it('values each line at the planner sale source and totals them', async () => {
    const wrapper = await mountTab([coolantFromAmarr(), mechanicalPartsFromAmarr()])

    expect(valueTexts(wrapper)).toHaveLength(2)
    expect(valueTexts(wrapper)[0]).toMatch(/4[.,]00\s*M/)
    expect(valueTexts(wrapper)[1]).toMatch(/6[.,]60\s*M/)
    expect(totalText(wrapper)).toMatch(/10[.,]60\s*M/)
    expect(wrapper.find('[data-testid="pi-bringback-total-unknown"]').exists()).toBe(false)
  })

  it('reminds the price source in the column header', async () => {
    const wrapper = await mountTab([coolantFromAmarr()])

    expect(headerText(wrapper)).toContain(en.pi.planner.settings.jitaSell)
  })

  it('follows the sale source of the planner', async () => {
    const wrapper = await mountTab([coolantFromAmarr()], priceCatalog(), 'jita-buy')

    expect(headerText(wrapper)).toContain(en.pi.planner.settings.jitaBuy)
    expect(valueTexts(wrapper)[0]).toMatch(/3[.,]60\s*M/)
  })

  it('shows unknown, never 0, when the source has no price for a type, and leaves it out of the total', async () => {
    const wrapper = await mountTab([coolantFromAmarr(), mechanicalPartsFromAmarr()], priceCatalog(), 'hub')

    expect(valueTexts(wrapper)[0]).toMatch(/4[.,]40\s*M/)
    expect(valueTexts(wrapper)[1]).toBe(UNKNOWN)
    expect(totalText(wrapper)).toMatch(/4[.,]40\s*M/)
    expect(wrapper.get('[data-testid="pi-bringback-total-unknown"]').text()).toContain('1')
  })

  it('shows unknown for a type absent from the price list and counts it next to the total', async () => {
    const wrapper = await mountTab([coolantFromAmarr(), waterFromAmarr({ quantity: 500, volumeM3: 190 })])

    expect(valueTexts(wrapper)[1]).toBe(UNKNOWN)
    expect(totalText(wrapper)).toMatch(/4[.,]00\s*M/)
    expect(wrapper.get('[data-testid="pi-bringback-total-unknown"]').text()).toContain('1')
  })

  it('shows unknown when the quantity is unknown', async () => {
    const wrapper = await mountTab([coolantFromAmarr(), unknownFertilizerFromAmarrVIII()])

    expect(valueTexts(wrapper)[1]).toBe(UNKNOWN)
    expect(wrapper.get('[data-testid="pi-bringback-total-unknown"]').text()).toContain('1')
  })

  it('shows every value and the total as unknown while the planner prices are not loaded', async () => {
    const wrapper = await mountTab([coolantFromAmarr(), mechanicalPartsFromAmarr()], null)

    expect(valueTexts(wrapper)).toEqual([UNKNOWN, UNKNOWN])
    expect(totalText(wrapper)).toBe(UNKNOWN)
    expect(wrapper.get('[data-testid="pi-bringback-total-unknown"]').text()).toContain('2')
  })

  it('keeps the quantity of each line and shows no total without any line', async () => {
    const wrapper = await mountTab([coolantFromAmarr()])
    expect(wrapper.get('[data-testid="pi-bringback-quantity"]').text()).toContain('4,000')

    const empty = await mountTab([])
    expect(empty.find('[data-testid="pi-bringback-total-value"]').exists()).toBe(false)
  })
})
