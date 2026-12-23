import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import BaseModal from '@/components/common/BaseModal.vue'

const MODAL_TITLE = 'Delete stockpile'
const MODAL_DESCRIPTION = 'This removes the stockpile and its targets'
const FOOTER_SLOT = '<button id="footer-action">Apply</button>'
const CUSTOM_TITLE_SLOT = '<h3 id="custom-title">Custom</h3>'
const VIEWPORT_HEIGHT_CAP = 'max-h-[calc(100dvh-2rem)]'
const TITLE_SLOT_WITH_CLOSE_BUTTON = '<h3 id="custom-title">Custom</h3><button id="header-close" data-modal-close>Close</button>'
const ACTIONS_SLOT =
  '<button id="cancel-action">Cancel</button><input id="quantity-input" /><button id="save-action">Save</button>'
const TEXT_ONLY_SLOT = '<p id="notice-text">Nothing to edit</p>'
const BODY_OVERFLOW_BEFORE_OPENING = 'auto'

let mountedWrappers: VueWrapper[] = []

function mountModal(
  show: boolean,
  slot: string = ACTIONS_SLOT,
  extraProps: Record<string, unknown> = {},
  extraSlots: Record<string, string> = {},
) {
  const host = document.createElement('div')
  host.id = 'modal-host'
  document.body.appendChild(host)
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(BaseModal, {
    props: { show, title: MODAL_TITLE, ...extraProps },
    slots: { default: slot, ...extraSlots },
    global: { plugins: [i18n] },
    attachTo: host,
  })
  mountedWrappers.push(wrapper)
  return { wrapper, host }
}

function addTrigger() {
  const trigger = document.createElement('button')
  trigger.id = 'open-modal-trigger'
  document.body.appendChild(trigger)
  trigger.focus()
  return trigger
}

function byId(id: string) {
  return document.getElementById(id) as HTMLElement
}

function pressKey(key: string, shiftKey = false) {
  const target = (document.activeElement ?? document.body) as HTMLElement
  target.dispatchEvent(new KeyboardEvent('keydown', { key, shiftKey, bubbles: true, cancelable: true }))
}

async function open(wrapper: VueWrapper) {
  await wrapper.setProps({ show: true })
  await flushPromises()
}

async function close(wrapper: VueWrapper) {
  await wrapper.setProps({ show: false })
  await flushPromises()
}

