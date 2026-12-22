import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiCompanion from '@/components/planetary/PiCompanion.vue'
import { apiRequest } from '@/services/api'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { usePlanetaryPendingStockStore } from '@/stores/planetaryPendingStock'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { usePlanetarySupplyHoldersStore } from '@/stores/planetarySupplyHolders'
import { planLaunchpadRefill, type SupplyHolders, type SupplyLaunchpad } from '@/utils/planetarySupply'
import type { PendingOutput } from '@/utils/planetaryPickup'
import { pendingStockResponse, unknownFertilizerFromAmarrVIII, waterFromAmarr } from '../../planetaryPendingStockFixtures'
import { CONSUMER_ELECTRONICS, WATER, feedOf, supplyResponse } from '../../planetarySupplyFixtures'
import {
  ALPHA,
  BRAVO,
  X,
  Y,
  alphaFirstLaunchpad,
  alphaSecondLaunchpad,
  holdersOf,
  referenceHolders,
  transferLaunchpads,
} from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const CHECKS_STORAGE_KEY = 'piCompanionChecks'
const CHARACTER_STORAGE_KEY = 'piCompanionCharacter'
const FIVE_DAYS = 5
const ROUNDING_STEP_OF_1000 = 1000

interface CompanionOptions {
  size?: 'bar' | 'column'
  launchpads?: SupplyLaunchpad[]
  holders?: SupplyHolders
  pendingOutputs?: PendingOutput[]
  days?: number
}

