import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiSupplyTab from '@/components/planetary/PiSupplyTab.vue'
import { apiRequest } from '@/services/api'
import type { SupplyHolders, SupplyLaunchpad } from '@/utils/planetarySupply'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import {
  COOLANT,
  FERTILIZER,
  MECHANICAL_PARTS,
  referenceLaunchpad,
  secondLaunchpad,
  supplyResponse,
  unknownCapacityLaunchpad,
} from '../../planetarySupplyFixtures'
import { X, Y, holdersOf, referenceHolders, transferLaunchpads } from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const REFERENCE_KEY = 'colony-jita-1001'
const UNKNOWN_CAPACITY_KEY = 'colony-amarr-3003'
const SUPPLY_HOLDERS_ENDPOINT = '/planetary/supply-holders'

const writeText = vi.fn()

async function mountTab(launchpads: SupplyLaunchpad[], holders: SupplyHolders = holdersOf([])) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse(launchpads))
    if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse([]))
    if (endpoint === SUPPLY_HOLDERS_ENDPOINT) return Promise.resolve(holders)
    return new Promise(() => {})
  })
  const wrapper = mount(PiSupplyTab, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountTab>>

function numbersOf(text: string): string {
  return text.replace(/[^\d.]/g, '')
}

function cellOf(wrapper: Wrapper, typeId: number, launchpadKey: string) {
  return wrapper.get(`[data-testid="pi-supply-cell"][data-type-id="${typeId}"][data-launchpad-key="${launchpadKey}"]`)
}

function totalNumber(wrapper: Wrapper, typeId: number): string {
  return numbersOf(wrapper.get(`[data-testid="pi-supply-total-cell"][data-type-id="${typeId}"]`).text())
}

function bringNumber(wrapper: Wrapper, launchpadKey: string): string {
  return numbersOf(wrapper.get(`[data-testid="pi-supply-bring"][data-launchpad-key="${launchpadKey}"]`).text())
}

function markers(wrapper: Wrapper) {
  return wrapper.findAll('[data-testid="pi-supply-rounded-down"]')
}

async function pickRounding(wrapper: Wrapper, step: string) {
  const select = wrapper.find('[data-testid="pi-supply-rounding"]')
  expect(select.exists()).toBe(true)
  await select.setValue(step)
  await flushPromises()
}

async function setDays(wrapper: Wrapper, days: string) {
  await wrapper.get('[data-testid="pi-supply-days"]').setValue(days)
  await flushPromises()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  writeText.mockReset()
  writeText.mockResolvedValue(undefined)
  Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
})

describe('PiSupplyTab rounding step', () => {
  it('offers none, 100 and 1 000 in a Round to select set on none, the grid showing the unrounded 11 520', async () => {
    const wrapper = await mountTab([referenceLaunchpad()])

    const select = wrapper.find('[data-testid="pi-supply-rounding"]')
    expect(select.exists()).toBe(true)
    expect((select.element as HTMLSelectElement).value).toBe('0')
    expect(select.findAll('option').map(option => option.attributes('value'))).toEqual(['0', '100', '1000'])
    expect(numbersOf(cellOf(wrapper, COOLANT, REFERENCE_KEY).text())).toBe('11520')
    expect(markers(wrapper)).toHaveLength(0)
  })

  it('recomputes the cells, the total column, the m3 to bring and the autonomy when the step moves to 1 000', async () => {
    const wrapper = await mountTab([referenceLaunchpad()])

    await pickRounding(wrapper, '1000')

    expect([COOLANT, MECHANICAL_PARTS, FERTILIZER].map(typeId => numbersOf(cellOf(wrapper, typeId, REFERENCE_KEY).text()))).toEqual(['12000', '12000', '12000'])
    expect(totalNumber(wrapper, COOLANT)).toBe('12000')
    expect(bringNumber(wrapper, REFERENCE_KEY)).toBe('9120.0')
    expect(wrapper.get(`[data-testid="pi-supply-autonomy"][data-launchpad-key="${REFERENCE_KEY}"]`).text()).toContain('4.2')
    expect(numbersOf(wrapper.get('[data-testid="pi-supply-total-bring"]').text())).toBe('9120.0')
  })

  it('copies the rounded totals as a multibuy list', async () => {
    const wrapper = await mountTab([referenceLaunchpad(), secondLaunchpad()])

    await pickRounding(wrapper, '100')
    await wrapper.get('[data-testid="pi-supply-copy"]').trigger('click')
    await flushPromises()

    expect(writeText).toHaveBeenCalledWith('Coolant\t21200\nMechanical Parts\t11600\nConsumer Electronics\t11600\nFertilizer\t11600\nWater\t5800')
  })

  it('gives the stock to character block the rounded needs: Alpha 2 000 X and 1 000 Y, Bravo 1 000 X', async () => {
    const wrapper = await mountTab(transferLaunchpads(), referenceHolders())

    await pickRounding(wrapper, '1000')

    const needs = wrapper.findAll('[data-testid="pi-transfer-card"]').map(card => card.findAll('[data-testid="pi-transfer-line"]').map(line => [
      line.attributes('data-type-id'),
      numbersOf(line.get('[data-testid="pi-transfer-need"]').text()),
    ]))
    expect(needs).toEqual([
      [[String(X), '2000'], [String(Y), '1000']],
      [[String(X), '1000']],
    ])
  })

  it('marks every cell of a launchpad whose capacity blocks the round-up with the down arrow, and none without rounding', async () => {
    const wrapper = await mountTab([referenceLaunchpad()])
    await setDays(wrapper, '7')

    expect(markers(wrapper)).toHaveLength(0)

    await pickRounding(wrapper, '1000')

    expect(markers(wrapper)).toHaveLength(4)
    expect(numbersOf(cellOf(wrapper, COOLANT, REFERENCE_KEY).text())).toBe('13000')
    expect(markers(wrapper)[0].attributes('title')).toBeTruthy()
    expect(bringNumber(wrapper, REFERENCE_KEY)).toBe('9880.0')

    await setDays(wrapper, '4')

    expect(markers(wrapper)).toHaveLength(0)
  })

  it('explains the figure in the title of the cell: 2 880 a day for 4 days is 11 520, rounded up to 12 000, 9 120 m3 of 10 000', async () => {
    const wrapper = await mountTab([referenceLaunchpad()])

    await pickRounding(wrapper, '1000')

    const title = cellOf(wrapper, COOLANT, REFERENCE_KEY).attributes('title') ?? ''
    expect(title).toContain('2,880')
    expect(title).toContain('4')
    expect(title).toContain('11,520')
    expect(title).toContain('12,000')
    expect(title).toContain('9,120')
    expect(title).toContain('10,000')
  })

  it('gives no title to the cells of a launchpad whose capacity is unknown', async () => {
    const wrapper = await mountTab([referenceLaunchpad(), unknownCapacityLaunchpad()])

    await pickRounding(wrapper, '1000')

    expect(cellOf(wrapper, COOLANT, UNKNOWN_CAPACITY_KEY).attributes('title')).toBeUndefined()
    expect(cellOf(wrapper, COOLANT, REFERENCE_KEY).attributes('title')).toBeTruthy()
  })
})
