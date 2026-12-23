import { createPinia, setActivePinia } from 'pinia'
import router from '@/router'

const STORED_USER = { id: 'user-1', authStatus: 'ok', mainCharacter: null, characters: [], corporationId: 1, corporationName: 'Corp' }

beforeAll(() => {
  vi.setConfig({ testTimeout: 30000 })
})

afterEach(() => {
  vi.unstubAllGlobals()
})

beforeEach(async () => {
  localStorage.clear()
  setActivePinia(createPinia())
  vi.stubGlobal('fetch', vi.fn())
  await router.push('/legal')
})

describe('not found route', () => {
  it('matches an unknown URL for a visitor without redirecting to login', async () => {
    await router.push('/industry/old-page?x=1')

    const current = router.currentRoute.value
    expect({ name: current.name, path: current.fullPath, matched: current.matched.length })
      .toEqual({ name: 'not-found', path: '/industry/old-page?x=1', matched: 1 })
  })

  it('reads the session of a signed-in player so the 404 page can use the main layout', async () => {
    localStorage.setItem('jwt_token', 'valid-token')
    vi.mocked(fetch).mockImplementation(async () => new Response(JSON.stringify(STORED_USER)))

    await router.push('/does/not/exist')

    expect({ name: router.currentRoute.value.name, userRequests: vi.mocked(fetch).mock.calls.map(call => call[0]) })
      .toEqual({ name: 'not-found', userRequests: ['/api/me'] })
  })

  it('keeps a known route on its own page', async () => {
    await router.push('/appraisal/shared/abc123')

    expect(router.currentRoute.value.name).toBe('shared-appraisal')
  })
})
