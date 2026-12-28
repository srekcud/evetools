import { mount } from '@vue/test-utils'

afterEach(() => {
  localStorage.clear()
  document.documentElement.lang = ''
  vi.resetModules()
})

async function mountLocaleSwitcher(): Promise<(language: 'fr' | 'en') => void> {
  const { i18n } = await import('@/i18n')
  const { useInterfaceLocale } = await import('@/composables/useInterfaceLocale')
  let switchLocale: (language: 'fr' | 'en') => void = () => undefined
  mount({
    template: '<div />',
    setup() {
      switchLocale = useInterfaceLocale().setLocale
      return {}
    },
  }, { global: { plugins: [i18n] } })
  return switchLocale
}

describe('document language', () => {
  it('starts on the language stored for the interface', async () => {
    vi.resetModules()
    localStorage.setItem('locale', 'fr')

    await import('@/i18n')

    expect(document.documentElement.lang).toBe('fr')
  })

  it('follows the interface language when the player switches it', async () => {
    vi.resetModules()
    localStorage.setItem('locale', 'fr')
    const setLocale = await mountLocaleSwitcher()

    setLocale('en')

    await vi.waitFor(() => expect(document.documentElement.lang).toBe('en'))
  })

  it('goes back to French when the player switches back', async () => {
    vi.resetModules()
    localStorage.setItem('locale', 'en')
    const setLocale = await mountLocaleSwitcher()

    setLocale('fr')

    await vi.waitFor(() => expect(document.documentElement.lang).toBe('fr'))
  })
})
