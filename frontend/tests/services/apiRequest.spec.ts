import { createPinia, setActivePinia } from 'pinia'
import { ApiError, ValidationError, apiFailureMessage, apiRequest, AUTH_LOGOUT_EVENT } from '@/services/api'
import { useRateLimitStore } from '@/stores/rateLimit'
import { present } from '../present'

const routerPush = vi.hoisted(() => vi.fn(() => Promise.resolve()))

vi.mock('@/router', () => ({ default: { push: routerPush } }))

function stubFetch(response: () => Response) {
  const fetchMock = vi.fn(async (...args: [RequestInfo | URL, RequestInit?]) => {
    void args
    return response()
  })
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

function sentHeaders(fetchMock: ReturnType<typeof stubFetch>): Headers {
  return new Headers(present(fetchMock.mock.calls[0])[1]?.headers)
}

function sentUrl(fetchMock: ReturnType<typeof stubFetch>): string {
  return String(present(fetchMock.mock.calls[0])[0])
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
  localStorage.setItem('jwt_token', 'jwt-1')
  routerPush.mockClear()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('apiRequest', () => {
  it('sends the stored token, prefixes the route with /api and returns the parsed body', async () => {
    const fetchMock = stubFetch(() => new Response('{"ok":true}', { status: 200 }))

    const body = await apiRequest<{ ok: boolean }>('/me/wallets')

    expect(body).toEqual({ ok: true })
    expect(sentUrl(fetchMock)).toBe('/api/me/wallets')
    expect(sentHeaders(fetchMock).get('Authorization')).toBe('Bearer jwt-1')
    expect(sentHeaders(fetchMock).get('X-Requested-With')).toBe('XMLHttpRequest')
  })

  it('lets a caller override the content type and add an accept header', async () => {
    const fetchMock = stubFetch(() => new Response('{}', { status: 200 }))

    await apiRequest('/me/corporation/assets/visibility', {
      method: 'PUT',
      headers: { 'Content-Type': 'application/ld+json', Accept: 'application/ld+json' },
      body: '{}',
    })

    expect(sentHeaders(fetchMock).get('Content-Type')).toBe('application/ld+json')
    expect(sentHeaders(fetchMock).get('Accept')).toBe('application/ld+json')
  })

  it('keeps the route of the authentication endpoints outside /api', async () => {
    const fetchMock = stubFetch(() => new Response('{"redirect_url":"https://sso"}', { status: 200 }))

    await apiRequest('/auth/eve/redirect')

    expect(sentUrl(fetchMock)).toBe('/auth/eve/redirect')
    expect(sentHeaders(fetchMock).get('Authorization')).toBe('Bearer jwt-1')
  })

  it('returns null for an empty answer', async () => {
    stubFetch(() => new Response('', { status: 200 }))

    expect(await apiRequest('/pve/settings/ammo', { method: 'POST' })).toBeNull()
  })

  it('returns null for a 204', async () => {
    stubFetch(() => new Response(null, { status: 204 }))

    expect(await apiRequest('/me/characters/1', { method: 'DELETE' })).toBeNull()
  })

  it('returns the body as a blob when asked', async () => {
    const fetchMock = stubFetch(() => new Response('a,b\n1,2\n', { status: 200, headers: { 'Content-Type': 'text/csv' } }))

    const blob = await apiRequest<Blob>('/moon/statements', { headers: { Accept: 'text/csv' }, responseType: 'blob' })

    expect(await blob.text()).toBe('a,b\n1,2\n')
    expect(sentHeaders(fetchMock).get('Accept')).toBe('text/csv')
  })

  describe('on 401', () => {
    it('clears the token, announces the logout, goes to the login page and fails with the session message', async () => {
      stubFetch(() => new Response('{}', { status: 401 }))
      const logout = vi.fn()
      window.addEventListener(AUTH_LOGOUT_EVENT, logout)

      await expect(apiRequest('/me/characters')).rejects.toThrow('Session expirée. Veuillez vous reconnecter.')

      window.removeEventListener(AUTH_LOGOUT_EVENT, logout)
      expect(localStorage.getItem('jwt_token')).toBeNull()
      expect(logout).toHaveBeenCalledTimes(1)
      expect(routerPush).toHaveBeenCalledWith('/login')
    })

    it('redirects once when several calls fail together', async () => {
      stubFetch(() => new Response('{}', { status: 401 }))

      await Promise.allSettled([apiRequest('/me/characters'), apiRequest('/me/wallets'), apiRequest('/auth/eve/redirect')])

      expect(routerPush).toHaveBeenCalledTimes(1)
    })
  })

  describe('on rate limit', () => {
    it.each([429, 420])('flags the rate limit on a %i and fails with the ESI message', async (status) => {
      stubFetch(() => new Response('{}', { status }))

      await expect(apiRequest('/pve/income')).rejects.toThrow('Rate limit ESI atteint. Veuillez patienter.')

      expect(useRateLimitStore().isRateLimited).toBe(true)
    })

    it('flags the rate limit when the error body says so', async () => {
      stubFetch(() => new Response('{"error":"Error limited"}', { status: 500 }))

      await expect(apiRequest('/pve/income')).rejects.toBeInstanceOf(ApiError)

      expect(useRateLimitStore().isRateLimited).toBe(true)
    })

    it('blocks an ESI route without sending it while the limit is active', async () => {
      const fetchMock = stubFetch(() => new Response('{}', { status: 200 }))
      useRateLimitStore().setRateLimited()

      await expect(apiRequest('/shopping-list/appraise', { method: 'POST' })).rejects.toThrow('Rate limit actif')

      expect(fetchMock).not.toHaveBeenCalled()
    })

    it('still sends a route that does not call ESI', async () => {
      const fetchMock = stubFetch(() => new Response('{}', { status: 200 }))
      useRateLimitStore().setRateLimited()

      await apiRequest('/me/net-worth')

      expect(fetchMock).toHaveBeenCalledTimes(1)
    })
  })

  describe('on an error body', () => {
    it('throws an ApiError with the server error message and the status', async () => {
      stubFetch(() => new Response('{"error":"Contract not found"}', { status: 404 }))

      const failure = await apiRequest('/contracts').catch((e: unknown) => e)

      expect(failure).toBeInstanceOf(ApiError)
      expect((failure as ApiError).message).toBe('Contract not found')
      expect((failure as ApiError).status).toBe(404)
    })

    it('falls back to description, then detail, then the status', async () => {
      stubFetch(() => new Response('{"description":"described"}', { status: 400 }))
      await expect(apiRequest('/contracts')).rejects.toThrow('described')

      stubFetch(() => new Response('{"detail":"detailed"}', { status: 400 }))
      await expect(apiRequest('/contracts')).rejects.toThrow('detailed')

      stubFetch(() => new Response('<html>boom</html>', { status: 502 }))
      await expect(apiRequest('/contracts')).rejects.toThrow('API error: 502')
    })

    it('lets a caller keep its own wording unless the server gave a message', async () => {
      stubFetch(() => new Response('{"detail":"Cannot delete the main character"}', { status: 400 }))
      const withMessage = await apiRequest('/me/characters/1', { method: 'DELETE' }).catch((e: unknown) => e)
      stubFetch(() => new Response('<html>boom</html>', { status: 500 }))
      const withoutMessage = await apiRequest('/me/characters/1', { method: 'DELETE' }).catch((e: unknown) => e)

      expect(apiFailureMessage(withMessage, 'Delete failed')).toBe('Cannot delete the main character')
      expect(apiFailureMessage(withoutMessage, 'Delete failed')).toBe('Delete failed')
      expect(apiFailureMessage(new TypeError('Failed to fetch'), 'Delete failed')).toBe('Failed to fetch')
      expect(apiFailureMessage('weird', 'Delete failed')).toBe('Delete failed')
    })

    it('Currently throws a plain Error with the description on a 422 because the JSON-LD type is stripped before the check (Issue1938)', async () => {
      const violations = [{ propertyPath: 'name', message: 'Too short' }]
      stubFetch(() => new Response(JSON.stringify({ '@type': 'ConstraintViolationList', status: 422, violations, description: 'name: Too short', detail: 'name: Too short' }), { status: 422 }))

      const failure = await apiRequest('/industry/projects', { method: 'POST' }).catch((e: unknown) => e)

      expect(failure).not.toBeInstanceOf(ValidationError)
      expect((failure as Error).message).toBe('name: Too short')
    })
  })
})
