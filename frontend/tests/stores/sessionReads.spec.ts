import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useAdminStore } from '@/stores/admin'
import { useNotificationsStore, type AppNotification } from '@/stores/notifications'

vi.mock('@/services/api', async (importOriginal) => ({
  ...await importOriginal<typeof import('@/services/api')>(),
  apiRequest: vi.fn(),
}))

beforeEach(() => {
  setActivePinia(createPinia())
  localStorage.setItem('jwt_token', 'first-session')
  vi.mocked(apiRequest).mockReset()
})

describe('admin access', () => {
  beforeEach(() => {
    vi.mocked(apiRequest).mockResolvedValue({ hasAccess: true, characterName: 'Voss' })
  })

  it('is read once per session, concurrent checks included', async () => {
    const store = useAdminStore()

    const answers = await Promise.all([store.checkAccess(), store.checkAccess()])
    answers.push(await store.checkAccess())

    expect(answers).toEqual([true, true, true])
    expect(apiRequest).toHaveBeenCalledTimes(1)
  })

  it('is read again after a login', async () => {
    const store = useAdminStore()
    await store.checkAccess()

    localStorage.setItem('jwt_token', 'second-session')
    await store.checkAccess()

    expect(apiRequest).toHaveBeenCalledTimes(2)
  })

  it('is read again after a failed read', async () => {
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('down'))
    const store = useAdminStore()

    expect(await store.checkAccess()).toBe(false)
    expect(await store.checkAccess()).toBe(true)
  })
})

describe('unread notification count', () => {
  beforeEach(() => {
    vi.mocked(apiRequest).mockResolvedValue({ count: 4 })
  })

  it('is read once per session and then follows the pushed notifications', async () => {
    const store = useNotificationsStore()
    await store.ensureUnreadCount()

    store.addNotification({ id: 'n1', isRead: false } as AppNotification)
    await store.ensureUnreadCount()

    expect(store.unreadCount).toBe(5)
    expect(apiRequest).toHaveBeenCalledTimes(1)
  })

  it('is read again after a login', async () => {
    const store = useNotificationsStore()
    await store.ensureUnreadCount()

    localStorage.setItem('jwt_token', 'second-session')
    await store.ensureUnreadCount()

    expect(apiRequest).toHaveBeenCalledTimes(2)
  })

  it('is read again after a failed read', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => {})
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('down'))
    const store = useNotificationsStore()

    await store.ensureUnreadCount()
    await store.ensureUnreadCount()

    expect(store.unreadCount).toBe(4)
  })
})
