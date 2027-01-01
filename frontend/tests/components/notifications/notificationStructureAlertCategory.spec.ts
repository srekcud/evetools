import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import NotificationDropdown from '@/components/notifications/NotificationDropdown.vue'
import NotificationItem from '@/components/notifications/NotificationItem.vue'
import NotificationSettings from '@/components/notifications/NotificationSettings.vue'
import { categoryColors } from '@/components/notifications/notificationConstants'
import { apiRequest } from '@/services/api'
import { useNotificationsStore, type AppNotification } from '@/stores/notifications'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

vi.mock('@/composables/usePushNotifications', () => ({
  usePushNotifications: () => ({
    isSupported: { value: true },
    permission: { value: 'granted' },
    requestPermission: vi.fn(),
    subscribe: vi.fn(),
  }),
}))

enableAutoUnmount(afterEach)

const STRUCTURE_ALERT_NOTIFICATION = {
  id: 'notification-structure-alert-1',
  category: 'structure_alert',
  level: 'critical',
  title: 'Structure under attack',
  message: 'Astrahus in Dodixie',
  data: { notificationId: 1729211001, type: 'StructureUnderAttack', structureId: 1035000000101, solarSystemId: 30002659, corporationId: 98211001, notifiedAt: '2027-01-01T11:30:00+00:00' },
  route: null,
  isRead: false,
  createdAt: new Date().toISOString(),
} as unknown as AppNotification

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

describe('structure_alert notification category', () => {
  it('is labelled in English and in French', () => {
    const categories = (messages: { notificationHub: { categories: object } }) => messages.notificationHub.categories as Record<string, string | undefined>

    expect([categories(en).structure_alert, categories(fr).structure_alert]).toEqual(['Structure alerts', 'Alertes de structure'])
  })

  it('has its own filter tab that fetches only that category', async () => {
    const { dropdown, fetchNotifications } = mountDropdown()

    const tab = dropdown.findAll('button').find(button => button.text() === 'Structure alerts')
    await tab?.trigger('click')

    expect(fetchNotifications).toHaveBeenLastCalledWith(1, 'structure_alert')
  })

  it('has its own icon, different from the EVE notifications one', () => {
    expect(iconOf(STRUCTURE_ALERT_NOTIFICATION)).toBeTruthy()
    expect(iconOf(STRUCTURE_ALERT_NOTIFICATION)).not.toBe(iconOf({ ...STRUCTURE_ALERT_NOTIFICATION, category: 'esi' }))
  })

  it('has its own colour, shared with no other category', () => {
    const colors = categoryColors as Record<string, string | undefined>
    const structureAlertColor = colors.structure_alert

    expect(structureAlertColor).toBeTruthy()
    const otherColors = Object.entries(colors).filter(([category]) => category !== 'structure_alert').map(([, color]) => color)
    expect(otherColors).not.toContain(structureAlertColor)
  })

  it('is listed in the preferences panel by its label, without a threshold input', async () => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === '/me/notification-preferences') {
        return { preferences: [{ category: 'structure_alert', enabled: true, thresholdMinutes: null, pushEnabled: false }] }
      }
      throw new Error(`unexpected request ${endpoint}`)
    })
    const wrapper = mount(NotificationSettings, {
      props: { inline: true },
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] },
    })
    await flushPromises()

    expect(wrapper.text()).toContain('Structure alerts')
    expect(wrapper.find('input[type="number"]').exists()).toBe(false)
  })
})
