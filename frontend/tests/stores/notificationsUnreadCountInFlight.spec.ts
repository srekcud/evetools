import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useNotificationsStore } from '@/stores/notifications'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function deferredCount() {
  let resolve: (value: unknown) => void = () => undefined
  const promise = new Promise(done => {
    resolve = done
  })
  return { promise, resolve }
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
})

describe('notifications store, concurrent unread count reads', () => {
  it('shares one request between two simultaneous fetchUnreadCount calls', async () => {
    const reply = deferredCount()
    vi.mocked(apiRequest).mockReturnValue(reply.promise)
    const store = useNotificationsStore()

    const first = store.fetchUnreadCount()
    const second = store.fetchUnreadCount()
    reply.resolve({ count: 4 })
    await Promise.all([first, second])

    expect({ calls: vi.mocked(apiRequest).mock.calls.length, unread: store.unreadCount }).toEqual({ calls: 1, unread: 4 })
  })

  it('reads the count again once the previous read is finished', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce({ count: 4 }).mockResolvedValueOnce({ count: 2 })
    const store = useNotificationsStore()

    await store.fetchUnreadCount()
    await store.fetchUnreadCount()

    expect({ calls: vi.mocked(apiRequest).mock.calls.length, unread: store.unreadCount }).toEqual({ calls: 2, unread: 2 })
  })
})
