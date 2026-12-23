import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import Login from '@/views/Login.vue'
import { apiRequest } from '@/services/api'
import { LOGIN_REDIRECT_STORAGE_KEY } from '@/utils/loginRedirect'
import { messagesFor } from '../startupRefreshHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const INVITE = '/industry/join/ABC123?from=discord'
const STORED_USER = { id: 'user-1', authStatus: 'ok', mainCharacter: null, characters: [], corporationId: 1, corporationName: 'Corp' }
const SSO_URL = 'https://login.example/oauth/authorize'

const stub = { template: '<div />' }

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.clear()
  sessionStorage.clear()
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockResolvedValue(STORED_USER)
})

afterEach(() => {
  vi.unstubAllGlobals()
})

function stubBackend(exchange: object) {
  const location = { href: 'http://localhost/login' }
  vi.stubGlobal('location', location)
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url.startsWith('/auth/eve/redirect')) return new Response(JSON.stringify({ redirect_url: SSO_URL, state: 'state-1' }))
    if (url.startsWith('/auth/eve/exchange')) return new Response(JSON.stringify(exchange))
    return new Response(JSON.stringify([{ status: 'green' }]))
  }))
  return location
}

async function mountLogin(startAt: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', name: 'login', component: Login },
      { path: '/auth/eve/callback', name: 'eve-callback', component: Login },
      { path: '/dashboard', name: 'dashboard', component: stub },
      { path: '/characters', name: 'characters', component: stub },
      { path: '/industry/join/:code', name: 'group-industry-join', component: stub },
    ],
  })
  await router.push(startAt)
  await router.isReady()
  const pinia = createPinia()
  setActivePinia(pinia)
  const wrapper = mount(Login, { global: { plugins: [pinia, router, messagesFor('en')] } })
  await flushPromises()
  return { wrapper, router }
}

describe('Login redirect target', () => {
  it('stores the requested route before sending the player to the SSO', async () => {
    const location = stubBackend({})
    const { wrapper } = await mountLogin(`/login?redirect=${encodeURIComponent(INVITE)}`)

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect({ stored: sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY), href: location.href }).toEqual({ stored: INVITE, href: SSO_URL })
  })

  it('does not store an external redirect target', async () => {
    stubBackend({})
    const { wrapper } = await mountLogin(`/login?redirect=${encodeURIComponent('https://evil.example/phish')}`)

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY)).toBeNull()
  })

  it('opens the stored route after the code exchange instead of the dashboard', async () => {
    stubBackend({ token: 'jwt-1' })
    sessionStorage.setItem(LOGIN_REDIRECT_STORAGE_KEY, INVITE)

    const { router } = await mountLogin('/auth/eve/callback?code=code-1&state=state-1')

    expect({ path: router.currentRoute.value.fullPath, stored: sessionStorage.getItem(LOGIN_REDIRECT_STORAGE_KEY) })
      .toEqual({ path: INVITE, stored: null })
  })

  it('falls back to the dashboard when the stored route is not an internal path', async () => {
    stubBackend({ token: 'jwt-1' })
    sessionStorage.setItem(LOGIN_REDIRECT_STORAGE_KEY, '//evil.example')

    const { router } = await mountLogin('/auth/eve/callback?code=code-1&state=state-1')

    expect(router.currentRoute.value.fullPath).toBe('/dashboard')
  })

  it('opens the dashboard after the code exchange when nothing was requested', async () => {
    stubBackend({ token: 'jwt-1' })

    const { router } = await mountLogin('/auth/eve/callback?code=code-1&state=state-1')

    expect(router.currentRoute.value.fullPath).toBe('/dashboard')
  })

  it('still sends an add-character flow to the characters page', async () => {
    stubBackend({ token: 'jwt-1' })
    localStorage.setItem('jwt_token', 'jwt-0')
    sessionStorage.setItem('eve_oauth_action', 'add-character')
    sessionStorage.setItem(LOGIN_REDIRECT_STORAGE_KEY, INVITE)

    const { router } = await mountLogin('/auth/eve/callback?code=code-1&state=state-1')

    expect(router.currentRoute.value.fullPath).toBe('/characters')
  })
})