describe('BaseModal', () => {
  beforeEach(() => {
    document.body.style.overflow = BODY_OVERFLOW_BEFORE_OPENING
  })

  afterEach(() => {
    mountedWrappers.forEach((wrapper) => wrapper.unmount())
    mountedWrappers = []
    document.body.innerHTML = ''
    document.body.style.overflow = ''
  })

  it('renders nothing while closed', () => {
    mountModal(false)

    expect(document.getElementById('cancel-action')).toBeNull()
    expect(document.querySelector('[role="dialog"]')).toBeNull()
  })

  it('teleports its content to the body, outside the parent element', async () => {
    const { wrapper, host } = mountModal(false)

    await open(wrapper)

    const firstAction = byId('cancel-action')
    expect(document.body.contains(firstAction)).toBe(true)
    expect(host.contains(firstAction)).toBe(false)
  })

  it('exposes a modal dialog labelled by its title', async () => {
    const { wrapper } = mountModal(false)

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    expect(dialog).not.toBeNull()
    expect(dialog.getAttribute('aria-modal')).toBe('true')
    const titleId = dialog.getAttribute('aria-labelledby') as string
    expect(titleId).toBeTruthy()
    expect(document.getElementById(titleId)?.textContent?.trim()).toBe(MODAL_TITLE)
    expect(dialog.contains(document.getElementById(titleId))).toBe(true)
  })

  it('moves the focus to the first focusable element on opening', async () => {
    addTrigger()
    const { wrapper } = mountModal(false)

    await open(wrapper)

    expect(document.activeElement).toBe(byId('cancel-action'))
  })

  it('moves the focus to the dialog container when it has no focusable element', async () => {
    addTrigger()
    const { wrapper } = mountModal(false, TEXT_ONLY_SLOT)

    await open(wrapper)

    expect(document.activeElement).toBe(document.querySelector('[role="dialog"]'))
  })

  it('wraps Tab from the last focusable element back to the first one', async () => {
    const { wrapper } = mountModal(false)
    await open(wrapper)
    byId('save-action').focus()

    pressKey('Tab')

    expect(document.activeElement).toBe(byId('cancel-action'))
  })

  it('wraps Shift+Tab from the first focusable element to the last one', async () => {
    const { wrapper } = mountModal(false)
    await open(wrapper)
    byId('cancel-action').focus()

    pressKey('Tab', true)

    expect(document.activeElement).toBe(byId('save-action'))
  })

  it('wraps Tab from the last body control back to a close button of the title slot', async () => {
    const { wrapper } = mountModal(false, ACTIONS_SLOT, {}, { title: TITLE_SLOT_WITH_CLOSE_BUTTON })
    await open(wrapper)
    byId('save-action').focus()

    pressKey('Tab')

    expect(document.activeElement).toBe(byId('header-close'))
  })

  it('moves the focus between body controls without wrapping', async () => {
    const { wrapper } = mountModal(false)
    await open(wrapper)
    byId('quantity-input').focus()

    pressKey('Tab', true)

    expect(document.activeElement).toBe(byId('quantity-input'))
  })

  it('skips a close button of the title slot when it moves the focus in on opening', async () => {
    addTrigger()
    const { wrapper } = mountModal(false, ACTIONS_SLOT, {}, { title: TITLE_SLOT_WITH_CLOSE_BUTTON })

    await open(wrapper)

    expect(document.activeElement).toBe(byId('cancel-action'))
  })

  it('emits close once when Escape is pressed', async () => {
    const { wrapper } = mountModal(false)
    await open(wrapper)

    pressKey('Escape')

    expect(wrapper.emitted('close')).toEqual([[]])
  })

  it('gives the focus back to the trigger on closing', async () => {
    const trigger = addTrigger()
    const { wrapper } = mountModal(false)
    await open(wrapper)
    byId('quantity-input').focus()

    await close(wrapper)

    expect(document.activeElement).toBe(trigger)
  })

  it('locks the page scroll on opening and restores it on closing', async () => {
    const { wrapper } = mountModal(false)

    await open(wrapper)
    expect(document.body.style.overflow).toBe('hidden')

    await close(wrapper)
    expect(document.body.style.overflow).toBe(BODY_OVERFLOW_BEFORE_OPENING)
  })

  it('focuses, locks and restores the same way on a second opening', async () => {
    const trigger = addTrigger()
    const { wrapper } = mountModal(false)
    await open(wrapper)
    await close(wrapper)

    await open(wrapper)

    expect(document.activeElement).toBe(byId('cancel-action'))
    expect(document.querySelectorAll('[role="dialog"]')).toHaveLength(1)
    expect(document.body.style.overflow).toBe('hidden')

    await close(wrapper)

    expect(document.activeElement).toBe(trigger)
    expect(document.body.style.overflow).toBe(BODY_OVERFLOW_BEFORE_OPENING)
  })

  it('restores the page scroll when unmounted while open', async () => {
    const { wrapper } = mountModal(false)
    await open(wrapper)
    expect(document.body.style.overflow).toBe('hidden')

    wrapper.unmount()
    mountedWrappers = []

    expect(document.body.style.overflow).toBe(BODY_OVERFLOW_BEFORE_OPENING)
  })

  it('gives the focus back to the trigger when unmounted while open', async () => {
    const trigger = addTrigger()
    const { wrapper } = mountModal(false)
    await open(wrapper)
    byId('quantity-input').focus()
    expect(document.activeElement).toBe(byId('quantity-input'))

    wrapper.unmount()
    mountedWrappers = []

    expect(document.activeElement).toBe(trigger)
  })

  it('leaves the focus alone when unmounted while closed', async () => {
    const trigger = addTrigger()
    const { wrapper } = mountModal(false)
    await open(wrapper)
    await close(wrapper)
    const other = document.createElement('button')
    document.body.appendChild(other)
    other.focus()

    wrapper.unmount()
    mountedWrappers = []

    expect(document.activeElement).toBe(other)
    expect(document.activeElement).not.toBe(trigger)
  })

  it('renders the title as the original unstyled heading without a close button by default', async () => {
    const { wrapper } = mountModal(false)

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    const heading = dialog.querySelector('h2') as HTMLElement
    expect(heading.textContent?.trim()).toBe(MODAL_TITLE)
    expect(heading.id).toBe(dialog.getAttribute('aria-labelledby'))
    expect(heading.className).toBe('')
    expect(dialog.querySelector(`button[aria-label="${en.common.actions.close}"]`)).toBeNull()
  })

  it('replaces the built-in header when a title slot is given', async () => {
    const { wrapper } = mountModal(false, ACTIONS_SLOT, {}, { title: CUSTOM_TITLE_SLOT })

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    expect(byId('custom-title')).not.toBeNull()
    expect(dialog.querySelector('h2')).toBeNull()
    expect(dialog.querySelector(`button[aria-label="${en.common.actions.close}"]`)).toBeNull()
  })

  it('keeps the original panel: no viewport height cap and the body rendered straight in the panel', async () => {
    const { wrapper } = mountModal(false)

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    expect(dialog.className).not.toContain(VIEWPORT_HEIGHT_CAP)
    expect(dialog.className).not.toContain('flex-col')
    expect(byId('quantity-input').parentElement).toBe(dialog)
  })

  it('renders the footer slot after the body in the original bordered footer row', async () => {
    const { wrapper } = mountModal(false, ACTIONS_SLOT, {}, { footer: FOOTER_SLOT })

    await open(wrapper)

    const footerAction = byId('footer-action')
    const footerRow = footerAction.parentElement as HTMLElement
    expect(byId('save-action').compareDocumentPosition(footerAction) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
    expect(footerRow.className.split(' ')).toEqual(expect.arrayContaining(['flex', 'justify-end', 'px-6', 'py-4', 'border-t', 'border-slate-800']))
  })

  it('renders no footer area without a footer slot', async () => {
    const { wrapper } = mountModal(false)

    await open(wrapper)

    expect(byId('footer-action')).toBeNull()
    expect(document.querySelectorAll('[role="dialog"] .border-t')).toHaveLength(0)
  })

  it('links the description prop to the dialog with aria-describedby', async () => {
    const { wrapper } = mountModal(false, ACTIONS_SLOT, { description: MODAL_DESCRIPTION })

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    const describedBy = dialog.getAttribute('aria-describedby') as string
    expect(describedBy).toBeTruthy()
    expect(document.getElementById(describedBy)?.textContent?.trim()).toBe(MODAL_DESCRIPTION)
  })

  it('links a description slot to the dialog with aria-describedby', async () => {
    const { wrapper } = mountModal(false, ACTIONS_SLOT, {}, { description: '<span id="described">Slot text</span>' })

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    const describedBy = dialog.getAttribute('aria-describedby') as string
    expect(document.getElementById(describedBy)?.contains(byId('described'))).toBe(true)
  })

  it('sets no aria-describedby without a description', async () => {
    const { wrapper } = mountModal(false)

    await open(wrapper)

    expect(document.querySelector('[role="dialog"]')?.hasAttribute('aria-describedby')).toBe(false)
  })

  it('uses the alertdialog role when asked', async () => {
    const { wrapper } = mountModal(false, ACTIONS_SLOT, { role: 'alertdialog' })

    await open(wrapper)

    expect(document.querySelector('[role="alertdialog"]')).not.toBeNull()
    expect(document.querySelector('[role="dialog"]')).toBeNull()
  })

  it('renders the drawer variant as a right panel that keeps the dialog behaviour', async () => {
    const trigger = addTrigger()
    const { wrapper } = mountModal(false, ACTIONS_SLOT, { variant: 'drawer' })

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    expect(dialog.getAttribute('aria-modal')).toBe('true')
    expect(dialog.className.split(' ')).toEqual(expect.arrayContaining(['absolute', 'top-0', 'right-0', 'bottom-0', 'max-w-md', 'border-l', 'overflow-y-auto', 'drawer-panel']))
    expect(dialog.className).not.toContain('rounded-2xl')
    expect(dialog.parentElement?.className).not.toContain('items-center')
    expect(dialog.previousElementSibling?.className.split(' ')).toEqual(expect.arrayContaining(['bg-slate-950/60', 'backdrop-blur-sm']))
    expect(document.activeElement).toBe(byId('cancel-action'))

    pressKey('Escape')
    expect(wrapper.emitted('close')).toEqual([[]])

    await close(wrapper)
    expect(document.activeElement).toBe(trigger)
  })

  it('lets only the topmost of two stacked modals react to Escape', async () => {
    const { wrapper: lower } = mountModal(false)
    await open(lower)
    const upper = mount(BaseModal, {
      props: { show: false, title: 'Nested' },
      slots: { default: '<button id="nested-action">Nested action</button>' },
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
      attachTo: document.body,
    })
    mountedWrappers.push(upper)
    await open(upper)
    expect(document.activeElement).toBe(byId('nested-action'))

    pressKey('Escape')
    expect(upper.emitted('close')).toEqual([[]])
    expect(lower.emitted('close')).toBeUndefined()
  })

  it('gives the keyboard back to the lower modal once the upper one closes', async () => {
    const { wrapper: lower } = mountModal(false)
    await open(lower)
    const upper = mount(BaseModal, {
      props: { show: false, title: 'Nested' },
      slots: { default: '<button id="nested-action">Nested action</button>' },
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
      attachTo: document.body,
    })
    mountedWrappers.push(upper)
    await open(upper)
    await close(upper)

    pressKey('Escape')

    expect(lower.emitted('close')).toEqual([[]])
  })

  it('keeps the centred modal layout by default', async () => {
    const { wrapper } = mountModal(false)

    await open(wrapper)

    const dialog = document.querySelector('[role="dialog"]') as HTMLElement
    expect(dialog.className).toContain('rounded-2xl')
    expect(dialog.parentElement?.className).toContain('items-center')
    expect(dialog.className).not.toContain('h-full')
  })
})
