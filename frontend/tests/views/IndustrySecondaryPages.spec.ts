import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import fr from '@/i18n/locales/fr.json'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import IndustryHangars from '@/views/IndustryHangars.vue'
import IndustrySkills from '@/views/IndustrySkills.vue'
import type { User } from '@/types'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn(), resolve: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const BREADCRUMB = '[data-testid="industry-breadcrumb"]'

async function mountPage(page: typeof IndustrySkills | typeof IndustryHangars): Promise<VueWrapper> {
  const pinia = createPinia()
  setActivePinia(pinia)
  const authStore = useAuthStore()
  authStore.token = 'test-token'
  authStore.user = { id: 'user-1', authStatus: 'valid', mainCharacter: null, characters: [], corporationId: 98_000_001, corporationName: 'Test Corp' } as User
  const wrapper = mount(page, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'fr', messages: { fr } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        IndustryModuleTabs: true,
        RouterLink: RouterLinkStub,
      },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockRejectedValue(new Error('unavailable'))
  vi.stubGlobal('fetch', vi.fn(async () => new Response('{}', { status: 500 })))
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe.each([
  ['the skills page', IndustrySkills, 'Compétences'],
  ['the corporation hangars page', IndustryHangars, 'Hangars corpo'],
] as const)('%s inside the industry module', (_name, page, label) => {
  it('shows the module tabs with the workshop as the current page', async () => {
    const wrapper = await mountPage(page)

    expect(wrapper.findComponent(IndustryModuleTabs).props('active')).toBe('workshop')
  })

  it('shows a breadcrumb from the workshop to the page', async () => {
    const wrapper = await mountPage(page)

    const breadcrumb = wrapper.get(BREADCRUMB)
    expect(breadcrumb.text().replace(/\s+/g, ' ')).toBe(`Atelier › ${label}`)
    expect(breadcrumb.findComponent(RouterLinkStub).props('to')).toEqual({ name: 'industry' })
    expect(breadcrumb.find('[aria-current="page"]').text()).toBe(label)
  })
})
