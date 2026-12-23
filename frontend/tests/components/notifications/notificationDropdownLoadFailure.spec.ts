import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import NotificationDropdown from '@/components/notifications/NotificationDropdown.vue'
import { apiRequest } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const LOAD_ERROR = 'Notifications could not be loaded'
const EMPTY = 'No notifications'

async function mountDropdown(): Promise<VueWrapper> {
  setActivePinia(createPinia())
  const wrapper = mount(NotificationDropdown, {
    global: {
      plugins: [
        createI18n({ legacy: false, locale: 'en', messages: { en, fr } }),
        createRouter({ history: createMemoryHistory(), routes: [] }),
      ],
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('NotificationDropdown when the list cannot be loaded', () => {
  it('shows an error banner with a Retry button instead of the empty state, and the Retry reloads the list', async () => {
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('Failed to fetch notifications'))
    vi.mocked(apiRequest).mockResolvedValue([] as never)

    const wrapper = await mountDropdown()

    expect(wrapper.get('[role="alert"]').text()).toContain(LOAD_ERROR)
    expect(wrapper.text()).not.toContain(EMPTY)
    expect(wrapper.text()).not.toContain('Failed to fetch notifications')

    const retry = wrapper.findAll('[role="alert"] button').find(button => button.text() === 'Retry')
    await retry?.trigger('click')
    await flushPromises()

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.text()).toContain(EMPTY)
  })

  it('keeps the plain empty state when the load succeeds with no notification', async () => {
    vi.mocked(apiRequest).mockResolvedValue([] as never)

    const wrapper = await mountDropdown()

    expect(wrapper.text()).toContain(EMPTY)
    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  })

  it('translates the load error message in French', () => {
    expect(fr.notificationHub.loadError).not.toBe(en.notificationHub.loadError)
  })
})
