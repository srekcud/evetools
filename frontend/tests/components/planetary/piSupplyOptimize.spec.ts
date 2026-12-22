import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiSupplyTab from '@/components/planetary/PiSupplyTab.vue'
import { apiRequest } from '@/services/api'
import type { SupplyLaunchpad } from '@/utils/planetarySupply'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import {
  COOLANT,
  CONSUMER_ELECTRONICS,
  FERTILIZER,
  MECHANICAL_PARTS,
  referenceLaunchpad,
  supplyResponse,
} from '../../planetarySupplyFixtures'
import { holdersOf } from '../../planetarySupplyTransferFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const REFERENCE_KEY = 'colony-jita-1001'
const SUPPLY_HOLDERS_ENDPOINT = '/planetary/supply-holders'
const OPTIMIZE_SELECTOR = '[data-testid="pi-supply-optimize"]'
const FEED_TYPE_IDS = [COOLANT, MECHANICAL_PARTS, CONSUMER_ELECTRONICS, FERTILIZER]

async function mountTab(launchpads: SupplyLaunchpad[]) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse(launchpads))
    if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse([]))
    if (endpoint === SUPPLY_HOLDERS_ENDPOINT) return Promise.resolve(holdersOf([]))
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

function cellQuantities(wrapper: Wrapper): string[] {
  return FEED_TYPE_IDS.map(typeId => numbersOf(
    wrapper.get(`[data-testid="pi-supply-cell"][data-type-id="${typeId}"][data-launchpad-key="${REFERENCE_KEY}"]`).text(),
  ))
}

function bringNumber(wrapper: Wrapper): string {
  return numbersOf(wrapper.get(`[data-testid="pi-supply-bring"][data-launchpad-key="${REFERENCE_KEY}"]`).text())
}

async function setDays(wrapper: Wrapper, days: string) {
  await wrapper.get('[data-testid="pi-supply-days"]').setValue(days)
  await flushPromises()
}

async function pickRounding(wrapper: Wrapper, step: string) {
  await wrapper.get('[data-testid="pi-supply-rounding"]').setValue(step)
  await flushPromises()
}

async function toggleOptimize(wrapper: Wrapper) {
  const button = wrapper.find(OPTIMIZE_SELECTOR)
  expect(button.exists()).toBe(true)
  await button.trigger('click')
  await flushPromises()
}

function pressedOf(wrapper: Wrapper): string | undefined {
  const button = wrapper.find(OPTIMIZE_SELECTOR)
  expect(button.exists()).toBe(true)
  return button.attributes('aria-pressed')
}

enableAutoUnmount(afterEach)

describe('PiSupplyTab optimized refill toggle', () => {
  it('is off by default, then fills to capacity on click: 13 200, 13 200, 13 100, 13 100 and 9 994 m3 with the hint for 7 days', async () => {
    const wrapper = await mountTab([referenceLaunchpad()])
    await setDays(wrapper, '7')
    await pickRounding(wrapper, '100')

    expect(pressedOf(wrapper)).toBe('false')
    expect(cellQuantities(wrapper)).toEqual(['13100', '13100', '13100', '13100'])
    expect(bringNumber(wrapper)).toBe('9956')
    expect(wrapper.text()).not.toContain('Filled to capacity, up to 7 days per planet')

    await toggleOptimize(wrapper)

    expect(pressedOf(wrapper)).toBe('true')
    expect(cellQuantities(wrapper)).toEqual(['13200', '13200', '13100', '13100'])
    expect(bringNumber(wrapper)).toBe('9994')
    expect(wrapper.text()).toContain('Filled to capacity, up to 7 days per planet')
    expect((wrapper.get('[data-testid="pi-supply-days"]').element as HTMLInputElement).value).toBe('7')
    expect((wrapper.get('[data-testid="pi-supply-rounding"]').element as HTMLSelectElement).value).toBe('100')
  })

  it('returns to the manual quantities and hides the hint on a second click', async () => {
    const wrapper = await mountTab([referenceLaunchpad()])
    await setDays(wrapper, '7')
    await pickRounding(wrapper, '100')

    await toggleOptimize(wrapper)
    await toggleOptimize(wrapper)

    expect(pressedOf(wrapper)).toBe('false')
    expect(cellQuantities(wrapper)).toEqual(['13100', '13100', '13100', '13100'])
    expect(bringNumber(wrapper)).toBe('9956')
    expect(wrapper.text()).not.toContain('Filled to capacity, up to 7 days per planet')
  })

  it('is disabled while the days are invalid', async () => {
    const wrapper = await mountTab([referenceLaunchpad()])

    expect(wrapper.find(OPTIMIZE_SELECTOR).exists()).toBe(true)
    expect((wrapper.get(OPTIMIZE_SELECTOR).element as HTMLButtonElement).disabled).toBe(false)

    await setDays(wrapper, '91')

    expect(wrapper.find('[data-testid="pi-supply-days-invalid"]').exists()).toBe(true)
    expect((wrapper.get(OPTIMIZE_SELECTOR).element as HTMLButtonElement).disabled).toBe(true)
  })
})
