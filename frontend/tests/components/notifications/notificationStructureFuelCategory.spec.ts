import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import NotificationDropdown from '@/components/notifications/NotificationDropdown.vue'
import NotificationItem from '@/components/notifications/NotificationItem.vue'
import { categoryColors, categoryIcons } from '@/components/notifications/notificationConstants'
import { useNotificationsStore, type AppNotification } from '@/stores/notifications'

enableAutoUnmount(afterEach)

const STRUCTURE_FUEL_NOTIFICATION: AppNotification = {
  id: 'notification-structure-fuel-1',
  category: 'structure_fuel',
  level: 'warning',
  title: 'Structure low on fuel',
  message: 'Jaspet - Fuel Depot in Jaspet has 2.5 days of fuel left',
  data: { structureId: 1035000000301, stage: 'three_days' },
  route: '/mining/structures',
  isRead: false,
  createdAt: new Date().toISOString(),
}

function mountDropdown(): { dropdown: VueWrapper; fetchNotifications: ReturnType<typeof vi.fn> } {
  setActivePinia(createPinia())
  const fetchNotifications = vi.spyOn(useNotificationsStore(), 'fetchNotifications').mockResolvedValue()
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const router = createRouter({ history: createMemoryHistory(), routes: [] })
  const dropdown = mount(NotificationDropdown, { global: { plugins: [i18n, router] } })
  return { dropdown, fetchNotifications }
}

function renderedIcon(notification: AppNotification): { path: string | undefined; classes: string[] } {
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const svg = mount(NotificationItem, { props: { notification }, global: { plugins: [i18n] } }).get('svg')
  return { path: svg.find('path').attributes('d'), classes: svg.classes() }
}

describe('structure_fuel notification category', () => {
  it('is labelled in English and in French, has its own filter tab that fetches only that category', async () => {
    const categories = (messages: { notificationHub: { categories: object } }) => messages.notificationHub.categories as Record<string, string | undefined>
    expect([categories(en).structure_fuel, categories(fr).structure_fuel]).toEqual(['Structure Fuel', 'Carburant des structures'])

    const { dropdown, fetchNotifications } = mountDropdown()
    const tab = dropdown.findAll('button').find(button => button.text() === 'Structure Fuel')
    await tab?.trigger('click')

    expect(fetchNotifications).toHaveBeenLastCalledWith(1, 'structure_fuel')
  })

  it('has its own icon and its own color, shared with no other category', () => {
    const structureFuel = renderedIcon(STRUCTURE_FUEL_NOTIFICATION)
    const esi = renderedIcon({ ...STRUCTURE_FUEL_NOTIFICATION, category: 'esi' })

    expect(Object.keys(categoryIcons)).toContain('structure_fuel')
    expect(Object.keys(categoryColors)).toContain('structure_fuel')
    expect(structureFuel.path).toBe(categoryIcons.structure_fuel)
    expect(structureFuel.path).not.toBe(esi.path)
    expect(structureFuel.classes).toContain(categoryColors.structure_fuel)
    expect(new Set(Object.values(categoryColors)).size).toBe(Object.keys(categoryColors).length)
    expect(new Set(Object.values(categoryIcons)).size).toBe(Object.keys(categoryIcons).length)
  })

  it('tells in English and in French that planetary, structure fuel, in-game structure and Intel alerts reach Discord', () => {
    const help = (messages: { notificationHub: { discord: { help: string } } }) => messages.notificationHub.discord.help

    expect(help(en)).toBe('The webhook URL is a secret: it is stored encrypted and never shown again. Only planetary industry, structure fuel, in-game structure and Intel alerts are sent to Discord.')
    expect(help(fr)).toBe("L'URL du webhook est un secret : elle est chiffrée et ne s'affiche plus jamais. Seules les alertes d'industrie planétaire, de carburant des structures, de structure du jeu et Intel sont envoyées sur Discord.")
  })
})
