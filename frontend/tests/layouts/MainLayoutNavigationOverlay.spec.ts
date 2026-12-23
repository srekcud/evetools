import { enableAutoUnmount, flushPromises } from '@vue/test-utils'
import { nextTick } from 'vue'
import en from '@/i18n/locales/en.json'
import { NAVIGATION_OVERLAY_DELAY_MS, useNavigationPending } from '@/composables/useNavigationPending'
import { mountMainLayoutAt, PAGE_CONTENT_SELECTOR } from './mainLayoutHarness'

const OVERLAY = '[data-testid="loading-overlay"]'

enableAutoUnmount(afterEach)

afterEach(() => {
  useNavigationPending().endNavigation()
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

describe('MainLayout navigation overlay', () => {
  it('veils the page area only once a navigation lasts past the delay, keeps the chrome usable and lifts when it ends', async () => {
    const { wrapper } = await mountMainLayoutAt('/dashboard')
    await flushPromises()
    vi.useFakeTimers()
    const { startNavigation, endNavigation } = useNavigationPending()

    startNavigation()
    vi.advanceTimersByTime(NAVIGATION_OVERLAY_DELAY_MS - 1)
    await nextTick()
    expect(wrapper.find(OVERLAY).exists()).toBe(false)

    vi.advanceTimersByTime(1)
    await nextTick()
    const pageContent = wrapper.get(PAGE_CONTENT_SELECTOR)
    expect(pageContent.text()).toBe('Page content')
    expect(wrapper.findAll(OVERLAY)).toHaveLength(1)
    expect(pageContent.element.closest('[aria-busy="true"]')?.querySelector(OVERLAY)).not.toBeNull()
    expect(wrapper.get('header').find(OVERLAY).exists()).toBe(false)
    expect(wrapper.find(`button[aria-label="${en.commandPalette.open}"]`).exists()).toBe(true)

    endNavigation()
    await nextTick()
    expect(wrapper.find(OVERLAY).exists()).toBe(false)
    expect(wrapper.get(PAGE_CONTENT_SELECTOR).text()).toBe('Page content')
  })
})
