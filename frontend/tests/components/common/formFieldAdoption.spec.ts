import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import type { VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import MiningValuationControls from '@/components/ledger/MiningValuationControls.vue'
import NotificationPreferencesForm from '@/components/notifications/NotificationPreferencesForm.vue'
import PiPlannerTab from '@/components/planetary/PiPlannerTab.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { ValidationError, apiRequest } from '@/services/api'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import {
  BROADCAST_NODE,
  HEAVY_METALS,
  PLANNER_ACCOUNT,
  PLANNER_CATALOG,
  PLANNER_MARKET,
  REACTIVE_METALS,
  ROBOTICS,
  TOXIC_METALS,
  WATER,
} from '../../planetaryPlannerFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

vi.mock('@/composables/usePushNotifications', () => ({
  usePushNotifications: () => ({
    isSupported: { value: true },
    permission: { value: 'granted' },
    requestPermission: vi.fn(),
    subscribe: vi.fn(),
  }),
}))

const REFUSED_HOST_MESSAGE = 'The webhook host must be discord.com'
const EXPORT_TAX_LABEL = en.ledger.mining.exportTax
const INVALID_TARGET_MESSAGE = en.pi.planner.productions.targetInvalid
const INVALID_YIELD_MESSAGE = en.pi.planner.planets.yield.invalid
const EXPORT_TAX_INPUT = 'input[type="number"]'

function i18nPlugin() {
  return createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
}

function describedAlert(wrapper: VueWrapper, input: { attributes: (name: string) => string | undefined }) {
  const ids = (input.attributes('aria-describedby') ?? '').split(' ').filter(id => id !== '')
  return ids.map(id => wrapper.find(`#${id}`)).find(element => element.exists() && element.attributes('role') === 'alert')
}

