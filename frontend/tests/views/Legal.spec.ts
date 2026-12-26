import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { createMemoryHistory, createRouter } from 'vue-router'
import Legal from '@/views/Legal.vue'
import { useAuthStore } from '@/stores/auth'
import { messagesFor } from '../startupRefreshHarness'

const STORED_USER = { id: 'user-1', authStatus: 'ok', mainCharacter: null, characters: [], corporationId: 1, corporationName: 'Corp' }
const MAIN_LAYOUT_STUB = { template: '<div data-testid="main-layout"><slot /></div>' }
const SECTION_IDS = ['legal-notice', 'privacy-policy', 'ccp-disclaimer']

enableAutoUnmount(afterEach)

async function mountLegal(options: { signedIn?: boolean, locale?: 'en' | 'fr' } = {}) {
  const pinia = createPinia()
  setActivePinia(pinia)
  if (options.signedIn === true) {
    const authStore = useAuthStore()
    authStore.token = 'valid-token'
    authStore.user = STORED_USER
  }
  const page = { template: '<div />' }
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/login', component: page }, { path: '/legal', name: 'legal', component: Legal }, { path: '/characters', component: page }] })
  await router.push('/legal')
  await router.isReady()
  const i18n = messagesFor(options.locale ?? 'en')
  const wrapper = mount(Legal, { global: { plugins: [pinia, router, i18n], stubs: { MainLayout: MAIN_LAYOUT_STUB } } })
  await flushPromises()
  return { wrapper, i18n }
}

describe('Legal view layout', () => {
  it('renders inside the main layout for a signed-in player', async () => {
    const { wrapper } = await mountLegal({ signedIn: true })

    expect(wrapper.find('[data-testid="main-layout"] #legal-notice').exists()).toBe(true)
    expect(wrapper.find('[data-testid="info-page-header"]').exists()).toBe(false)
    expect(wrapper.find('h1').exists()).toBe(false)
  })

  it('renders in the public layout for a visitor, with the section navigation in the header and the back link to the sign-in page', async () => {
    const { wrapper } = await mountLegal()

    expect(wrapper.find('[data-testid="main-layout"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="info-page-header"] nav').exists()).toBe(true)
    expect(wrapper.get('[data-testid="info-page-back"]').attributes('href')).toBe('/login')
  })
})

describe('Legal view content', () => {
  it.each(['en', 'fr'] as const)('renders the three sections with their stable anchors, one page title and the section links in %s', async locale => {
    const { wrapper } = await mountLegal({ locale })

    expect(SECTION_IDS.map(id => wrapper.find(`section#${id}`).exists())).toEqual([true, true, true])
    expect(wrapper.findAll('h1').map(heading => heading.text())).toEqual([locale === 'en' ? 'Legal notices' : 'Mentions légales'])
    expect(wrapper.findAll('nav a').map(link => link.attributes('href'))).toEqual(SECTION_IDS.map(id => `#${id}`))
  })

  it('reads the English text and says that the French version prevails', async () => {
    const { wrapper } = await mountLegal({ locale: 'en' })

    const text = wrapper.text()
    expect(text).toContain('The French version prevails; this English version is a translation.')
    expect(text).toContain('Publisher')
    expect(text).toContain('Data Controller')
    expect(text).toContain('CCP Games Disclaimer')
  })

  it('reads the French text and says that the French version prevails', async () => {
    const { wrapper } = await mountLegal({ locale: 'fr' })

    const text = wrapper.text()
    expect(text).toContain('La version française fait foi ; la version anglaise est une traduction.')
    expect(text).toContain('Éditeur')
    expect(text).toContain('Responsable du traitement')
    expect(text).not.toContain('Data Controller')
  })

  it('switches to the other language without reloading when the language changes', async () => {
    const { wrapper, i18n } = await mountLegal({ locale: 'fr' })

    i18n.global.locale.value = 'en'
    await nextTick()

    expect(wrapper.text()).toContain('Data Controller')
    expect(wrapper.text()).not.toContain('Responsable du traitement')
  })

  it('keeps the link to the characters page for the account deletion in both languages', async () => {
    for (const locale of ['en', 'fr'] as const) {
      const { wrapper } = await mountLegal({ locale })

      expect(wrapper.find('section#privacy-policy a[href="/characters"]').exists()).toBe(true)
    }
  })

  it('shows the version of the app in the footer', async () => {
    const { wrapper } = await mountLegal()

    expect(wrapper.get('footer').text()).toMatch(/^EVE Tools v\S+$/)
  })
})
