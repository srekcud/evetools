import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '@/stores/auth'

const USER = { id: '00000000-0000-4000-8000-000000001575', characters: [] }

function userResponse(): Response {
  return new Response(JSON.stringify(USER), { status: 200, headers: { 'Content-Type': 'application/json' } })
}

function failureResponse(): Response {
  return new Response(JSON.stringify({ error: 'boom' }), { status: 500, headers: { 'Content-Type': 'application/json' } })
}

function meRequests(): number {
  return vi.mocked(fetch).mock.calls.filter(call => String(call[0]) === '/api/me').length
}

beforeEach(() => {
  setActivePinia(createPinia())
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('auth store, concurrent reads of the current user', () => {
  it('shares one /me request between two simultaneous fetchUser calls', async () => {
    let release: () => void = () => undefined
    const gate = new Promise<void>(done => {
      release = done
    })
    vi.stubGlobal('fetch', vi.fn(async () => {
      await gate
      return userResponse()
    }))
    const authStore = useAuthStore()

    const first = authStore.fetchUser()
    const second = authStore.fetchUser()
    release()
    await Promise.all([first, second])

    expect({ requests: meRequests(), user: authStore.user }).toEqual({ requests: 1, user: USER })
  })

  it('reads /me again once the previous read is finished', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => userResponse()))
    const authStore = useAuthStore()

    await authStore.fetchUser()
    await authStore.fetchUser()

    expect(meRequests()).toBe(2)
  })

  it('reads /me again after a failed read and clears the user', async () => {
    vi.stubGlobal('fetch', vi.fn().mockResolvedValueOnce(failureResponse()).mockResolvedValueOnce(userResponse()))
    const authStore = useAuthStore()

    await authStore.fetchUser()
    const userAfterFailure = authStore.user
    await authStore.fetchUser()

    expect({ userAfterFailure, requests: meRequests(), user: authStore.user }).toEqual({
      userAfterFailure: null,
      requests: 2,
      user: USER,
    })
  })
})