async function mountPlanner() {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((async (endpoint: string) => {
    if (endpoint === '/planetary/planner/account') return { id: 'account', ...PLANNER_ACCOUNT }
    if (endpoint === '/planetary/planner/market') return { id: 'market', ...PLANNER_MARKET }
    if (endpoint === '/planetary/templates') return []
    return { id: 'planner', ...PLANNER_CATALOG }
  }) as never)
  const wrapper = mount(PiPlannerTab, {
    global: { plugins: [i18nPlugin()], stubs: { RouterLink: RouterLinkStub } },
  })
  usePlanetaryPlannerStore().setPlanetMode('perTier')
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

describe('FormField adoption', () => {
  it('links the Discord webhook url error to its input and announces it', async () => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string, options?: RequestInit) => {
      if (endpoint === '/me/notification-preferences') return { preferences: [] }
      if (endpoint === '/me/discord-webhook' && options?.method === 'PUT') {
        throw new ValidationError({
          '@type': 'ConstraintViolationList',
          status: 422,
          violations: [{ propertyPath: 'url', message: REFUSED_HOST_MESSAGE }],
          description: `url: ${REFUSED_HOST_MESSAGE}`,
          detail: `url: ${REFUSED_HOST_MESSAGE}`,
        })
      }
      if (endpoint === '/me/discord-webhook') return { configured: false }
      throw new Error(`unexpected request ${endpoint}`)
    })
    const wrapper = mount(NotificationPreferencesForm, {
      props: { showCancel: false },
      global: { plugins: [i18nPlugin()] },
    })
    await flushPromises()
    const input = wrapper.get('[data-testid="discord-webhook-url-input"]')
    expect(input.attributes('aria-invalid')).toBe('false')

    await input.setValue('https://discord.com.evil.io/api/webhooks/1/x')
    await wrapper.get('[data-testid="discord-webhook-save"]').trigger('click')
    await flushPromises()

    expect(input.attributes('aria-invalid')).toBe('true')
    expect(describedAlert(wrapper, input)?.text()).toBe(REFUSED_HOST_MESSAGE)
  })

  it('links the invalid production target message to its input and announces it', async () => {
    const wrapper = await mountPlanner()
    await wrapper.get('[data-testid="planner-add-select"]').setValue(String(BROADCAST_NODE))
    await flushPromises()
    const input = wrapper.get('[data-testid="planner-target-input"]')
    expect(describedAlert(wrapper, input)).toBeUndefined()

    await input.setValue('-3')
    await flushPromises()

    expect(input.attributes('aria-invalid')).toBe('true')
    expect(describedAlert(wrapper, input)?.text()).toBe(INVALID_TARGET_MESSAGE)
  })

  it('links the invalid planet yield message to its input and announces it', async () => {
    const wrapper = await mountPlanner()
    await wrapper.get('[data-testid="planner-add-select"]').setValue(String(ROBOTICS))
    await flushPromises()
    for (const typeId of [WATER, REACTIVE_METALS, TOXIC_METALS]) {
      await wrapper.get(`[data-testid="planner-tree-row"][data-type-id="${typeId}"] [data-choice="produce"]`).trigger('click')
    }
    await flushPromises()
    const input = wrapper.get(`[data-testid="planets-row"][data-key="${HEAVY_METALS}"] [data-testid="planets-yield-input"]`)

    await input.setValue('abc')
    await flushPromises()

    expect(input.attributes('aria-invalid')).toBe('true')
    expect(describedAlert(wrapper, input)?.text()).toBe(INVALID_YIELD_MESSAGE)
  })

  it('keeps the original look of the Discord webhook url label', async () => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === '/me/notification-preferences') return { preferences: [] }
      if (endpoint === '/me/discord-webhook') return { configured: false }
      throw new Error(`unexpected request ${endpoint}`)
    })
    const wrapper = mount(NotificationPreferencesForm, {
      props: { showCancel: false },
      global: { plugins: [i18nPlugin()] },
    })
    await flushPromises()
    const input = wrapper.get('[data-testid="discord-webhook-url-input"]')

    expect(wrapper.get(`label[for="${input.attributes('id')}"]`).classes()).toEqual(['block', 'text-xs', 'text-slate-400', 'mb-1'])
  })

  it('shows the invalid production target message under the whole row, as before', async () => {
    const wrapper = await mountPlanner()
    await wrapper.get('[data-testid="planner-add-select"]').setValue(String(BROADCAST_NODE))
    await flushPromises()
    const input = wrapper.get('[data-testid="planner-target-input"]')

    await input.setValue('-3')
    await flushPromises()

    const alert = describedAlert(wrapper, input)
    const row = wrapper.get('[data-testid="planner-production-planets"]').element.parentElement as HTMLElement
    expect(row.contains(alert?.element as Node)).toBe(false)
    expect(alert?.element.previousElementSibling).toBe(row)
  })

  it('lays the mining export tax out on its original single row', () => {
    setActivePinia(createPinia())
    const wrapper = mount(MiningValuationControls, {
      props: { structure: { id: null, name: '' }, exportTax: 400 },
      global: { plugins: [i18nPlugin()] },
    })
    const input = wrapper.get(EXPORT_TAX_INPUT)

    expect((input.element.parentElement as HTMLElement).className).toBe('flex items-center gap-1')
  })

  it('gives the mining export tax input a real label', () => {
    setActivePinia(createPinia())
    const wrapper = mount(MiningValuationControls, {
      props: { structure: { id: null, name: '' }, exportTax: 400 },
      global: { plugins: [i18nPlugin()] },
    })
    const input = wrapper.get(EXPORT_TAX_INPUT)
    const label = wrapper.get(`label[for="${input.attributes('id')}"]`)

    expect(label.text()).toContain(EXPORT_TAX_LABEL)
  })

  it('keeps the export tax emitting its value as typed', async () => {
    setActivePinia(createPinia())
    const wrapper = mount(MiningValuationControls, {
      props: { structure: { id: null, name: '' }, exportTax: 400 },
      global: { plugins: [i18nPlugin()] },
    })

    await wrapper.get(EXPORT_TAX_INPUT).setValue('700')

    expect(wrapper.emitted('update:exportTax')?.at(-1)).toEqual([700])
  })
})
