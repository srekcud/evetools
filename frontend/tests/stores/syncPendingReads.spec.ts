import { createPinia, setActivePinia } from 'pinia'
import { forgetPendingReads } from '@/services/pendingReads'
import { useAuthStore } from '@/stores/auth'
import { useSyncStore } from '@/stores/sync'
import type { User } from '@/types'

vi.mock(import('@/services/pendingReads'), async importOriginal => ({
  ...(await importOriginal()),
  forgetPendingReads: vi.fn(),
}))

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

function receive(message: Record<string, unknown>): void {
  const source = FakeEventSource.instances[FakeEventSource.instances.length - 1]
  source.onmessage?.(new MessageEvent('message', { data: JSON.stringify(message) }))
}

function syncMessage(status: string): Record<string, unknown> {
  return { syncType: 'industry-jobs', status, progress: 50, message: null, data: null, timestamp: '2026-12-30T10:00:00+00:00' }
}

beforeEach(async () => {
  localStorage.setItem('jwt_token', 'token-sync')
  setActivePinia(createPinia())
  FakeEventSource.instances = []
  vi.stubGlobal('EventSource', FakeEventSource)
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify({
    token: 'mercure-jwt',
    topics: ['/user/user-pending-reads/sync/industry-jobs'],
    hubUrl: '/.well-known/mercure',
  }), { status: 200 })))
  vi.spyOn(console, 'debug').mockImplementation(() => undefined)
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
  const authStore = useAuthStore()
  authStore.token = 'test-token'
  authStore.user = { id: 'user-pending-reads', authStatus: 'valid', mainCharacter: null, characters: [] } as unknown as User
  await useSyncStore().connect()
  await vi.waitFor(() => expect(FakeEventSource.instances.length).toBeGreaterThan(0))
  FakeEventSource.instances[0].onopen?.()
  vi.mocked(forgetPendingReads).mockClear()
})

afterEach(() => {
  vi.restoreAllMocks()
  vi.unstubAllGlobals()
})

describe('sync store, pending reads', () => {
  it('keeps the pending reads when a sync reports its progress', () => {
    receive(syncMessage('in_progress'))
    receive(syncMessage('started'))

    expect(forgetPendingReads).not.toHaveBeenCalled()
  })

  it('forgets the pending reads when a sync completes', () => {
    receive(syncMessage('completed'))

    expect(forgetPendingReads).toHaveBeenCalledTimes(1)
  })

  it('forgets the pending reads when a sync fails', () => {
    receive(syncMessage('error'))

    expect(forgetPendingReads).toHaveBeenCalledTimes(1)
  })

  it('forgets the pending reads when a project event changes the data', () => {
    receive({ action: 'bom_changed', projectId: 'project-1', data: null, timestamp: '2026-12-30T10:00:00+00:00' })

    expect(forgetPendingReads).toHaveBeenCalledTimes(1)
  })

  it('forgets the pending reads when a notification arrives', () => {
    receive({ id: 'notification-1', category: 'industry', title: 'Job done', timestamp: '2026-12-30T10:00:00+00:00' })

    expect(forgetPendingReads).toHaveBeenCalledTimes(1)
  })

  it('forgets the pending reads when an alert arrives', () => {
    receive({ alertType: 'market-price', data: {}, timestamp: '2026-12-30T10:00:00+00:00' })

    expect(forgetPendingReads).toHaveBeenCalledTimes(1)
  })
})
