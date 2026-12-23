import { createPinia, setActivePinia } from 'pinia'
import router from '@/router'
import { useAuthStore } from '@/stores/auth'

const OPEN_INVITE = '/industry/join/ABC123?from=discord'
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

describe('auth guard redirect', () => {
  it('sends a visitor without a session to the login page and carries the requested route', async () => {
    await router.push(OPEN_INVITE)

    const current = router.currentRoute.value
    expect({ name: current.name, redirect: current.query.redirect }).toEqual({ name: 'login', redirect: OPEN_INVITE })
  })

  it('carries the requested route when the stored token no longer resolves to a user', async () => {
    localStorage.setItem('jwt_token', 'expired-token')
    vi.mocked(fetch).mockImplementation(async () => new Response('{}', { status: 500 }))

    await router.push(OPEN_INVITE)

    const current = router.currentRoute.value
    expect({ name: current.name, redirect: current.query.redirect }).toEqual({ name: 'login', redirect: OPEN_INVITE })
  })

  it('lets a signed-in player through without a redirect', async () => {
    localStorage.setItem('jwt_token', 'valid-token')
    vi.mocked(fetch).mockImplementation(async () => new Response(JSON.stringify(STORED_USER)))

    await router.push(OPEN_INVITE)

    expect(router.currentRoute.value.fullPath).toBe('/industry/join/ABC123?from=discord')
    expect(useAuthStore().isAuthenticated).toBe(true)
  })
})
