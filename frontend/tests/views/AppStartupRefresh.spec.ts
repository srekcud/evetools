import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createMemoryHistory, createRouter } from 'vue-router'
import { apiRequest } from '@/services/api'
import App from '@/App.vue'
import { answerStartupRefresh, connectedSyncStore, installMercure, messagesFor, STARTUP_REFRESH_ENDPOINT, sync } from '../startupRefreshHarness'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const JOBS_LAST_READ = '2026-12-20T09:15:00+00:00'

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('App startup refresh', () => {
  it('asks once for the startup refresh of an authenticated player and shows the screen when it applies', async () => {
    const pinia = installMercure()
    await connectedSyncStore()
    answerStartupRefresh([sync('industry-jobs', 'started', 1, JOBS_LAST_READ)])
    const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<div />' } }] })
    await router.push('/')
    await router.isReady()

    const wrapper = mount(App, {
      attachTo: document.body,
      global: {
        plugins: [pinia, router, messagesFor('en')],
        stubs: { ToastContainer: true, MiningCompanionHost: true, GroupCompanionHost: true, PiCompanionHost: true },
      },
    })
    await flushPromises()

    expect(vi.mocked(apiRequest).mock.calls.filter(call => call[0] === STARTUP_REFRESH_ENDPOINT)).toHaveLength(1)
    expect(wrapper.get('[data-testid="startup-refresh-screen"]').text()).toContain('Industry jobs')
  })
})
