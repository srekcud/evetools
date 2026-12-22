import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiCompanion from '@/components/planetary/PiCompanion.vue'
import { apiRequest } from '@/services/api'
import { usePlanetaryPendingStockStore } from '@/stores/planetaryPendingStock'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { usePlanetarySupplyHoldersStore } from '@/stores/planetarySupplyHolders'
import type { SupplyHolders, SupplyLaunchpad } from '@/utils/planetarySupply'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import { feedOf, launchpadOf, supplyResponse, unknownCapacityLaunchpad } from '../../planetarySupplyFixtures'
import { X, Y, referenceHolders, transferLaunchpads } from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ROUNDING_STEP = 100
const writeText = vi.fn()

async function mountCompanion(size: 'bar' | 'column', launchpads: SupplyLaunchpad[], holders: SupplyHolders) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse(launchpads))
    if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse([]))
    if (endpoint === '/planetary/supply-holders') return Promise.resolve(holders)
    return new Promise(() => {})
  })
  usePlanetarySupplyStore().roundingStep = ROUNDING_STEP
  await usePlanetarySupplyStore().fetchInputNeeds()
  await usePlanetarySupplyHoldersStore().fetchSupplyHolders()
  await usePlanetaryPendingStockStore().fetchPendingStock()
  const wrapper = mount(PiCompanion, {
    props: { size },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountCompanion>>

function compact(text: string): string {
  return text.replace(/[\s,]/g, '')
}

function countsOf(wrapper: Wrapper, testId: string): number[] {
  return wrapper.findAll(`[data-testid="${testId}"]`).map(element => Number(element.text().replace(/\D/g, '')))
}

function footersOf(wrapper: Wrapper): string[] {
  return wrapper.findAll('[data-testid="pi-companion-footer"]').map(footer => compact(footer.text()))
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  writeText.mockReset()
  writeText.mockResolvedValue(undefined)
  Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
})

describe('PiCompanion', () => {
  it('recalls the duration and step, lists the transfers of the donor with their m3 and the shortfall, and updates the counters and the footer when a transfer is given', async () => {
    const wrapper = await mountCompanion('column', transferLaunchpads(), referenceHolders())

    const refills = wrapper.findAll('[data-testid="pi-companion-refill"]').map(refill => refill.text())
    expect(refills).toHaveLength(1)
    expect(refills[0]).toMatch(/\b4\b/)
    expect(refills[0]).toMatch(/\b100\b/)
    expect(wrapper.text()).toContain('Hold')
    const transfers = wrapper.findAll('[data-testid="pi-companion-transfer"]').map(transfer => transfer.text())
    expect(transfers).toHaveLength(3)
    expect(transfers[0]).toContain('Coolant')
    expect(transfers[0]).toMatch(/\b900\b/)
    expect(transfers[0]).toMatch(/\b675\b/)
    expect(transfers[1]).toContain('Mechanical Parts')
    expect(transfers[1]).toMatch(/\b100\b/)
    expect(transfers[1]).toMatch(/\b75\b/)
    expect(transfers[2]).toContain('Coolant')
    expect(transfers[2]).toMatch(/\b400\b/)
    expect(transfers[2]).toMatch(/\b300\b/)
    const shortfalls = wrapper.findAll('[data-testid="pi-companion-shortfall"]').map(shortfall => shortfall.text())
    expect(shortfalls).toHaveLength(1)
    expect(shortfalls[0]).toContain('Mechanical Parts')
    expect(shortfalls[0]).toContain('Alpha')
    expect(shortfalls[0]).toMatch(/\b400\b/)
    expect(countsOf(wrapper, 'pi-companion-count-transfers')).toEqual([3])
    expect(countsOf(wrapper, 'pi-companion-count-loading')).toEqual([3])
    expect(footersOf(wrapper).map(footer => /0\/3.*0\/3/.test(footer))).toEqual([true])

    const checks = wrapper.findAll('[data-testid="pi-companion-transfer-check"]')
    expect(checks).toHaveLength(3)
    await checks[0].trigger('click')
    await flushPromises()

    expect(countsOf(wrapper, 'pi-companion-count-transfers')).toEqual([2])
    expect(countsOf(wrapper, 'pi-companion-count-loading')).toEqual([3])
    expect(footersOf(wrapper).map(footer => /0\/3.*1\/3/.test(footer))).toEqual([true])
  })

  it('shows the filled gauge of a launchpad, copies its multibuy and shows a launchpad of unknown capacity as unknown without copy', async () => {
    const filledLaunchpad = launchpadOf({
      planetName: 'Jita IV',
      feeds: [feedOf(X, { dailyRate: 3250, volumePerUnit: 0.38 }), feedOf(Y, { dailyRate: 3250, volumePerUnit: 0.38 })],
    })
    const wrapper = await mountCompanion('column', [filledLaunchpad, unknownCapacityLaunchpad()], referenceHolders())

    const loadingTabs = wrapper.findAll('[data-testid="pi-companion-tab-loading"]')
    expect(loadingTabs).toHaveLength(1)
    await loadingTabs[0].trigger('click')
    await flushPromises()

    const cards = wrapper.findAll('[data-testid="pi-companion-card"]')
    expect(cards).toHaveLength(2)
    const [unknownCard, filledCard] = cards
    expect(unknownCard.text()).toContain('Amarr VIII')
    expect(unknownCard.text()).toContain(en.pi.supply.unknown)
    expect(unknownCard.find('[data-testid="pi-companion-copy"]').exists()).toBe(false)
    expect(filledCard.text()).toContain('Jita IV')
    expect(compact(filledCard.text())).toContain('9880')
    expect(compact(filledCard.text())).toContain('10000')
    const copyButtons = filledCard.findAll('[data-testid="pi-companion-copy"]')
    expect(copyButtons).toHaveLength(1)

    await copyButtons[0].trigger('click')
    await flushPromises()

    expect(writeText).toHaveBeenCalledTimes(1)
    expect(writeText).toHaveBeenCalledWith('Coolant\t13000\nMechanical Parts\t13000')
  })

  it('shows the counters and the m3 left to load in the bar and asks for the column size with the toggle button', async () => {
    const wrapper = await mountCompanion('bar', transferLaunchpads(), referenceHolders())

    const bars = wrapper.findAll('[data-testid="pi-companion-bar"]')
    expect(bars).toHaveLength(1)
    expect(countsOf(wrapper, 'pi-companion-count-transfers')).toEqual([3])
    expect(countsOf(wrapper, 'pi-companion-count-loading')).toEqual([3])
    expect(compact(bars[0].text())).toContain('1575')
    const toggles = wrapper.findAll('[data-testid="pi-companion-size-toggle"]')
    expect(toggles).toHaveLength(1)

    await toggles[0].trigger('click')

    expect(wrapper.emitted('toggle-size')).toHaveLength(1)
  })
})
