import { enableAutoUnmount, mount } from '@vue/test-utils'
import { defineComponent } from 'vue'
import FormField from '@/components/common/FormField.vue'

const LABEL = 'Export tax'
const HELP = 'Applied per cubic metre'
const ERROR = 'Must be a positive number'

const INPUT_SLOT = '<template #default="{ id, describedBy, invalid }"><input :id="id" :aria-describedby="describedBy" :aria-invalid="invalid" data-testid="field-input" /></template>'

function mountField(props: Record<string, unknown> = {}) {
  return mount(FormField, {
    props: { label: LABEL, ...props },
    slots: { default: INPUT_SLOT },
  })
}

function describedByIds(input: { attributes: (name: string) => string | undefined }): string[] {
  return (input.attributes('aria-describedby') ?? '').split(' ').filter(id => id !== '')
}

enableAutoUnmount(afterEach)

describe('FormField', () => {
  it('ties the visible label to the input through a generated id', () => {
    const wrapper = mountField()
    const input = wrapper.get('[data-testid="field-input"]')

    expect(input.attributes('id')).toBeTruthy()
    expect(wrapper.get('label').attributes('for')).toBe(input.attributes('id'))
    expect(wrapper.get('label').text()).toContain(LABEL)
  })

  it('gives two fields of the same page different ids', () => {
    const Page = defineComponent({
      components: { FormField },
      template: `<div><FormField label="First"><template #default="{ id, describedBy, invalid }"><input :id="id" :aria-describedby="describedBy" :aria-invalid="invalid" /></template></FormField><FormField label="Second"><template #default="{ id, describedBy, invalid }"><input :id="id" :aria-describedby="describedBy" :aria-invalid="invalid" /></template></FormField></div>`,
    })
    const [first, second] = mount(Page).findAll('input').map(input => input.attributes('id'))

    expect(first).toBeTruthy()
    expect(first).not.toBe(second)
  })

  it('uses the id it is given instead of a generated one', () => {
    const wrapper = mountField({ id: 'export-tax' })

    expect(wrapper.get('[data-testid="field-input"]').attributes('id')).toBe('export-tax')
    expect(wrapper.get('label').attributes('for')).toBe('export-tax')
  })

  it('keeps the label for assistive technologies only when it is hidden', () => {
    const wrapper = mountField({ labelHidden: true })

    expect(wrapper.get('label').classes()).toContain('sr-only')
    expect(wrapper.get('label').attributes('for')).toBe(wrapper.get('[data-testid="field-input"]').attributes('id'))
  })

  it('links the help text to the input and leaves the input valid', () => {
    const wrapper = mountField({ help: HELP })
    const input = wrapper.get('[data-testid="field-input"]')
    const [helpId] = describedByIds(input)

    expect(wrapper.get(`#${helpId}`).text()).toBe(HELP)
    expect(input.attributes('aria-invalid')).toBe('false')
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  })

  it('announces the error as an alert, flags the input invalid and links the error to it', () => {
    const wrapper = mountField({ error: ERROR })
    const input = wrapper.get('[data-testid="field-input"]')
    const alert = wrapper.get('[role="alert"]')

    expect(alert.text()).toBe(ERROR)
    expect(describedByIds(input)).toContain(alert.attributes('id'))
    expect(input.attributes('aria-invalid')).toBe('true')
  })

  it('links both the help and the error when both are shown', () => {
    const wrapper = mountField({ help: HELP, error: ERROR })
    const input = wrapper.get('[data-testid="field-input"]')
    const linked = describedByIds(input)

    expect(linked).toHaveLength(2)
    expect(linked.map(id => wrapper.get(`#${id}`).text())).toEqual([HELP, ERROR])
  })

  it('sets no aria-describedby when there is neither help nor error', () => {
    const wrapper = mountField()

    expect(wrapper.get('[data-testid="field-input"]').attributes('aria-describedby')).toBeUndefined()
  })

  it('drops the alert and the invalid flag once the error is cleared', async () => {
    const wrapper = mountField({ error: ERROR })

    await wrapper.setProps({ error: null })

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="field-input"]').attributes('aria-invalid')).toBe('false')
    expect(wrapper.get('[data-testid="field-input"]').attributes('aria-describedby')).toBeUndefined()
  })

  it('renders the label with the class it is given, to keep the look of the field it replaces', () => {
    const wrapper = mountField({ labelClass: 'block text-xs text-slate-400 mb-1' })

    expect(wrapper.get('label').classes()).toEqual(['block', 'text-xs', 'text-slate-400', 'mb-1'])
  })

  it('lays an inline field out on one row with a small gap when it shows neither help nor error', () => {
    const wrapper = mountField({ inline: true })

    expect(wrapper.classes()).toEqual(['flex', 'items-center', 'gap-1'])
  })

  it('lets an inline field wrap its help or error under the row', () => {
    const wrapper = mountField({ inline: true, error: ERROR })

    expect(wrapper.classes()).toEqual(expect.arrayContaining(['flex', 'flex-wrap', 'items-center']))
  })
})
