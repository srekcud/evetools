import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import PiPlannerTab from '@/components/planetary/PiPlannerTab.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import type { PlannerAccount } from '@/utils/planetaryPlanets'
import {
  ALMA_CHARACTER_ID,
  BRAN_CHARACTER_ID,
  COOLANT,
  PLANNER_ACCOUNT,
  PLANNER_CATALOG,
  PLANNER_MARKET,
  WATER,
  withMaxPlanets,
} from '../../planetaryPlannerFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

async function mountTab(account: PlannerAccount = PLANNER_ACCOUNT) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint === '/planetary/planner/account') return { id: 'account', ...account }
    if (endpoint === '/planetary/planner/market') return { id: 'market', ...PLANNER_MARKET }
    if (endpoint === '/planetary/templates') return []
    return { id: 'planner', ...PLANNER_CATALOG }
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

async function addCoolant(wrapper: Wrapper) {
  await wrapper.get('[data-testid="planner-add-select"]').setValue(String(COOLANT))
  await flushPromises()
}

function targetInput(wrapper: Wrapper) {
  return wrapper.get('[data-testid="planner-target-input"]')
}

function inputValue(wrapper: Wrapper): string {
  return (targetInput(wrapper).element as HTMLInputElement).value
}

enableAutoUnmount(afterEach)

describe('PiPlannerProductions maximum production button', () => {
  it('fills the target with 15600 per day on click and follows the plan live when the target is edited: 10 planets of 10, then 2 planets of 10 for 2400 per day, button still enabled', async () => {
    const wrapper = await mountTab()
    await addCoolant(wrapper)
    const button = wrapper.get('[data-testid="planner-max-production"]')

    await button.trigger('click')
    await flushPromises()

    expect(inputValue(wrapper)).toBe('15600')
    expect(wrapper.get('[data-testid="planner-max-usage"]').attributes()).toMatchObject({ 'data-planets': '10', 'data-budget': '10' })

    await targetInput(wrapper).setValue('2400')
    await flushPromises()

    expect(wrapper.get('[data-testid="planner-max-usage"]').attributes()).toMatchObject({ 'data-planets': '2', 'data-budget': '10' })
    expect(button.attributes('disabled')).toBeUndefined()
  })

  it('shows the does-not-fit reason on click and keeps the target of 120 per day when the account has 0 planets', async () => {
    const wrapper = await mountTab(withMaxPlanets(PLANNER_ACCOUNT, { [ALMA_CHARACTER_ID]: 0, [BRAN_CHARACTER_ID]: 0 }))
    await addCoolant(wrapper)

    await wrapper.get('[data-testid="planner-max-production"]').trigger('click')
    await flushPromises()

    expect(wrapper.get('[data-testid="planner-max-reason"]').attributes('data-reason')).toBe('doesNotFit')
    expect(inputValue(wrapper)).toBe('120')
  })

  const disabledCases = [
    { reason: 'noProductions', usageShown: false, account: PLANNER_ACCOUNT, withProduction: false, makeWater: false },
    { reason: 'unknownBudget', usageShown: false, account: withMaxPlanets(PLANNER_ACCOUNT, { [BRAN_CHARACTER_ID]: null }), withProduction: true, makeWater: false },
    { reason: 'incomplete', usageShown: true, account: { ...PLANNER_ACCOUNT, extractionYields: [] }, withProduction: true, makeWater: true },
  ]

  it.each(disabledCases)('disables the button with the $reason reason, changes no target on click and shows the usage line: $usageShown', async ({ reason, usageShown, account, withProduction, makeWater }) => {
    const wrapper = await mountTab(account)
    if (withProduction) await addCoolant(wrapper)
    if (makeWater) {
      usePlanetaryPlannerStore().setChoice(WATER, 'produce')
      await flushPromises()
    }
    const button = wrapper.get('[data-testid="planner-max-production"]')

    await button.trigger('click')
    await flushPromises()

    expect(button.attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-testid="planner-max-reason"]').attributes('data-reason')).toBe(reason)
    expect(wrapper.find('[data-testid="planner-max-usage"]').exists()).toBe(usageShown)
    if (withProduction) expect(inputValue(wrapper)).toBe('120')
  })
})
