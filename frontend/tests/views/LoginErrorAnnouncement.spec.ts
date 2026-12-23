import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Login from '@/views/Login.vue'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {} })) as never,
  useRouter: vi.fn(() => ({ replace: vi.fn(), push: vi.fn() })) as never,
}))

enableAutoUnmount(afterEach)

describe('Login error announcement', () => {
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

  it('announces a failed redirect as an alert without a close button', async () => {
    const wrapper = mount(Login, {
      global: {
        plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
        stubs: { LegalFooter: true, LoadingSpinner: true },
      },
    })
    await flushPromises()

    await wrapper.get('button').trigger('click')
    await flushPromises()

    const alert = wrapper.get('[role="alert"]')
    expect({ text: alert.text(), closable: alert.find('button').exists() })
      .toEqual({ text: en.auth.failedRedirect, closable: false })
  })

  it('shows no alert before any failure', async () => {
    const wrapper = mount(Login, {
      global: {
        plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
        stubs: { LegalFooter: true, LoadingSpinner: true },
      },
    })
    await flushPromises()

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
  })
})
