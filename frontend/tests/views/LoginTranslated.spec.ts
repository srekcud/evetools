import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import Login from '@/views/Login.vue'
import { expectOnlyLocaleTexts, messageOf, TEST_LOCALES, type TestLocale } from '../localeTexts'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {} })) as never,
  useRouter: vi.fn(() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

enableAutoUnmount(afterEach)

async function mountLogin(locale: TestLocale) {
  const wrapper = mount(Login, {
    global: {
      plugins: [createI18n({ legacy: false, locale, messages: { fr, en } })],
      stubs: { LegalFooter: true, LoadingSpinner: true },
    },
  })
  await flushPromises()
  return wrapper
}

describe('Login in the visitor language', () => {
  beforeEach(() => {
    setActivePinia(createPinia())
    vi.stubGlobal('fetch', vi.fn(async (url: string) => {
      if (url === '/auth/eve/redirect') return new Response(JSON.stringify({}), { status: 200 })
      return new Response(JSON.stringify([{ status: 'green' }]), { status: 200 })
    }))
  })

  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it.each(TEST_LOCALES)('shows the tagline and the reassurance lines in %s', async locale => {
    const wrapper = await mountLogin(locale)

    expectOnlyLocaleTexts(wrapper.text(), locale, ['auth.tagline', 'auth.secureAuth', 'auth.noCredentialsShared'])
  })

  it.each([
    ['en', 'Capsuleer Toolkit'],
    ['fr', 'Boîte à outils du capsulier'],
  ] as const)('names the app as a capsuleer toolkit in %s', async (locale, tagline) => {
    const wrapper = await mountLogin(locale)

    expect(wrapper.text()).toContain(tagline)
  })

  it.each(TEST_LOCALES)('labels the SSO button image in %s', async locale => {
    const wrapper = await mountLogin(locale)

    expect(wrapper.get('button img').attributes('alt')).toBe(messageOf(locale, 'auth.ssoButtonAlt'))
  })

  it('no longer hard-codes the English tagline for a French visitor', async () => {
    const wrapper = await mountLogin('fr')

    expect(wrapper.text()).not.toContain('Capsuleer Toolkit')
  })

  it('announces a failed redirect in French for a French visitor', async () => {
    const wrapper = await mountLogin('fr')

    await wrapper.get('button').trigger('click')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe(messageOf('fr', 'auth.failedRedirect'))
  })
})
