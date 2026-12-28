import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import NotificationDropdown from '@/components/notifications/NotificationDropdown.vue'
import NotificationItem from '@/components/notifications/NotificationItem.vue'
import { useNotificationsStore, type AppNotification } from '@/stores/notifications'

enableAutoUnmount(afterEach)

const DONATION_NOTIFICATION = {
  id: 'notification-donation-1',
  category: 'donation',
  level: 'success',
  title: 'Donation: 50,000,000 ISK from Juno Marek',
  message: 'for the beers',
  data: null,
  route: null,
  isRead: false,
  createdAt: new Date().toISOString(),
} as AppNotification

function mountDropdown(): { dropdown: VueWrapper; fetchNotifications: ReturnType<typeof vi.fn> } {
  setActivePinia(createPinia())
  const fetchNotifications = vi.spyOn(useNotificationsStore(), 'fetchNotifications').mockResolvedValue()
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const router = createRouter({ history: createMemoryHistory(), routes: [] })
  const dropdown = mount(NotificationDropdown, { global: { plugins: [i18n, router] } })
  return { dropdown, fetchNotifications }
}

function iconOf(notification: AppNotification): string | undefined {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  return mount(NotificationItem, { props: { notification }, global: { plugins: [i18n] } }).find('svg path').attributes('d')
}

describe('donation notification category', () => {
  it('is labelled in English and in French, has its own filter tab that fetches only that category and its own icon', async () => {
    const categories = (messages: { notificationHub: { categories: object } }) => messages.notificationHub.categories as Record<string, string | undefined>
    expect([categories(en).donation, categories(fr).donation]).toEqual(['Donations received', 'Dons reçus'])

    const { dropdown, fetchNotifications } = mountDropdown()
    const tab = dropdown.findAll('button').find(button => button.text() === 'Donations received')
    await tab?.trigger('click')

    expect(fetchNotifications).toHaveBeenLastCalledWith(1, 'donation')
    expect(iconOf(DONATION_NOTIFICATION)).toBeTruthy()
    expect(iconOf(DONATION_NOTIFICATION)).not.toBe(iconOf({ ...DONATION_NOTIFICATION, category: 'price' }))
  })
})
