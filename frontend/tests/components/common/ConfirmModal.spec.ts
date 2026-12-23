import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ConfirmModal from '@/components/common/ConfirmModal.vue'

const CONFIRM_TITLE = 'Delete project'
const CONFIRM_LABEL = 'Delete'
const CONFIRM_MESSAGE = 'This cannot be undone'

enableAutoUnmount(afterEach)

async function mountOpenConfirmModal(message?: string) {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(ConfirmModal, {
    props: { show: true, title: CONFIRM_TITLE, confirmLabel: CONFIRM_LABEL, message },
    global: { plugins: [i18n] },
    attachTo: document.body,
  })
  await flushPromises()
  return wrapper
}

function buttonLabelled(label: string) {
  return Array.from(document.querySelectorAll('button')).find(
    (button) => button.textContent?.trim() === label,
  ) as HTMLButtonElement
}

describe('ConfirmModal', () => {
  afterEach(() => {
    document.body.style.overflow = ''
  })

  it('exposes a modal dialog labelled by its title', async () => {
    await mountOpenConfirmModal()

    const dialog = document.querySelector('[role="alertdialog"]') as HTMLElement
    expect(dialog).not.toBeNull()
    expect(dialog.getAttribute('aria-modal')).toBe('true')
    const titleId = dialog.getAttribute('aria-labelledby') as string
    expect(document.getElementById(titleId)?.textContent?.trim()).toBe(CONFIRM_TITLE)
  })

  it('emits cancel once when Escape is pressed', async () => {
    const wrapper = await mountOpenConfirmModal()

    const focused = (document.activeElement ?? document.body) as HTMLElement
    focused.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }))

    expect(wrapper.emitted('cancel')).toEqual([[]])
    expect(wrapper.emitted('confirm')).toBeUndefined()
  })

  it('emits cancel from the cancel button and confirm from the confirm button', async () => {
    const wrapper = await mountOpenConfirmModal()

    buttonLabelled('Cancel').click()
    buttonLabelled(CONFIRM_LABEL).click()

    expect(wrapper.emitted('cancel')).toEqual([[]])
    expect(wrapper.emitted('confirm')).toEqual([[]])
  })

  it('is an alertdialog that stays modal and labelled by its title', async () => {
    await mountOpenConfirmModal()

    const dialog = document.querySelector('[role="alertdialog"]') as HTMLElement
    expect(dialog).not.toBeNull()
    expect(document.querySelector('[role="dialog"]')).toBeNull()
    expect(dialog.getAttribute('aria-modal')).toBe('true')
    expect(document.getElementById(dialog.getAttribute('aria-labelledby') as string)?.textContent?.trim()).toBe(CONFIRM_TITLE)
  })

  it('describes the alertdialog with its message', async () => {
    await mountOpenConfirmModal(CONFIRM_MESSAGE)

    const dialog = document.querySelector('[role="alertdialog"]') as HTMLElement
    const describedBy = dialog.getAttribute('aria-describedby') as string
    expect(document.getElementById(describedBy)?.textContent?.trim()).toBe(CONFIRM_MESSAGE)
  })

  it('sets no aria-describedby without a message', async () => {
    await mountOpenConfirmModal()

    expect(document.querySelector('[role="alertdialog"]')?.hasAttribute('aria-describedby')).toBe(false)
  })
})
