import { defineComponent, h } from 'vue'
import { mount, type VueWrapper } from '@vue/test-utils'
import { i18n } from '@/i18n'
import en from '@/i18n/locales/en.json'
import AddExpenseDialog from '@/components/ledger/pve/AddExpenseDialog.vue'

const AMOUNT_PLACEHOLDER = '150000000'
const EXPENSE_DESCRIPTION = 'Fuel blocks for the structure'
const ONE_AND_A_HALF_BILLION = 1_500_000_000

const InlineModal = defineComponent({
  props: { show: { type: Boolean, default: false } },
  setup(props, { slots }) {
    return () => (props.show ? h('div', [slots.title?.({ titleId: 'expense-title' }), slots.default?.()]) : null)
  },
})

function mountDialog(): VueWrapper {
  i18n.global.locale.value = 'en'
  return mount(AddExpenseDialog, {
    props: { visible: true, isSubmitting: false },
    global: { plugins: [i18n], stubs: { BaseModal: InlineModal } },
  })
}

async function fillAndSubmit(wrapper: VueWrapper, amountText: string): Promise<void> {
  await wrapper.get(`input[placeholder="${en.pve.descriptionPlaceholder}"]`).setValue(EXPENSE_DESCRIPTION)
  await wrapper.get(`input[placeholder="${AMOUNT_PLACEHOLDER}"]`).setValue(amountText)
  const addButtons = wrapper.findAll('button').filter(button => button.text() === en.common.actions.add)
  expect(addButtons).toHaveLength(1)
  await addButtons[0].trigger('click')
}

describe('AddExpenseDialog ISK amount', () => {
  it('submits the amount typed with a billions shortcut as a number', async () => {
    const wrapper = mountDialog()

    await fillAndSubmit(wrapper, '1.5b')

    const submitted = wrapper.emitted('submit') ?? []
    expect(submitted).toHaveLength(1)
    const payload = submitted[0][0] as { amount: unknown; description: string }
    expect(payload.amount).toBe(ONE_AND_A_HALF_BILLION)
    expect(typeof payload.amount).toBe('number')
    expect(payload.description).toBe(EXPENSE_DESCRIPTION)
  })

  it('refuses to submit an unreadable amount and shows the field errors', async () => {
    const wrapper = mountDialog()

    await fillAndSubmit(wrapper, 'abc')

    expect(wrapper.emitted('submit')).toBeUndefined()
    expect(wrapper.text()).toContain(en.pve.validation.amountRequired)
    expect(wrapper.find('[data-testid="isk-input-invalid"]').exists()).toBe(true)
  })
})
