import { flushPromises, mount } from '@vue/test-utils'
import { defineComponent, h } from 'vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { InterfaceLocale } from '@/composables/useInterfaceLocale'

async function freshInterface(savedLocale: string) {
  vi.resetModules()
  localStorage.setItem('locale', savedLocale)
  const { i18n, loadLocaleMessages } = await import('@/i18n')
  const { useInterfaceLocale } = await import('@/composables/useInterfaceLocale')
  let setLocale!: (language: InterfaceLocale) => void
  mount(defineComponent({
    setup() {
      setLocale = useInterfaceLocale().setLocale
      return () => h('div')
    },
  }), { global: { plugins: [i18n] } })
  const loaded = () => ['en', 'fr'].filter(language => Object.keys(i18n.global.getLocaleMessage(language)).length > 0)
  return { i18n, loadLocaleMessages, setLocale, loaded }
}

describe('interface messages', () => {
  it('ships none in the entry and loads the active language only', async () => {
    const { i18n, loadLocaleMessages, loaded } = await freshInterface('fr')
    expect(loaded()).toEqual([])

    await loadLocaleMessages(i18n.global.locale.value)

    expect(loaded()).toEqual(['fr'])
  })

  it('loads the other language before switching to it', async () => {
    const { i18n, loadLocaleMessages, setLocale, loaded } = await freshInterface('fr')
    await loadLocaleMessages('fr')

    setLocale('en')
    await flushPromises()
    await vi.waitFor(() => expect(i18n.global.locale.value).toBe('en'))

    expect(loaded()).toEqual(['en', 'fr'])
  })

  it('keeps the last language asked for when the other one is still loading', async () => {
    const { i18n, loadLocaleMessages, setLocale, loaded } = await freshInterface('fr')
    await loadLocaleMessages('fr')

    setLocale('en')
    setLocale('fr')
    await vi.waitFor(() => expect(loaded()).toEqual(['en', 'fr']))

    expect(i18n.global.locale.value).toBe('fr')
  })

  it('falls back to French for a saved language it does not know', async () => {
    const { i18n } = await freshInterface('de')

    expect(i18n.global.locale.value).toBe('fr')
  })

  it('has the same keys in both languages, as only one of them is loaded', () => {
    const keysOf = (messages: object, prefix = ''): string[] => Object.entries(messages).flatMap(([key, value]) =>
      typeof value === 'object' ? keysOf(value, `${prefix}${key}.`) : [`${prefix}${key}`])

    expect(keysOf(en).sort()).toEqual(keysOf(fr).sort())
  })
})
