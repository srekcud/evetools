import { enableAutoUnmount, mount } from '@vue/test-utils'
import HudTooltip from '@/components/common/HudTooltip.vue'

const TIP = 'Skills are read from ESI'
const TRIGGER = 'button[type="button"]'
const PANEL = '[role="tooltip"]'
const HOVER_CLOSE_WINDOW_MS = 1_000

afterEach(() => {
  vi.useRealTimers()
})

function mountTooltip() {
  return mount(HudTooltip, {
    props: { text: TIP },
    slots: { default: '<span data-testid="icon">i</span>' },
    attachTo: document.body,
  })
}

enableAutoUnmount(afterEach)

describe('HudTooltip', () => {
  it('renders a button trigger with the slot and no panel while closed', () => {
    const wrapper = mountTooltip()

    expect(wrapper.find(TRIGGER).exists()).toBe(true)
    expect(wrapper.find('[data-testid="icon"]').exists()).toBe(true)
    expect(wrapper.find(PANEL).exists()).toBe(false)
  })

  it('opens on focus and describes the trigger by the panel', async () => {
    const wrapper = mountTooltip()

    await wrapper.find(TRIGGER).trigger('focus')

    const panel = wrapper.find(PANEL)
    expect(panel.text()).toBe(TIP)
    expect(wrapper.find(TRIGGER).attributes('aria-describedby')).toBe(panel.attributes('id'))
  })

  it('opens on hover and closes shortly after the pointer leaves', async () => {
    vi.useFakeTimers()
    const wrapper = mountTooltip()

    await wrapper.find(TRIGGER).trigger('mouseenter')
    expect(wrapper.find(PANEL).exists()).toBe(true)

    await wrapper.find(TRIGGER).trigger('mouseleave')
    await vi.advanceTimersByTimeAsync(HOVER_CLOSE_WINDOW_MS)
    expect(wrapper.find(PANEL).exists()).toBe(false)
  })

  it('stays open while the pointer is on the panel', async () => {
    vi.useFakeTimers()
    const wrapper = mountTooltip()

    await wrapper.find(TRIGGER).trigger('mouseenter')
    await wrapper.find(TRIGGER).trigger('mouseleave')
    await wrapper.find(PANEL).trigger('mouseenter')
    await vi.advanceTimersByTimeAsync(HOVER_CLOSE_WINDOW_MS)

    expect(wrapper.find(PANEL).exists()).toBe(true)

    await wrapper.find(PANEL).trigger('mouseleave')
    await vi.advanceTimersByTimeAsync(HOVER_CLOSE_WINDOW_MS)
    expect(wrapper.find(PANEL).exists()).toBe(false)
  })

  it('closes on blur', async () => {
    const wrapper = mountTooltip()

    await wrapper.find(TRIGGER).trigger('focus')
    await wrapper.find(TRIGGER).trigger('blur')

    expect(wrapper.find(PANEL).exists()).toBe(false)
  })

  it('closes on Escape and keeps the focus on the trigger', async () => {
    const wrapper = mountTooltip()
    const trigger = wrapper.find(TRIGGER)
    ;(trigger.element as HTMLButtonElement).focus()
    await trigger.trigger('focus')

    await trigger.trigger('keydown', { key: 'Escape' })

    expect(wrapper.find(PANEL).exists()).toBe(false)
    expect(document.activeElement).toBe(trigger.element)
  })

  it('renders the content slot in place of the text prop', async () => {
    const wrapper = mount(HudTooltip, {
      slots: { default: 'i', content: '<p data-testid="rich">Breakdown</p>' },
    })

    await wrapper.find(TRIGGER).trigger('focus')

    expect(wrapper.find(`${PANEL} [data-testid="rich"]`).text()).toBe('Breakdown')
  })
})
