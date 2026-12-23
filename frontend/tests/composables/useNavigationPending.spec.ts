import { flushPromises } from '@vue/test-utils'
import { createMemoryHistory, createRouter, type Router } from 'vue-router'
import {
  NAVIGATION_OVERLAY_DELAY_MS,
  registerNavigationPending,
  useNavigationPending,
} from '@/composables/useNavigationPending'
import { deferred, type Deferred } from '../deferred'

const { isPending, isOverlayVisible, startNavigation, endNavigation } = useNavigationPending()

const emptyPage = { template: '<div />' }

function memoryRouter(paths: string[]): Router {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: paths.map(path => ({ path, component: emptyPage })),
  })
  registerNavigationPending(router)
  return router
}

afterEach(() => {
  endNavigation()
  vi.useRealTimers()
})

describe('navigation overlay delay', () => {
  beforeEach(() => {
    vi.useFakeTimers()
  })

  it('raises the pending state at once and shows the overlay only after the delay', () => {
    startNavigation()

    expect(isPending.value).toBe(true)
    vi.advanceTimersByTime(NAVIGATION_OVERLAY_DELAY_MS - 1)
    expect(isOverlayVisible.value).toBe(false)
    vi.advanceTimersByTime(1)
    expect(isOverlayVisible.value).toBe(true)
  })

  it('never shows the overlay for a navigation that ends before the delay', () => {
    startNavigation()
    vi.advanceTimersByTime(100)
    expect(isPending.value).toBe(true)

    endNavigation()
    vi.advanceTimersByTime(NAVIGATION_OVERLAY_DELAY_MS)

    expect(isPending.value).toBe(false)
    expect(isOverlayVisible.value).toBe(false)
    expect(vi.getTimerCount()).toBe(0)
  })

  it('does not rearm the timer when a second navigation starts during the first', () => {
    startNavigation()
    vi.advanceTimersByTime(150)

    startNavigation()
    vi.advanceTimersByTime(50)

    expect(isPending.value).toBe(true)
    expect(isOverlayVisible.value).toBe(true)
  })
})

describe('registerNavigationPending', () => {
  it('is pending while the navigation resolves and settled once it is done', async () => {
    const router = memoryRouter(['/', '/reports'])
    const pendingWhileResolving: boolean[] = []
    router.beforeResolve(() => {
      pendingWhileResolving.push(isPending.value)
    })

    await router.push('/reports')

    expect(pendingWhileResolving).toEqual([true])
    expect(isPending.value).toBe(false)
  })

  it('settles when a guard throws an error', async () => {
    const router = memoryRouter(['/', '/reports'])
    router.onError(() => undefined)
    const pendingBeforeFailure: boolean[] = []
    router.beforeEach(() => {
      pendingBeforeFailure.push(isPending.value)
    })
    router.beforeEach(() => {
      throw new Error('chunk failed to load')
    })

    await expect(router.push('/reports')).rejects.toThrow('chunk failed to load')

    expect(pendingBeforeFailure).toEqual([true])
    expect(isPending.value).toBe(false)
  })

  it('settles when a guard aborts the navigation or redirects it', async () => {
    const router = memoryRouter(['/', '/blocked', '/old', '/new'])
    const pendingAtGuard: boolean[] = []
    router.beforeEach(to => {
      pendingAtGuard.push(isPending.value)
      if (to.path === '/blocked') {
        return false
      }
      if (to.path === '/old') {
        return '/new'
      }
    })

    await router.push('/blocked')
    expect(pendingAtGuard).toEqual([true])
    expect(router.currentRoute.value.path).toBe('/')
    expect(isPending.value).toBe(false)

    await router.push('/old')
    expect(pendingAtGuard).toEqual([true, true, true])
    expect(router.currentRoute.value.path).toBe('/new')
    expect(isPending.value).toBe(false)
  })

  it('stays pending when a navigation is cancelled by a newer one until the newer one ends', async () => {
    const router = memoryRouter(['/', '/first', '/second'])
    const gates = new Map<string, Deferred<void>>([
      ['/first', deferred<void>()],
      ['/second', deferred<void>()],
    ])
    router.beforeEach(to => gates.get(to.path)?.promise)

    const first = router.push('/first')
    const second = router.push('/second')
    gates.get('/first')?.resolve()
    await first
    await flushPromises()

    expect(isPending.value).toBe(true)

    gates.get('/second')?.resolve()
    await second

    expect(router.currentRoute.value.path).toBe('/second')
    expect(isPending.value).toBe(false)
  })
})
