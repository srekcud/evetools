import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import TopProgressBar from '@/components/layout/TopProgressBar.vue'
import { endNavigation, startNavigation } from '@/composables/useNavigationPending'
import { apiRequest, authFetch } from '@/services/api'
import { deferred, type Deferred } from '../deferred'

const AFTER_DELAY_MS = 150

let answer: Deferred<Response>

beforeEach(() => {
  setActivePinia(createPinia())
  vi.useFakeTimers()
  answer = deferred<Response>()
  vi.stubGlobal('fetch', vi.fn(() => answer.promise))
})

afterEach(() => {
  endNavigation()
  vi.useRealTimers()
  vi.unstubAllGlobals()
})

const bar = () => mount(TopProgressBar)
const isShown = (wrapper: ReturnType<typeof bar>) => wrapper.find('[data-testid="top-progress-bar"]').exists()

async function respond(): Promise<void> {
  answer.resolve(new Response('{}', { status: 200 }))
  await flushPromises()
}

describe('top progress bar', () => {
  it.each([
    ['an API read', () => apiRequest('/industry/slots')],
    ['an authenticated fetch', () => authFetch('/api/sde/solar-systems')],
  ])('shows while %s is pending, after a short delay', async (_name, read) => {
    const wrapper = bar()

    void read()
    await vi.advanceTimersByTimeAsync(AFTER_DELAY_MS - 1)
    expect(isShown(wrapper)).toBe(false)

    await vi.advanceTimersByTimeAsync(1)
    expect(isShown(wrapper)).toBe(true)

    await respond()
    expect(isShown(wrapper)).toBe(false)
  })

  it('shows while a page is being loaded', async () => {
    const wrapper = bar()

    startNavigation()
    await vi.advanceTimersByTimeAsync(AFTER_DELAY_MS)
    expect(isShown(wrapper)).toBe(true)

    endNavigation()
    await flushPromises()
    expect(isShown(wrapper)).toBe(false)
  })

  it('stays hidden for a fast answer', async () => {
    const wrapper = bar()

    void apiRequest('/industry/slots')
    await respond()
    await vi.advanceTimersByTimeAsync(AFTER_DELAY_MS)

    expect(isShown(wrapper)).toBe(false)
  })

  it('stays hidden during a write, which has its own button state', async () => {
    const wrapper = bar()

    void apiRequest('/industry/projects', { method: 'POST' })
    await vi.advanceTimersByTimeAsync(AFTER_DELAY_MS)

    expect(isShown(wrapper)).toBe(false)
  })
})
