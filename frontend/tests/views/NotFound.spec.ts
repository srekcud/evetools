import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import NotFound from '@/views/NotFound.vue'
import { useAuthStore } from '@/stores/auth'
import { messagesFor } from '../startupRefreshHarness'

const STORED_USER = { id: 'user-1', authStatus: 'ok', mainCharacter: null, characters: [], corporationId: 1, corporationName: 'Corp' }
const MAIN_LAYOUT_STUB = { template: '<div data-testid="main-layout"><slot /></div>' }

enableAutoUnmount(afterEach)

async function mountNotFound(signedIn: boolean, locale: 'en' | 'fr' = 'en') {
  const pinia = createPinia()
  setActivePinia(pinia)
  if (signedIn) {
    const authStore = useAuthStore()
    authStore.token = 'valid-token'
    authStore.user = STORED_USER
  }
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/dashboard', name: 'dashboard', component: { template: '<div />' } },
      { path: '/login', name: 'login', component: { template: '<div />' } },
      { path: '/:pathMatch(.*)*', name: 'not-found', component: NotFound },
    ],
  })
  await router.push('/old/bookmark')
  await router.isReady()
  return mount(NotFound, {
    global: { plugins: [pinia, router, messagesFor(locale)], stubs: { MainLayout: MAIN_LAYOUT_STUB } },
  })
}

describe('NotFound view', () => {
  it('shows the page not found message inside the main layout for a signed-in player, with the dashboard link and the palette hint', async () => {
    const wrapper = await mountNotFound(true)

    const page = wrapper.get('[data-testid="not-found-page"]')
    expect({
      insideMainLayout: wrapper.find('[data-testid="main-layout"] [data-testid="not-found-page"]').exists(),
      pageHeadingLevel: page.get('h2').element.tagName,
      heading: page.get('h2').text(),
      dashboardLink: page.get('a[href="/dashboard"]').text(),
      paletteHint: page.text().includes('Ctrl K'),
    }).toEqual({ insideMainLayout: true, pageHeadingLevel: 'H2', heading: 'Page not found', dashboardLink: 'Go to the dashboard', paletteHint: true })
  })

  it('shows the same message without the main layout for a visitor, with a link to the sign-in page', async () => {
    const wrapper = await mountNotFound(false)

    const page = wrapper.get('[data-testid="not-found-page"]')
    expect({
      insideMainLayout: wrapper.find('[data-testid="main-layout"]').exists(),
      heading: page.get('h1').text(),
      loginLink: page.find('a[href="/login"]').exists(),
      dashboardLink: page.find('a[href="/dashboard"]').exists(),
    }).toEqual({ insideMainLayout: false, heading: 'Page not found', loginLink: true, dashboardLink: false })
  })

  it('is translated in French', async () => {
    const wrapper = await mountNotFound(false, 'fr')

    expect(wrapper.get('[data-testid="not-found-page"] h1').text()).toBe('Page introuvable')
  })
})
