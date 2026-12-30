import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { PROFILER_STORAGE_KEY, isProfilerOn, setProfilerOn, withProfilerParameter } from '@/services/profilerMode'
import { present } from '../present'

vi.mock('@/router', () => ({ default: { push: vi.fn(() => Promise.resolve()) } }))

function stubFetch() {
  const fetchMock = vi.fn(async (...args: [RequestInfo | URL, RequestInit?]) => {
    void args
    return new Response('{"ok":true}', { status: 200 })
  })
  vi.stubGlobal('fetch', fetchMock)
  return fetchMock
}

function sentUrl(fetchMock: ReturnType<typeof stubFetch>): string {
  return String(present(fetchMock.mock.calls[0])[0])
}

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.clear()
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('profiler mode', () => {
  it('is off until an admin switches it on', () => {
    expect(isProfilerOn()).toBe(false)
  })

  it('is remembered across reads once switched on and forgotten once switched off', () => {
    setProfilerOn(true)
    expect(isProfilerOn()).toBe(true)
    expect(localStorage.getItem(PROFILER_STORAGE_KEY)).not.toBeNull()

    setProfilerOn(false)
    expect(isProfilerOn()).toBe(false)
    expect(localStorage.getItem(PROFILER_STORAGE_KEY)).toBeNull()
  })

  it('stays off when the storage cannot be read', () => {
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('storage unavailable')
    })

    expect(isProfilerOn()).toBe(false)
  })

  it('does not throw when the storage cannot be written', () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('storage unavailable')
    })

    expect(() => setProfilerOn(true)).not.toThrow()
  })

  it('adds the parameter after an existing query string and before a fragment', () => {
    setProfilerOn(true)

    expect(withProfilerParameter('/api/me')).toBe('/api/me?_profile=1')
    expect(withProfilerParameter('/api/me?page=2')).toBe('/api/me?page=2&_profile=1')
    expect(withProfilerParameter('/api/me#top')).toBe('/api/me?_profile=1#top')
  })
})

describe('apiRequest with the profiler', () => {
  it('appends _profile=1 to API requests while the profiler is on', async () => {
    setProfilerOn(true)
    const fetchMock = stubFetch()

    await apiRequest('/me/wallets')

    expect(sentUrl(fetchMock)).toBe('/api/me/wallets?_profile=1')
  })

  it('keeps the existing query string while the profiler is on', async () => {
    setProfilerOn(true)
    const fetchMock = stubFetch()

    await apiRequest('/industry/projects?status=open')

    expect(sentUrl(fetchMock)).toBe('/api/industry/projects?status=open&_profile=1')
  })

  it('sends the plain URL while the profiler is off', async () => {
    const fetchMock = stubFetch()

    await apiRequest('/me/wallets')

    expect(sentUrl(fetchMock)).toBe('/api/me/wallets')
  })

  it('leaves the authentication routes untouched while the profiler is on', async () => {
    setProfilerOn(true)
    const fetchMock = stubFetch()

    await apiRequest('/auth/refresh', { method: 'POST' })

    expect(sentUrl(fetchMock)).toBe('/auth/refresh')
  })
})
