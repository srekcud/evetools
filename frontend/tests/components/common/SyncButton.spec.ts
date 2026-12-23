import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import SyncButton from '@/components/common/SyncButton.vue'

function mountButton(props: Record<string, unknown> = {}, locale: 'en' | 'fr' = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(SyncButton, { props, global: { plugins: [i18n] } })
}

describe('SyncButton', () => {
  it('is a secondary button labelled Sync that does not submit forms', () => {
    const button = mountButton().get('[data-testid="sync-button"]')

    expect(button.text()).toBe('Sync')
    expect(button.classes()).toContain('btn-secondary')
    expect(button.classes()).not.toContain('btn-primary')
    expect(button.attributes('type')).toBe('button')
  })

  it('is labelled Synchroniser in French', () => {
    expect(mountButton({}, 'fr').get('[data-testid="sync-button"]').text()).toBe('Synchroniser')
  })

  it('shows Syncing..., is disabled and spins its icon while loading', () => {
    const button = mountButton({ loading: true }).get('[data-testid="sync-button"]')

    expect(button.text()).toBe('Syncing...')
    expect(button.attributes('disabled')).toBeDefined()
    expect(button.get('svg').classes()).toContain('animate-spin')
  })

  it('does not spin its icon when idle', () => {
    expect(mountButton().get('svg').classes()).not.toContain('animate-spin')
  })

  it('is disabled when asked to be, and keeps the Sync label', () => {
    const button = mountButton({ disabled: true }).get('[data-testid="sync-button"]')

    expect(button.attributes('disabled')).toBeDefined()
    expect(button.text()).toBe('Sync')
  })

  it('shows a custom label over the default one', () => {
    const button = mountButton({ label: 'Available at 12:00', disabled: true }).get('[data-testid="sync-button"]')

    expect(button.text()).toBe('Available at 12:00')
  })

  it('passes the title through', () => {
    expect(mountButton({ title: 'Pull from ESI' }).get('[data-testid="sync-button"]').attributes('title')).toBe('Pull from ESI')
  })

  it('reacts to a click when enabled', async () => {
    const onClick = vi.fn()
    const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
    const wrapper = mount(SyncButton, { attrs: { onClick }, global: { plugins: [i18n] } })

    await wrapper.get('[data-testid="sync-button"]').trigger('click')

    expect(onClick).toHaveBeenCalledTimes(1)
  })
})
