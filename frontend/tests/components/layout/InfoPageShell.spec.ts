import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createRouter, createWebHistory } from 'vue-router'
import InfoPageShell from '@/components/layout/InfoPageShell.vue'
import { useAuthStore } from '@/stores/auth'
import { messagesFor } from '../../startupRefreshHarness'

const STORED_USER = { id: 'user-1', authStatus: 'ok', mainCharacter: null, characters: [], corporationId: 1, corporationName: 'Corp' }
const MAIN_LAYOUT_STUB = { template: '<div data-testid="main-layout"><slot /></div>' }
const BACK_LABEL = 'Back to app'
const FALLBACK_PATH = '/login'

enableAutoUnmount(afterEach)

async function mountShell(options: { signedIn: boolean, visited: string[] }) {
  const pinia = createPinia()
  setActivePinia(pinia)
  if (options.signedIn) {
    const authStore = useAuthStore()
    authStore.token = 'valid-token'
    authStore.user = STORED_USER
  }
  window.history.replaceState(null, '', '/')
  const page = { template: '<div />' }
  const router = createRouter({
    history: createWebHistory(),
    routes: [
      { path: '/login', component: page },
      { path: '/dashboard', component: page },
      { path: '/info', component: page },
    ],
  })
  for (const path of options.visited) await router.push(path)
  await router.isReady()
  const backSpy = vi.spyOn(router, 'back')
  const wrapper = mount(InfoPageShell, {
    props: { backTo: FALLBACK_PATH, backLabel: BACK_LABEL, label: 'Reading room' },
    slots: { default: '<p data-testid="content">Body</p>', header: '<nav data-testid="header-slot">Sections</nav>' },
    global: { plugins: [pinia, router, messagesFor('en')], stubs: { MainLayout: MAIN_LAYOUT_STUB } },
  })
  await flushPromises()
  return { wrapper, backSpy }
}

describe('InfoPageShell for a signed-in player', () => {
  it('shows the content and the header slot inside the main layout, without the public header, the back link or the label', async () => {
    const { wrapper } = await mountShell({ signedIn: true, visited: ['/dashboard', '/info'] })

    expect({
      contentInsideMainLayout: wrapper.find('[data-testid="main-layout"] [data-testid="content"]').exists(),
      headerSlotInsideMainLayout: wrapper.find('[data-testid="main-layout"] [data-testid="header-slot"]').exists(),
      publicHeader: wrapper.find('[data-testid="info-page-header"]').exists(),
      backControl: wrapper.find('[data-testid="info-page-back"]').exists(),
      label: wrapper.text().includes('Reading room'),
    }).toEqual({ contentInsideMainLayout: true, headerSlotInsideMainLayout: true, publicHeader: false, backControl: false, label: false })
  })
})

describe('InfoPageShell for a visitor', () => {
  it('shows the content in the public layout, with the label and the header slot in the sticky header and no main layout', async () => {
    const { wrapper } = await mountShell({ signedIn: false, visited: ['/info'] })

    expect({
      mainLayout: wrapper.find('[data-testid="main-layout"]').exists(),
      content: wrapper.find('[data-testid="content"]').exists(),
      headerSlotInHeader: wrapper.find('[data-testid="info-page-header"] [data-testid="header-slot"]').exists(),
      labelInHeader: wrapper.get('[data-testid="info-page-header"]').text().includes('Reading room'),
    }).toEqual({ mainLayout: false, content: true, headerSlotInHeader: true, labelInHeader: true })
  })

  it('links back to the fallback page when the visitor opened the page directly', async () => {
    const { wrapper } = await mountShell({ signedIn: false, visited: ['/info'] })

    const back = wrapper.get('[data-testid="info-page-back"]')

    expect([back.element.tagName, back.attributes('href'), back.text()]).toEqual(['A', FALLBACK_PATH, BACK_LABEL])
  })

  it('goes back in the history when the visitor came from another page of the app', async () => {
    const { wrapper, backSpy } = await mountShell({ signedIn: false, visited: ['/login', '/info'] })

    const back = wrapper.get('[data-testid="info-page-back"]')
    await back.trigger('click')

    expect([back.element.tagName, back.text(), backSpy.mock.calls.length]).toEqual(['BUTTON', BACK_LABEL, 1])
  })
})
