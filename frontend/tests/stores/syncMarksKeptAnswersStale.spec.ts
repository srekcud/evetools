import { createPinia, setActivePinia } from 'pinia'
import { forgetKeptMemory, rememberAnswer } from '@/services/keptAnswers'
import { INDUSTRY_SLOTS_ENDPOINT } from '@/services/keptEndpoints'
import { KEPT_MIN_AGE_MS, hasFreshKeptAnswer } from '@/services/keptFreshness'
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

const ONE_MILLISECOND = 1

function lastEventSource(): FakeEventSource {
  return FakeEventSource.instances[FakeEventSource.instances.length - 1]
}

function receive(syncType: string, status: string): void {
  const message = { syncType, status, progress: 100, message: null, data: null, timestamp: '2026-12-30T10:00:00+00:00' }
  lastEventSource().onmessage?.(new MessageEvent('message', { data: JSON.stringify(message) }))
}

async function connectedSyncStore(): Promise<void> {
  const authStore = useAuthStore()
  authStore.token = 'test-token'
  authStore.user = { id: 'user-kept-reads', authStatus: 'valid', mainCharacter: null, characters: [] } as unknown as User
  await useSyncStore().connect()
  await vi.waitFor(() => expect(FakeEventSource.instances.length).toBeGreaterThan(0))
  lastEventSource().onopen?.()
}

function keepSlotsAnswerThatIsFresh(): void {
  rememberAnswer(INDUSTRY_SLOTS_ENDPOINT, { characters: [] })
  vi.advanceTimersByTime(ONE_MILLISECOND)
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(new Date('2026-12-30T10:00:00Z'))
  localStorage.setItem('jwt_token', 'token-sync')
  sessionStorage.clear()
  forgetKeptMemory()
  setActivePinia(createPinia())
  FakeEventSource.instances = []
  vi.stubGlobal('EventSource', FakeEventSource)
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
    token: 'mercure-jwt',
    topics: ['/user/user-kept-reads/sync/industry-jobs'],
    hubUrl: '/.well-known/mercure',
  }), { status: 200 })))
  vi.spyOn(console, 'debug').mockImplementation(() => undefined)
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
})

afterEach(() => {
  vi.useRealTimers()
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('sync store, kept answers', () => {
  it('stops reusing the slots answer when the industry-jobs sync reports', async () => {
    await connectedSyncStore()
    keepSlotsAnswerThatIsFresh()
    expect(hasFreshKeptAnswer(INDUSTRY_SLOTS_ENDPOINT)).toBe(true)

    receive('industry-jobs', 'completed')
    vi.advanceTimersByTime(ONE_MILLISECOND)

    expect(hasFreshKeptAnswer(INDUSTRY_SLOTS_ENDPOINT)).toBe(false)
  })

  it('keeps reusing the slots answer when an unrelated sync reports', async () => {
    await connectedSyncStore()
    keepSlotsAnswerThatIsFresh()

    receive('market-jita', 'completed')

    expect(hasFreshKeptAnswer(INDUSTRY_SLOTS_ENDPOINT)).toBe(true)
  })

  it('stops reusing every answer after the connection dropped and came back', async () => {
    await connectedSyncStore()
    keepSlotsAnswerThatIsFresh()
    const source = lastEventSource()

    source.readyState = FakeEventSource.CONNECTING
    source.onerror?.(new Event('error'))
    source.readyState = FakeEventSource.OPEN
    source.onopen?.()
    vi.advanceTimersByTime(ONE_MILLISECOND)

    expect(hasFreshKeptAnswer(INDUSTRY_SLOTS_ENDPOINT)).toBe(false)
  })

  it('names a minimum age for the slots answer', () => {
    expect(KEPT_MIN_AGE_MS[INDUSTRY_SLOTS_ENDPOINT]).toBeGreaterThan(0)
  })
})
