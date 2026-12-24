import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import MiningEntryMenu from '@/components/ledger/MiningEntryMenu.vue'

function mountMenu() {
  return mount(MiningEntryMenu, {
    props: { entryId: 'entry-1', position: { x: 10, y: 20 } },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    attachTo: document.body,
  })
}

function items(): HTMLButtonElement[] {
  return Array.from(document.querySelectorAll<HTMLButtonElement>('[role="menuitem"]'))
}

function press(key: string): void {
  (document.activeElement as HTMLElement).dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true }))
}

enableAutoUnmount(afterEach)

describe('MiningEntryMenu keyboard access', () => {
  it('is a named menu of three items', () => {
    mountMenu()

    const menu = document.querySelector('[role="menu"]')
    expect(menu?.getAttribute('aria-label')).toBe('Change status')
    expect(items()).toHaveLength(3)
  })

  it('puts the focus on the first item when it opens', () => {
    mountMenu()

    expect(document.activeElement).toBe(items()[0])
  })

  it('moves the focus with the arrows and wraps at both ends', () => {
    mountMenu()

    press('ArrowDown')
    expect(document.activeElement).toBe(items()[1])
    press('ArrowDown')
    press('ArrowDown')
    expect(document.activeElement).toBe(items()[0])
    press('ArrowUp')
    expect(document.activeElement).toBe(items()[2])
  })

  it('jumps to the ends with Home and End', () => {
    mountMenu()

    press('End')
    expect(document.activeElement).toBe(items()[2])
    press('Home')
    expect(document.activeElement).toBe(items()[0])
  })

  it('asks to close on Escape and on Tab', () => {
    const wrapper = mountMenu()

    press('Escape')
    press('Tab')

    expect(wrapper.emitted('close')).toHaveLength(2)
  })

  it('still emits the chosen usage on click', () => {
    const wrapper = mountMenu()

    items()[0].click()

    expect(wrapper.emitted('set-usage')).toEqual([['sold']])
  })
})
