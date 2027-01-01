import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import NotificationBell from '@/components/notifications/NotificationBell.vue'
import NotificationDropdown from '@/components/notifications/NotificationDropdown.vue'
import NotificationItem from '@/components/notifications/NotificationItem.vue'
import AccountMenu from '@/components/layout/AccountMenu.vue'
import { useNotificationsStore, type AppNotification } from '@/stores/notifications'

enableAutoUnmount(afterEach)

function buildNotification(overrides: Partial<AppNotification> = {}): AppNotification {
  return {
    id: 'n1',
    category: 'industry',
    level: 'info',
    title: 'Job finished',
    message: 'Your job is done',
    data: null,
    isRead: false,
    createdAt: new Date().toISOString(),
    route: null,
    ...overrides,
  } as AppNotification
}

function buildI18n(locale: 'en' | 'fr' = 'en') {
  return createI18n({ legacy: false, locale, messages: { en, fr } })
}

function mountBell(unreadCount: number, locale: 'en' | 'fr' = 'en'): VueWrapper {
  setActivePinia(createPinia())
  const store = useNotificationsStore()
  vi.spyOn(store, 'ensureUnreadCount').mockResolvedValue()
  vi.spyOn(store, 'fetchNotifications').mockResolvedValue()
  store.unreadCount = unreadCount
  return mount(NotificationBell, {
    attachTo: document.body,
    global: {
      plugins: [buildI18n(locale), createRouter({ history: createMemoryHistory(), routes: [] })],
      stubs: { NotificationSettings: true },
    },
  })
}

function mountDropdown(): VueWrapper {
  setActivePinia(createPinia())
  const store = useNotificationsStore()
  vi.spyOn(store, 'fetchNotifications').mockResolvedValue()
  store.notifications = [buildNotification()]
  return mount(NotificationDropdown, {
    attachTo: document.body,
    global: { plugins: [buildI18n(), createRouter({ history: createMemoryHistory(), routes: [] })] },
  })
}

async function openBell(wrapper: VueWrapper): Promise<void> {
  await wrapper.get('#notification-bell-btn').trigger('click')
  await flushPromises()
}

describe('NotificationDropdown on small screens', () => {
  it('is fixed under the header below sm and capped to the viewport width', () => {
    const classes = mountDropdown().get('[role="dialog"]').classes()

    expect(classes).toContain('w-[min(24rem,calc(100vw-1.5rem))]')
    expect(classes).toEqual(expect.arrayContaining(['max-sm:fixed', 'max-sm:inset-x-3', 'max-sm:top-14', 'max-sm:w-auto']))
    expect(classes).toEqual(expect.arrayContaining(['sm:absolute', 'sm:right-0', 'sm:top-full', 'sm:mt-2']))
    expect(classes).not.toContain('w-96')
  })
})

describe('NotificationBell button', () => {
  it('announces the unread count in its name', () => {
    expect(mountBell(3).get('#notification-bell-btn').attributes('aria-label')).toBe('Notifications, 3 unread')
    expect(mountBell(1).get('#notification-bell-btn').attributes('aria-label')).toBe('Notifications, 1 unread')
  })

  it('announces the unread count in French', () => {
    expect(mountBell(1, 'fr').get('#notification-bell-btn').attributes('aria-label')).toBe('Notifications, 1 non lue')
    expect(mountBell(4, 'fr').get('#notification-bell-btn').attributes('aria-label')).toBe('Notifications, 4 non lues')
  })

  it('keeps the plain title when nothing is unread', () => {
    expect(mountBell(0).get('#notification-bell-btn').attributes('aria-label')).toBe('Notifications')
  })

  it('hides the visual badge from assistive technologies', () => {
    expect(mountBell(3).get('#notification-bell-btn span[aria-hidden="true"]').text()).toBe('3')
  })

  it('declares the popup and points to the menu only while it is open', async () => {
    const wrapper = mountBell(0)
    const bell = wrapper.get('#notification-bell-btn')

    expect(bell.attributes('aria-haspopup')).toBe('dialog')
    expect(bell.attributes('aria-controls')).toBeUndefined()

    await openBell(wrapper)

    const dialog = wrapper.get('[role="dialog"]')
    expect(dialog.attributes('id')).toBeTruthy()
    expect(bell.attributes('aria-controls')).toBe(dialog.attributes('id'))
    expect(dialog.attributes('aria-label')).toBe('Notifications')
  })

  it('moves the focus to the first button of the menu when it opens', async () => {
    const wrapper = mountBell(0)

    await openBell(wrapper)

    const firstButton = wrapper.get('[role="dialog"] button').element
    expect(document.activeElement).toBe(firstButton)
  })

  it('closes on Escape and gives the focus back to the bell', async () => {
    const wrapper = mountBell(0)
    await openBell(wrapper)

    document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))
    await flushPromises()

    expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
    expect(document.activeElement).toBe(wrapper.get('#notification-bell-btn').element)
  })

  it('closes on Escape pressed from inside the menu', async () => {
    const wrapper = mountBell(0)
    await openBell(wrapper)

    await wrapper.get('[role="dialog"] button').trigger('keydown', { key: 'Escape' })
    await flushPromises()

    expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
    expect(document.activeElement).toBe(wrapper.get('#notification-bell-btn').element)
  })

  it('does not steal the focus on an outside click', async () => {
    const wrapper = mountBell(0)
    const outside = document.createElement('input')
    document.body.appendChild(outside)
    await openBell(wrapper)
    outside.focus()

    document.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))
    outside.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }))
    await flushPromises()

    expect(wrapper.find('[role="dialog"]').exists()).toBe(false)
    expect(document.activeElement).toBe(outside)
    outside.remove()
  })
})

describe('NotificationDropdown category filters', () => {
  it('marks only the active filter as pressed', async () => {
    const wrapper = mountDropdown()
    const pills = wrapper.findAll('button[aria-pressed]')

    expect(pills.length).toBe(13)
    expect(pills.filter(pill => pill.attributes('aria-pressed') === 'true').map(pill => pill.text())).toEqual(['All'])

    await pills.find(pill => pill.text() === en.notificationHub.categories.industry)?.trigger('click')

    expect(wrapper.findAll('button[aria-pressed="true"]').map(pill => pill.text())).toEqual([en.notificationHub.categories.industry])
  })
})

describe('NotificationItem unread state', () => {
  function mountItem(isRead: boolean, locale: 'en' | 'fr' = 'en'): VueWrapper {
    return mount(NotificationItem, {
      props: { notification: buildNotification({ isRead }) },
      global: { plugins: [buildI18n(locale)] },
    })
  }

  it('gives an unread notification a screen-reader-only unread text before its title', () => {
    const titleButton = mountItem(false).get('button')
    const hint = titleButton.get('.sr-only')

    expect(hint.text()).toBe('Unread')
    expect(titleButton.text()).toBe('UnreadJob finished')
  })

  it('translates the unread text', () => {
    expect(mountItem(false, 'fr').get('button .sr-only').text()).toBe(fr.notificationHub.unread)
  })

  it('has no unread text once read', () => {
    expect(mountItem(true).find('.sr-only').exists()).toBe(false)
  })
})

describe('AccountMenu button', () => {
  it('has an accessible name even when the name block is hidden on mobile', () => {
    const wrapper = mount(AccountMenu, {
      props: { character: null, isLoggingOut: false },
      global: {
        plugins: [
          buildI18n(),
          createRouter({ history: createMemoryHistory(), routes: [] }),
        ],
      },
    })

    expect(wrapper.get('button[aria-haspopup="menu"]').attributes('aria-label')).toBe('Account menu')
  })
})
