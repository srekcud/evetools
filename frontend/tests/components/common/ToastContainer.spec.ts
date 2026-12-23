import { enableAutoUnmount, mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ToastContainer from '@/components/common/ToastContainer.vue'
import { useToast } from '@/composables/useToast'

const AUTO_CLOSE_MS = 3500
const FADE_OUT_MS = 300

function mountContainer() {
  return mount(ToastContainer, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { teleport: true },
    },
  })
}

function clearToasts(): void {
  useToast().toasts.value = []
}

beforeEach(() => {
  vi.useFakeTimers()
  clearToasts()
})

afterEach(() => {
  clearToasts()
  vi.useRealTimers()
})

enableAutoUnmount(afterEach)

describe('ToastContainer', () => {
  it('sits in the top right corner at every breakpoint, as before', () => {
    const wrapper = mountContainer()

    const classes = wrapper.get('[data-testid="toast-container"]').classes()

    expect(classes).toEqual(expect.arrayContaining(['top-6', 'right-6']))
    expect(classes).not.toContain('top-16')
    expect(classes).not.toContain('md:top-6')
  })

  it('renders the toast without a close button, as before', async () => {
    const wrapper = mountContainer()
    useToast().showToast('Save failed', 'error')
    await nextTick()

    expect(wrapper.text()).toContain('Save failed')
    expect(wrapper.findAll('button')).toHaveLength(0)
  })

  it('removes an error toast after the auto-close delay', async () => {
    const wrapper = mountContainer()
    useToast().showToast('Save failed', 'error')
    await nextTick()

    vi.advanceTimersByTime(AUTO_CLOSE_MS + FADE_OUT_MS)
    await nextTick()

    expect(wrapper.text()).not.toContain('Save failed')
  })

  it('leaves the announcing to the live announcer: no live role on the toast itself', async () => {
    const wrapper = mountContainer()
    useToast().showToast('Save failed', 'error')
    await nextTick()

    expect(wrapper.find('[role="alert"], [role="status"], [aria-live]').exists()).toBe(false)
  })
})
