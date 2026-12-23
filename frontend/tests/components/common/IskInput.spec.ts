import { mount, type VueWrapper } from '@vue/test-utils'
import { i18n } from '@/i18n'
import IskInput from '@/components/common/IskInput.vue'

const PREFILLED_AMOUNT = 150_000_000
const TWO_BILLION = 2_000_000_000
const ONE_AND_A_HALF_BILLION = 1_500_000_000

function mountInput(modelValue: number | null = null, attrs: Record<string, string> = {}): VueWrapper {
  i18n.global.locale.value = 'en'
  const wrapper = mount(IskInput, {
    props: {
      modelValue,
      'onUpdate:modelValue': (value: number | null) => wrapper.setProps({ modelValue: value }),
    },
    attrs,
    global: { plugins: [i18n] },
  })
  return wrapper
}

function typeText(wrapper: VueWrapper, text: string): Promise<void> {
  return wrapper.get('input').setValue(text)
}

function lastEmitted(wrapper: VueWrapper): unknown {
  const events = wrapper.emitted('update:modelValue') ?? []
  return events.length === 0 ? 'nothing emitted' : events[events.length - 1][0]
}

describe('IskInput', () => {
  it('emits the number of ISK for a billions shortcut', async () => {
    const wrapper = mountInput()

    await typeText(wrapper, '2b')

    expect(lastEmitted(wrapper)).toBe(TWO_BILLION)
    expect(wrapper.find('[data-testid="isk-input-invalid"]').exists()).toBe(false)
  })

  it('emits null without an invalid mark once the text is emptied', async () => {
    const wrapper = mountInput()
    await typeText(wrapper, '2b')

    await typeText(wrapper, '')

    expect(lastEmitted(wrapper)).toBeNull()
    expect(wrapper.find('[data-testid="isk-input-invalid"]').exists()).toBe(false)
    expect(wrapper.get('input').attributes('aria-invalid')).toBeUndefined()
  })

  it('emits null and marks the field invalid for an unreadable text', async () => {
    const wrapper = mountInput()

    await typeText(wrapper, '1bb')

    expect(lastEmitted(wrapper)).toBeNull()
    expect(wrapper.get('input').attributes('aria-invalid')).toBe('true')
    expect(wrapper.get('input').classes()).toContain('border-red-500')
    expect(wrapper.get('[data-testid="isk-input-invalid"]').text()).toBe('Invalid value: a number, optionally with k, m or b (e.g. 1.5m)')
    expect(wrapper.get('input').attributes('aria-describedby')).toBe(wrapper.get('[data-testid="isk-input-invalid"]').attributes('id'))
  })

  it('refuses a negative amount by emitting null and marking the field invalid', async () => {
    const wrapper = mountInput()

    await typeText(wrapper, '-5k')

    expect(lastEmitted(wrapper)).toBeNull()
    expect(wrapper.get('input').attributes('aria-invalid')).toBe('true')
    expect(wrapper.find('[data-testid="isk-input-invalid"]').exists()).toBe(true)
  })

  it('shows the full amount in ISK as a hint for a whole number', async () => {
    const wrapper = mountInput()

    await typeText(wrapper, '2b')

    expect(wrapper.get('[data-testid="isk-input-hint"]').text()).toBe('= 2,000,000,000 ISK')
  })

  it('shows the exact amount in ISK as a hint for a decimal amount', async () => {
    const wrapper = mountInput()

    await typeText(wrapper, '250.55')

    expect(lastEmitted(wrapper)).toBe(250.55)
    expect(wrapper.get('[data-testid="isk-input-hint"]').text()).toBe('= 250.55 ISK')
  })

  it('shows a value prefilled by the parent with its hint', () => {
    const wrapper = mountInput(PREFILLED_AMOUNT)

    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('150000000')
    expect(wrapper.get('[data-testid="isk-input-hint"]').text()).toBe('= 150,000,000 ISK')
  })

  it('empties the field when the parent resets a valid entry to null', async () => {
    const wrapper = mountInput()
    await typeText(wrapper, '1.5b')
    expect(lastEmitted(wrapper)).toBe(ONE_AND_A_HALF_BILLION)

    await wrapper.setProps({ modelValue: null })

    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('')
    expect(wrapper.find('[data-testid="isk-input-hint"]').exists()).toBe(false)
  })

  it('keeps an invalid text when the parent holds null', async () => {
    const wrapper = mountInput()
    await typeText(wrapper, '1bb')
    expect(lastEmitted(wrapper)).toBeNull()

    await wrapper.setProps({ modelValue: null })

    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('1bb')
    expect(wrapper.get('input').attributes('aria-invalid')).toBe('true')
  })

  it('keeps the typed text as is on blur', async () => {
    const wrapper = mountInput()
    await typeText(wrapper, '1.5b')

    await wrapper.get('input').trigger('blur')

    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('1.5b')
    expect(lastEmitted(wrapper)).toBe(ONE_AND_A_HALF_BILLION)
  })

  it('passes class, id and data-testid to the input and not to the root', () => {
    const wrapper = mountInput(null, { class: 'w-40', id: 'amount-field', 'data-testid': 'amount' })

    const input = wrapper.get('input')
    expect(input.classes()).toContain('w-40')
    expect(input.attributes('id')).toBe('amount-field')
    expect(input.attributes('data-testid')).toBe('amount')
    expect(wrapper.element.classList.contains('w-40')).toBe(false)
    expect(wrapper.element.getAttribute('data-testid')).toBeNull()
  })
})