async function mountCompanion(options: CompanionOptions = {}) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse(options.launchpads ?? transferLaunchpads()))
    if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse(options.pendingOutputs ?? []))
    if (endpoint === '/planetary/supply-holders') return Promise.resolve(options.holders ?? referenceHolders())
    return new Promise(() => {})
  })
  const supplyStore = usePlanetarySupplyStore()
  if (options.days !== undefined) supplyStore.daysInput = options.days
  await supplyStore.fetchInputNeeds()
  await usePlanetarySupplyHoldersStore().fetchSupplyHolders()
  await usePlanetaryPendingStockStore().fetchPendingStock()
  const wrapper = mount(PiCompanion, {
    props: { size: options.size ?? 'column' },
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

async function openLoadingTab(wrapper: Wrapper): Promise<void> {
  await wrapper.get('[data-testid="pi-companion-tab-loading"]').trigger('click')
  await flushPromises()
}

enableAutoUnmount(afterEach)

describe('PiCompanion launchpad cards', () => {
  it('greys a card when it is checked, lowers the loading counter, the footer and the m3 of the bar, keeps the check in a new session and shows the cards of the chosen character', async () => {
    const wrapper = await mountCompanion()
    await openLoadingTab(wrapper)

    const cards = wrapper.findAll('[data-testid="pi-companion-card"]')
    expect(cards.map(card => card.classes().includes('opacity-40'))).toEqual([false, false])
    expect(countsOf(wrapper, 'pi-companion-count-loading')).toEqual([3])

    await cards[0].get('[data-testid="pi-companion-card-check"]').trigger('click')
    await flushPromises()

    const checkedCards = wrapper.findAll('[data-testid="pi-companion-card"]')
    expect(checkedCards.map(card => [card.classes().includes('opacity-40'), card.classes().includes('grayscale')])).toEqual([[true, true], [false, false]])
    expect(countsOf(wrapper, 'pi-companion-count-loading')).toEqual([2])
    expect(countsOf(wrapper, 'pi-companion-count-transfers')).toEqual([3])
    expect(compact(wrapper.get('[data-testid="pi-companion-footer"]').text())).toMatch(/1\/3launchpadsloaded.*0\/3transfersgiven/)
    expect(JSON.parse(localStorage.getItem(CHECKS_STORAGE_KEY) ?? 'null')).toHaveLength(1)

    const chips = wrapper.findAll('[data-testid="pi-companion-character"]')
    expect(chips.map(chip => compact(chip.text()))).toEqual(['Alpha1/2', 'Bravo0/1'])
    await chips[1].trigger('click')
    await flushPromises()

    expect(wrapper.findAll('[data-testid="pi-companion-card"]')).toHaveLength(1)
    expect(wrapper.get('[data-testid="pi-companion-card"]').text()).toContain('Bravo I')
    expect(usePiCompanionStore().selectedCharacterId).toBe(BRAVO.characterId)
    expect(localStorage.getItem(CHARACTER_STORAGE_KEY)).toBe(String(BRAVO.characterId))

    wrapper.unmount()
    const bar = await mountCompanion({ size: 'bar' })

    expect(countsOf(bar, 'pi-companion-count-loading')).toEqual([2])
    expect(compact(bar.get('[data-testid="pi-companion-remaining-volume"]').text())).toBe('450')
  })

  it('draws the gauge from the volume after the fill, flags a launchpad too small for the duration, shows no consumption and lists the pending outputs of the colony with an unknown quantity as unknown', async () => {
    const launchpads = [
      alphaFirstLaunchpad({
        pinId: 1_201,
        planetId: 5_001,
        planetName: 'Gauge I',
        colonyId: 'colony-gauge',
        feeds: [feedOf(Y, { dailyRate: 1250, volumePerUnit: 0.5, projectedStock: 1000 })],
      }),
      alphaFirstLaunchpad({
        pinId: 1_202,
        planetId: 5_002,
        planetName: 'Limited II',
        colonyId: 'colony-limited',
        capacityM3: 750,
        feeds: [feedOf(X, { dailyRate: 500, volumePerUnit: 0.5 })],
      }),
      alphaFirstLaunchpad({
        pinId: 1_203,
        planetId: 5_003,
        planetName: 'Idle III',
        colonyId: 'colony-idle',
        feeds: [feedOf(CONSUMER_ELECTRONICS, { dailyRate: 0, volumePerUnit: 1.5 })],
      }),
      alphaFirstLaunchpad({
        pinId: 1_204,
        planetId: 5_004,
        planetName: 'Pickup IV',
        colonyId: 'colony-pickup',
        feeds: [feedOf(WATER, { dailyRate: 10, volumePerUnit: 0.25 })],
      }),
    ]
    const pendingOutputs = [
      waterFromAmarr({ colonyId: 'colony-pickup', quantity: 2400, volumePerUnit: 0.75, volumeM3: 1800 }),
      unknownFertilizerFromAmarrVIII({ colonyId: 'colony-pickup' }),
    ]
    const wrapper = await mountCompanion({ launchpads, pendingOutputs })
    await openLoadingTab(wrapper)

    const cards = wrapper.findAll('[data-testid="pi-companion-card"]')
    const summaryOf = (index: number) => ({
      planet: cards[index].text().includes(['Gauge I', 'Idle III', 'Limited II', 'Pickup IV'][index]),
      gauge: compact(cards[index].get('[data-testid="pi-companion-card-gauge"]').text()),
      width: cards[index].find('span.absolute.inset-y-0').attributes('style'),
      autonomy: cards[index].get('b').text(),
      limitedStyle: cards[index].get('b').classes().includes('text-orange-400'),
      amberBorder: cards[index].classes().includes('border-amber-500'),
      copy: cards[index].find('[data-testid="pi-companion-copy"]').exists(),
      pickups: cards[index].findAll('[data-testid="pi-companion-pickup"]').map(pickup => compact(pickup.text())),
    })

    expect(cards).toHaveLength(4)
    expect(summaryOf(0)).toEqual({ planet: true, gauge: '2500/10000m³', width: 'width: 25%;', autonomy: '4.0 d', limitedStyle: false, amberBorder: false, copy: true, pickups: [] })
    expect(summaryOf(1)).toEqual({ planet: true, gauge: '0/10000m³', width: 'width: 0%;', autonomy: en.pi.supply.noConsumption, limitedStyle: false, amberBorder: false, copy: false, pickups: [] })
    expect(summaryOf(2)).toEqual({ planet: true, gauge: '750/750m³', width: 'width: 100%;', autonomy: '3.0 d', limitedStyle: true, amberBorder: true, copy: true, pickups: [] })
    expect(summaryOf(3)).toEqual({
      planet: true,
      gauge: '10/10000m³',
      width: 'width: 0.1%;',
      autonomy: '4.0 d',
      limitedStyle: false,
      amberBorder: false,
      copy: true,
      pickups: [`Fertilizer${en.pi.supply.unknown}`, 'Water24001800m³'],
    })
    expect(compact(cards[0].text())).toContain('4000')
    expect(compact(cards[0].text())).toContain('2000m³')
  })

  it('names the unset home location, offers the way to the Stock settings and still lists the loading of the launchpads', async () => {
    const wrapper = await mountCompanion({ holders: holdersOf(referenceHolders().characters, null) })

    const unset = wrapper.findAll('[data-testid="pi-companion-home-unset"]')
    expect(unset).toHaveLength(1)
    expect(unset[0].text()).toContain(en.pi.supply.transfer.homeUnset)
    expect(wrapper.findAll('[data-testid="pi-companion-recipient-unknown"]').map(message => message.text())).toEqual([
      `${ALPHA.characterName}: transfer unknown.`,
      `${BRAVO.characterName}: transfer unknown.`,
    ])
    expect(wrapper.findAll('[data-testid="pi-companion-transfers-empty"]')).toHaveLength(0)
    expect(wrapper.emitted('open-stock')).toBeUndefined()

    await wrapper.get('[data-testid="pi-companion-open-stock"]').trigger('click')

    expect(wrapper.emitted('open-stock')).toHaveLength(1)

    await openLoadingTab(wrapper)

    expect(wrapper.findAll('[data-testid="pi-companion-card"]')).toHaveLength(2)
  })

  it('applies the shared duration to the transfers and the shared rounding step to the transfers and to the cards, and tells the duration and the step apart in the header', async () => {
    const wrapper = await mountCompanion({ days: FIVE_DAYS })
    const supplyStore = usePlanetarySupplyStore()
    const header = () => wrapper.get('[data-testid="pi-companion-refill"]').text().replace(/\s/g, ' ')
    const transfers = () => wrapper.findAll('[data-testid="pi-companion-transfer"]').map(transfer => compact(transfer.text()).replace(en.piCompanion.transfers.given, ''))

    expect(header()).toBe(`5 d · rounding ${en.pi.supply.roundingNone}`)
    expect(transfers()).toEqual(['Coolant×1200·900m³', 'MechanicalParts×100·75m³', 'Coolant×500·375m³'])

    supplyStore.roundingStep = ROUNDING_STEP_OF_1000
    await nextTick()
    await flushPromises()

    const firstLaunchpad = alphaFirstLaunchpad()
    const secondLaunchpad = alphaSecondLaunchpad()
    const firstRefill = planLaunchpadRefill(firstLaunchpad, FIVE_DAYS, ROUNDING_STEP_OF_1000)
    const secondRefill = planLaunchpadRefill(secondLaunchpad, FIVE_DAYS, ROUNDING_STEP_OF_1000)
    const coolantOf = (refill: typeof firstRefill) => refill.lines.find(line => line.typeId === X)?.quantity ?? Number.NaN
    expect(coolantOf(firstRefill)).toBe(2000)
    const alphaCoolantTransfer = coolantOf(firstRefill) + coolantOf(secondRefill) - 300
    expect(header()).toBe('5 d · rounding 1,000')
    expect(transfers()[0]).toBe(`Coolant×${alphaCoolantTransfer}·${alphaCoolantTransfer * 0.75}m³`)

    await openLoadingTab(wrapper)

    const firstCard = wrapper.findAll('[data-testid="pi-companion-card"]')[0]
    const coolantLine = firstCard.findAll('[data-testid="pi-companion-card-line"]').find(line => line.text().includes('Coolant'))
    expect(compact(coolantLine?.text() ?? '')).toContain('2000')
    expect(compact(coolantLine?.text() ?? '')).toContain('1500m³')
  })
})
