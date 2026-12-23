import { createPinia, setActivePinia } from 'pinia'
import { useAnnouncer } from '@/composables/useAnnouncer'
import { useAuthStore } from '@/stores/auth'
import { useSyncStore } from '@/stores/sync'
import type { User } from '@/types'

class FakeEventSource {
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

function receiveSync(syncType: string, status: string, progress: number | null = null): void {
  const message = { syncType, status, progress, message: null, data: null, timestamp: '2026-12-23T08:00:00+00:00' }
  FakeEventSource.instances[FakeEventSource.instances.length - 1].onmessage?.(new MessageEvent('message', { data: JSON.stringify(message) }))
}

async function connectSyncStore(): Promise<void> {
  const authStore = useAuthStore()
  authStore.token = 'test-token'
  authStore.user = {
    id: '00000000-0000-4000-8000-000000156000',
    authStatus: 'valid',
    mainCharacter: null,
    characters: [],
    corporationId: 98000156,
    corporationName: 'Castell Extraction',
  } as User

  useSyncStore()
  await vi.waitFor(() => expect(FakeEventSource.instances.length).toBeGreaterThan(0))
  FakeEventSource.instances[FakeEventSource.instances.length - 1].onopen?.()
}

function revisions() {
  const announcer = useAnnouncer()
  return { polite: announcer.politeRevision.value, assertive: announcer.assertiveRevision.value }
}

beforeEach(async () => {
  setActivePinia(createPinia())
  FakeEventSource.instances = []
  vi.stubGlobal('EventSource', FakeEventSource)
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
    token: 'mercure-jwt',
    topics: ['/user/00000000-0000-4000-8000-000000156000/sync/character-assets'],
    hubUrl: '/.well-known/mercure',
  }), { status: 200 })))
  await connectSyncStore()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('sync store announcements', () => {
  it('announces one polite sentence naming the sync when it completes', () => {
    receiveSync('industry-jobs', 'completed')

    expect(useAnnouncer().politeMessage.value).toBe('Industry jobs sync finished.')
  })

  it('announces one assertive sentence naming the sync when it fails', () => {
    receiveSync('character-assets', 'error')

    expect(useAnnouncer().assertiveMessage.value).toBe('Character assets sync failed.')
  })

  it('announces nothing for the started and in-progress steps of a sync', () => {
    const before = revisions()

    receiveSync('character-assets', 'started', 0)
    receiveSync('character-assets', 'in_progress', 40)

    expect(revisions()).toEqual(before)
  })

  it('keeps the silent sync types quiet even when they complete or fail', () => {
    const before = revisions()

    receiveSync('wallet-journal', 'completed')
    receiveSync('corporation-mining-extractions', 'error')

    expect(revisions()).toEqual(before)
  })

  it('names a sync without a label by its raw type', () => {
    receiveSync('moon-tax', 'completed')

    expect(useAnnouncer().politeMessage.value).toBe('moon-tax sync finished.')
  })
})
