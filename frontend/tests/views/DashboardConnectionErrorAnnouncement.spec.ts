import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import { useSyncStore } from '@/stores/sync'
import Dashboard from '@/views/Dashboard.vue'

const CONNECTION_ERROR = 'Real-time connection lost. Refresh the page to reconnect.'

async function mountDashboard(connectionError: string | null) {
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async () => new Response(JSON.stringify([]), { status: 200 })))
  useSyncStore().connectionError = connectionError
  const wrapper = mount(Dashboard, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

describe('Dashboard real-time connection error', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('is announced as an alert carrying the connection error', async () => {
    const wrapper = await mountDashboard(CONNECTION_ERROR)

    const alert = wrapper.findAll('[role="alert"]').find(candidate => candidate.text().includes(CONNECTION_ERROR))
    expect(alert?.exists()).toBe(true)
  })

  it('shows no connection alert when the connection is healthy', async () => {
    const wrapper = await mountDashboard(null)

    expect(wrapper.text()).not.toContain(CONNECTION_ERROR)
  })
})
