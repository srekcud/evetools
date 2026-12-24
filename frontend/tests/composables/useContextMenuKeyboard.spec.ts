import { enableAutoUnmount, mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import { useContextMenu } from '@/composables/useContextMenu'

const MENU_ID = 'entry-1'
const RECT_LEFT = 100
const RECT_BOTTOM = 300
const PADDING = 8
const VIEWPORT_WIDTH = 1280
const VIEWPORT_HEIGHT = 900

function mountHarness() {
  let api!: ReturnType<typeof useContextMenu>
  const wrapper = mount(defineComponent({
    setup() {
      api = useContextMenu()
      return () => h('div', [h('button', { class: 'entry-row', id: 'row' }, 'row'), h('p', { id: 'elsewhere', tabindex: '-1' }, 'elsewhere')])
    },
  }), { attachTo: document.body })
  return { wrapper, api }
}

function keyboardEvent(target: HTMLElement): MouseEvent {
  vi.spyOn(target, 'getBoundingClientRect').mockReturnValue({
    left: RECT_LEFT, bottom: RECT_BOTTOM, top: 270, right: 260, width: 160, height: 30, x: RECT_LEFT, y: 270, toJSON: () => ({}),
  })
  return { clientX: 0, clientY: 0, currentTarget: target, target } as unknown as MouseEvent
}

function pointerEvent(clientX: number, clientY: number, target: HTMLElement): MouseEvent {
  return { clientX, clientY, currentTarget: target, target } as unknown as MouseEvent
}

function pressEscape(): void {
  document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  Object.defineProperty(window, 'innerWidth', { value: VIEWPORT_WIDTH, configurable: true })
  Object.defineProperty(window, 'innerHeight', { value: VIEWPORT_HEIGHT, configurable: true })
})

describe('useContextMenu keyboard access', () => {
  it('positions a keyboard-triggered menu under the focused element', () => {
    const { api } = mountHarness()
    const row = document.getElementById('row') as HTMLElement

    api.openMenu(MENU_ID, keyboardEvent(row))

    expect(api.menuPosition.value).toEqual({ x: RECT_LEFT, y: RECT_BOTTOM + PADDING })
  })

  it('keeps the pointer position of a mouse-triggered menu', () => {
    const { api } = mountHarness()
    const row = document.getElementById('row') as HTMLElement

    api.openMenu(MENU_ID, pointerEvent(400, 200, row))

    expect(api.menuPosition.value).toEqual({ x: 400, y: 200 + PADDING })
  })

  it('closes on Escape and gives the focus back to the element that was focused on open', () => {
    const { api } = mountHarness()
    const row = document.getElementById('row') as HTMLElement
    row.focus()
    api.openMenu(MENU_ID, keyboardEvent(row))
    ;(document.getElementById('elsewhere') as HTMLElement).focus()

    pressEscape()

    expect(api.activeMenuId.value).toBeNull()
    expect(document.activeElement).toBe(row)
  })

  it('does not move the focus when an outside click closes the menu', () => {
    const { api } = mountHarness()
    const row = document.getElementById('row') as HTMLElement
    const elsewhere = document.getElementById('elsewhere') as HTMLElement
    row.focus()
    api.openMenu(MENU_ID, keyboardEvent(row))
    elsewhere.focus()

    elsewhere.click()

    expect(api.activeMenuId.value).toBeNull()
    expect(document.activeElement).toBe(elsewhere)
  })

  it('ignores Escape while no menu is open', () => {
    const { api } = mountHarness()
    const elsewhere = document.getElementById('elsewhere') as HTMLElement
    elsewhere.focus()

    pressEscape()

    expect(api.activeMenuId.value).toBeNull()
    expect(document.activeElement).toBe(elsewhere)
  })
})
