import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiCompanion from '@/components/planetary/PiCompanion.vue'
import PiSupplyTab from '@/components/planetary/PiSupplyTab.vue'
import { apiRequest } from '@/services/api'
import { usePlanetaryPendingStockStore } from '@/stores/planetaryPendingStock'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { usePlanetarySupplyHoldersStore } from '@/stores/planetarySupplyHolders'
import type { SupplyLaunchpad } from '@/utils/planetarySupply'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import { referenceLaunchpad, supplyResponse } from '../../planetarySupplyFixtures'
import { referenceHolders } from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PUBLISHED_PIN_ID = 1013025681175
const NEIGHBOUR_PIN_ID = PUBLISHED_PIN_ID + 1

function twoLaunchpadsOnOnePlanet(): SupplyLaunchpad[] {
  return [referenceLaunchpad({ pinId: PUBLISHED_PIN_ID }), referenceLaunchpad({ pinId: NEIGHBOUR_PIN_ID })]
}

function mockPlanetary(): void {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse(twoLaunchpadsOnOnePlanet()))
    if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse([]))
    if (endpoint === '/planetary/supply-holders') return Promise.resolve(referenceHolders())
    return new Promise(() => {})
  })
}

function global() {
  return { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] }
}

enableAutoUnmount(afterEach)

describe('launchpad designator', () => {
  it('tells apart the companion loading cards of two launchpads on one planet', async () => {
    mockPlanetary()
    await usePlanetarySupplyStore().fetchInputNeeds()
    await usePlanetarySupplyHoldersStore().fetchSupplyHolders()
    await usePlanetaryPendingStockStore().fetchPendingStock()
    const wrapper = mount(PiCompanion, { props: { size: 'column' }, global: global() })
    await flushPromises()
    await wrapper.get('[data-testid="pi-companion-tab-loading"]').trigger('click')
    await flushPromises()

    const designators = wrapper.findAll('[data-testid="pi-companion-card-designator"]').map(element => element.text())

    expect(designators).toEqual(['QE-K4X', 'RE-K4X'])
    expect(wrapper.findAll('[data-testid="pi-companion-card"]')[0].text()).toContain('Launchpad')
  })

  it('shows the designator after the launchpad type in each column of the Supply grid', async () => {
    mockPlanetary()
    const wrapper = mount(PiSupplyTab, { global: global() })
    await flushPromises()

    const headers = wrapper.findAll('[data-testid="pi-supply-launchpad"]').map(element => element.text())

    expect(headers).toHaveLength(2)
    expect(headers[0]).toMatch(/Launchpad\s*QE-K4X/)
    expect(headers[1]).toMatch(/Launchpad\s*RE-K4X/)
  })
})
