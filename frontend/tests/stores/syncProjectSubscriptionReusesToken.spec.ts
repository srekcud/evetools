import { createPinia, setActivePinia } from 'pinia'
import { useAuthStore } from '@/stores/auth'
import { useSyncStore } from '@/stores/sync'
import type { User } from '@/types'

class FakeEventSource {
  static readonly CONNECTING = 0
  static readonly OPEN = 1
  static readonly CLOSED = 2
  static instances: FakeEventSource[] = []

  readyState = 1
  onopen: (() => void) | null = null
  onmessage: ((event: MessageEvent) => void) | null = null
  onerror: ((event: Event) => void) | null = null

  constructor(readonly url: string) {
    FakeEventSource.instances.push(this)
  }

  close(): void {
    this.readyState = FakeEventSource.CLOSED
  }
}

const PROJECT_ID = '00000000-0000-4000-8000-000000001575'
const PROJECT_TOPIC = `/group-project/${PROJECT_ID}/events`
const USER_TOPIC = '/user/00000000-0000-4000-8000-000000000001/sync/pve'

function tokenResponse(topics: string[]): Response {
  return new Response(JSON.stringify({ token: 'mercure-jwt', topics, hubUrl: '/.well-known/mercure' }), { status: 200 })
}

function tokenRequests(): number {
  return vi.mocked(fetch).mock.calls.filter(call => String(call[0]) === '/api/mercure/token').length
}

function signedInAuthStore() {
  const authStore = useAuthStore()
  authStore.token = 'test-token'
  authStore.user = {
    id: '00000000-0000-4000-8000-000000000001',
    authStatus: 'valid',
    mainCharacter: null,
    characters: [],
    corporationId: 98000001,
    corporationName: 'Startup Corp',
  } as User
  return authStore
}

beforeEach(() => {
  setActivePinia(createPinia())
  FakeEventSource.instances = []
  vi.stubGlobal('EventSource', FakeEventSource)
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
  vi.spyOn(console, 'debug').mockImplementation(() => undefined)
})

afterEach(() => {
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('sync store, project subscription at startup', () => {
  it('reuses the token of the connection being opened when it covers the project topic', async () => {
    vi.stubGlobal('fetch', vi.fn(async () => tokenResponse([USER_TOPIC, PROJECT_TOPIC])))
    const syncStore = useSyncStore()
    signedInAuthStore()

    const connecting = syncStore.connect()
    const subscribed = await syncStore.ensureGroupProjectSubscribed(PROJECT_ID)
    await connecting

    expect({ subscribed, tokenRequests: tokenRequests(), eventSources: FakeEventSource.instances.length }).toEqual({
      subscribed: true,
      tokenRequests: 1,
      eventSources: 1,
    })
  })

  it('reads a second token when the connection token does not cover the project topic', async () => {
    vi.stubGlobal(
      'fetch',
      vi
        .fn()
        .mockResolvedValueOnce(tokenResponse([USER_TOPIC]))
        .mockResolvedValueOnce(tokenResponse([USER_TOPIC, PROJECT_TOPIC])),
    )
    const syncStore = useSyncStore()
    signedInAuthStore()

    const connecting = syncStore.connect()
    const subscribed = await syncStore.ensureGroupProjectSubscribed(PROJECT_ID)
    await connecting

    expect({ subscribed, tokenRequests: tokenRequests(), eventSources: FakeEventSource.instances.length }).toEqual({
      subscribed: true,
      tokenRequests: 2,
      eventSources: 2,
    })
  })
})
