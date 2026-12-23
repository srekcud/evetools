import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ConfirmModal from '@/components/common/ConfirmModal.vue'

enableAutoUnmount(afterEach)

async function mountWithChecklist(props: Record<string, unknown> = {}) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(ConfirmModal, {
    props: { show: true, title: 'Close the project', confirmLabel: 'Close', ...props },
    slots: { default: '<ul data-testid="checklist"><li>Materials not covered</li></ul>' },
    global: { plugins: [i18n] },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

describe('ConfirmModal checklist slot', () => {
  afterEach(() => {
    document.body.style.overflow = ''
  })

  it('renders the default slot inside the dialog, left aligned, before the answer buttons', async () => {
    await mountWithChecklist()

    const dialog = document.querySelector('[role="alertdialog"]') as HTMLElement
    const checklist = dialog.querySelector('[data-testid="checklist"]') as HTMLElement
    const confirmButton = Array.from(dialog.querySelectorAll('button')).find(button => button.textContent?.trim() === 'Close') as HTMLElement
    expect(checklist).not.toBeNull()
    expect(checklist.closest('.text-left')).not.toBeNull()
    expect(checklist.compareDocumentPosition(confirmButton) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('puts the test ids on the content wrapper, the confirm button and the cancel button', async () => {
    await mountWithChecklist({ testId: 'status-confirm', confirmTestId: 'status-confirm-button', cancelTestId: 'status-confirm-cancel' })

    const content = document.querySelector('[data-testid="status-confirm"]') as HTMLElement
    expect(content.textContent).toContain('Close the project')
    expect(content.querySelector('[data-testid="checklist"]')).not.toBeNull()
    expect(document.querySelector('[data-testid="status-confirm-button"]')?.textContent?.trim()).toBe('Close')
    expect(document.querySelector('[data-testid="status-confirm-cancel"]')?.textContent?.trim()).toBe('Cancel')
  })

  it('keeps the confirm button the danger utility when no colour is given', async () => {
    await mountWithChecklist({ confirmTestId: 'status-confirm-button' })

    expect(document.querySelector('[data-testid="status-confirm-button"]')?.classList.contains('btn-danger')).toBe(true)
  })
})
