import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import SafetyMarginField from '@/components/group-industry/SafetyMarginField.vue'
import { apiRequest } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const ACCOUNT_DEFAULT_PERCENT = 5
const INPUT = '[data-testid="project-safety-margin"]'
const RESET = '[data-testid="project-safety-margin-reset"]'
const HINT = '[data-testid="project-safety-margin-hint"]'

async function mountField(modelValue: number | null) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue({ rawMaterialSafetyMarginPercent: ACCOUNT_DEFAULT_PERCENT })
  const wrapper = mount(SafetyMarginField, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    props: { modelValue },
  })
  await flushPromises()
  return wrapper
}

function shownValue(wrapper: Awaited<ReturnType<typeof mountField>>): string {
  return (wrapper.get(INPUT).element as HTMLInputElement).value
}

describe('SafetyMarginField', () => {
  it('shows the account default while the project has no margin of its own', async () => {
    const wrapper = await mountField(null)

    expect(shownValue(wrapper)).toBe(String(ACCOUNT_DEFAULT_PERCENT))
    expect(wrapper.get(HINT).text()).toBe('Value from your industry settings. Added to the raw materials to buy.')
    expect(wrapper.find(RESET).exists()).toBe(false)
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
  })

  it('emits the typed margin as a whole percent within 0 and 50', async () => {
    const wrapper = await mountField(null)

    await wrapper.get(INPUT).setValue('80')
    await wrapper.get(INPUT).setValue('-3')
    await wrapper.get(INPUT).setValue('12.7')

    expect(wrapper.emitted('update:modelValue')).toEqual([[50], [0], [12]])
  })

  it('names the account default next to a margin set on the project and gives it back on reset', async () => {
    const wrapper = await mountField(10)

    expect(shownValue(wrapper)).toBe('10')
    expect(wrapper.get(HINT).text()).toBe('Specific to this project (account default: 5 %). Added to the raw materials to buy.')
    await wrapper.get(RESET).trigger('click')

    expect(wrapper.emitted('update:modelValue')).toEqual([[null]])
  })

  it('emits no margin when the field is emptied', async () => {
    const wrapper = await mountField(10)

    await wrapper.get(INPUT).setValue('')

    expect(wrapper.emitted('update:modelValue')).toEqual([[null]])
  })
})
