import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ErrorBanner from '@/components/common/ErrorBanner.vue'

const MESSAGE = 'Wallet journal is unavailable'
const RETRY_LABEL = 'Try again'
const AUTO_DISMISS_MS = 3000

function mountBanner(props: Record<string, unknown> = {}, slots: Record<string, string> = {}) {
  return mount(ErrorBanner, {
    props: { message: MESSAGE, ...props },
    slots,
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
  })
}

enableAutoUnmount(afterEach)

describe('ErrorBanner', () => {
  it('is announced to assistive technologies as an alert carrying the message', () => {
    const wrapper = mountBanner()

    expect(wrapper.get('[role="alert"]').text()).toBe(MESSAGE)
  })

  it('shows no close button by default', () => {
    const wrapper = mountBanner()

    expect(wrapper.find(`button[aria-label="${en.common.actions.close}"]`).exists()).toBe(false)
  })

  it('shows a close button that emits dismiss when dismissible', async () => {
    const wrapper = mountBanner({ dismissible: true })

    await wrapper.get(`button[aria-label="${en.common.actions.close}"]`).trigger('click')

    expect(wrapper.emitted('dismiss')).toHaveLength(1)
  })

  it('renders the action slot inside the alert', () => {
    const wrapper = mountBanner({}, { action: `<button type="button">${RETRY_LABEL}</button>` })

    expect(wrapper.get('[role="alert"] button').text()).toBe(RETRY_LABEL)
  })

  it('renders no action button when the slot is not given', () => {
    const wrapper = mountBanner()

    expect(wrapper.findAll('button')).toHaveLength(0)
  })

  describe('auto dismiss', () => {
    beforeEach(() => {
      vi.useFakeTimers()
    })

    afterEach(() => {
      vi.useRealTimers()
    })

    it('still emits dismiss after the delay without a close button', () => {
      const wrapper = mountBanner({ autoDismissMs: AUTO_DISMISS_MS })

      vi.advanceTimersByTime(AUTO_DISMISS_MS)

      expect(wrapper.emitted('dismiss')).toHaveLength(1)
    })
  })
})
