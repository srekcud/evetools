import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import MaxJobDurationField from '@/components/group-industry/MaxJobDurationField.vue'
import { apiRequest } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const USER_DEFAULT_DAYS = 2
const INPUT = '[data-testid="project-max-job-duration"]'
const RESET = '[data-testid="project-max-job-duration-reset"]'

async function mountField(modelValue: number | null) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue({ maxJobDurationDays: USER_DEFAULT_DAYS })
  const wrapper = mount(MaxJobDurationField, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    props: { modelValue },
  })
  await flushPromises()
  return wrapper
}

function shownValue(wrapper: Awaited<ReturnType<typeof mountField>>): string {
  return (wrapper.get(INPUT).element as HTMLInputElement).value
}

describe('MaxJobDurationField', () => {
  it('shows the user setting while the project has no duration of its own', async () => {
    const wrapper = await mountField(null)

    expect(shownValue(wrapper)).toBe(String(USER_DEFAULT_DAYS))
    expect(wrapper.find(RESET).exists()).toBe(false)
    expect(wrapper.emitted('update:modelValue')).toBeUndefined()
  })

  it('emits the typed duration, raised to the minimum', async () => {
    const wrapper = await mountField(null)

    await wrapper.get(INPUT).setValue('0.1')

    expect(wrapper.emitted('update:modelValue')).toEqual([[0.5]])
  })

  it('gives the duration back to the user setting on reset', async () => {
    const wrapper = await mountField(7)

    expect(shownValue(wrapper)).toBe('7')
    await wrapper.get(RESET).trigger('click')

    expect(wrapper.emitted('update:modelValue')).toEqual([[null]])
  })
})
