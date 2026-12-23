import { enableAutoUnmount, mount } from '@vue/test-utils'
import { nextTick } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import ToastContainer from '@/components/common/ToastContainer.vue'
import { useToast } from '@/composables/useToast'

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
  it('sits under the mobile header and returns to the top corner from the md breakpoint', () => {
    const wrapper = mountContainer()

    const classes = wrapper.get('[data-testid="toast-container"]').classes()

    expect(classes).toEqual(expect.arrayContaining(['top-16', 'md:top-6']))
    expect(classes).not.toContain('top-6')
  })

  it('gives each toast a close button labelled with the close action', async () => {
    const wrapper = mountContainer()
    useToast().showToast('Save failed', 'error')
    await nextTick()

    expect(wrapper.findAll(`button[aria-label="${en.common.actions.close}"]`)).toHaveLength(1)
  })

  it('removes the toast when its close button is clicked', async () => {
    const wrapper = mountContainer()
    useToast().showToast('Save failed', 'error')
    await nextTick()

    await wrapper.get(`button[aria-label="${en.common.actions.close}"]`).trigger('click')
    vi.advanceTimersByTime(FADE_OUT_MS)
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

describe('ToastContainer action', () => {
  it('shows the label of the action as a button, runs the action on click and closes the toast', async () => {
    const wrapper = mountContainer()
    const run = vi.fn()
    useToast().showToast('Job unlinked', 'success', { action: { label: 'Undo', run } })
    await nextTick()

    const label = wrapper.get('[data-testid="toast-action"]').text()
    await wrapper.get('[data-testid="toast-action"]').trigger('click')
    vi.advanceTimersByTime(FADE_OUT_MS)

    expect({ label, calls: run.mock.calls.length, remaining: useToast().toasts.value }).toEqual({ label: 'Undo', calls: 1, remaining: [] })
  })

  it('renders no action button on a toast without action', async () => {
    const wrapper = mountContainer()
    useToast().showToast('Project saved', 'success')
    await nextTick()

    expect(wrapper.find('[data-testid="toast-action"]').exists()).toBe(false)
  })
})
