import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createMemoryHistory, createRouter } from 'vue-router'
import { nextTick } from 'vue'
import App from '@/App.vue'
import { useGroupCompanionStore } from '@/stores/group-industry/companion'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { useMiningCompanionStore } from '@/stores/miningCompanion'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { messagesFor } from '../startupRefreshHarness'

vi.mock('@/components/mining-site/MiningCompanionHost.vue', () => ({
  __esModule: true,
  default: { name: 'MiningCompanionHost', template: '<div data-testid="mining-host" />' },
}))
vi.mock('@/components/group-industry/GroupCompanionHost.vue', () => ({
  __esModule: true,
  default: { name: 'GroupCompanionHost', template: '<div data-testid="group-host" />' },
}))
vi.mock('@/components/planetary/PiCompanionHost.vue', () => ({
  __esModule: true,
  default: { name: 'PiCompanionHost', template: '<div data-testid="pi-host" />' },
}))
vi.mock('@/components/intel/IntelCompanionHost.vue', () => ({
  __esModule: true,
  default: { name: 'IntelCompanionHost', template: '<div data-testid="intel-host" />' },
}))

enableAutoUnmount(afterEach)

async function mountApp() {
  const pinia = createPinia()
  setActivePinia(pinia)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<div />' } }] })
  await router.push('/')
  await router.isReady()
  const wrapper = mount(App, {
    global: {
      plugins: [pinia, router, messagesFor('en')],
      stubs: { ToastContainer: true, StartupRefreshScreen: true, ConsentBanner: true, TopProgressBar: true, LiveAnnouncer: true },
    },
  })
  await flushPromises()
  return { wrapper, pinia }
}

const HOST_TEST_IDS = ['mining-host', 'group-host', 'pi-host', 'intel-host']

describe('App companion hosts', () => {
  it('mounts no companion host while no companion window is wanted', async () => {
    const { wrapper } = await mountApp()

    for (const testId of HOST_TEST_IDS) expect(wrapper.find(`[data-testid="${testId}"]`).exists()).toBe(false)
  })

  it('mounts the group host once a group project is detached, and only that one', async () => {
    const { wrapper, pinia } = await mountApp()

    useGroupCompanionStore(pinia).projectId = 'project-1'
    await flushPromises()

    expect(wrapper.find('[data-testid="group-host"]').exists()).toBe(true)
    for (const testId of ['mining-host', 'pi-host', 'intel-host']) expect(wrapper.find(`[data-testid="${testId}"]`).exists()).toBe(false)
  })

  it('mounts the planetary host once its companion is opened', async () => {
    const { wrapper, pinia } = await mountApp()

    usePiCompanionStore(pinia).open()
    await flushPromises()

    expect(wrapper.find('[data-testid="pi-host"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="intel-host"]').exists()).toBe(false)
  })

  it('mounts the intel host once its companion is opened', async () => {
    const { wrapper, pinia } = await mountApp()

    useIntelCompanionStore(pinia).open()
    await flushPromises()

    expect(wrapper.find('[data-testid="intel-host"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="pi-host"]').exists()).toBe(false)
  })

  it('mounts the mining host for a target, a window or a notice such as a blocked popup', async () => {
    const targeted = await mountApp()
    useMiningCompanionStore(targeted.pinia).retarget({ siteId: 'site-1', operationId: null })
    await flushPromises()
    expect(targeted.wrapper.find('[data-testid="mining-host"]').exists()).toBe(true)

    const blocked = await mountApp()
    useMiningCompanionStore(blocked.pinia).notice = 'miningCompanion.notices.popupBlocked'
    await flushPromises()
    expect(blocked.wrapper.find('[data-testid="mining-host"]').exists()).toBe(true)
  })

  it('keeps a host mounted after its companion closes so the window can close cleanly', async () => {
    const { wrapper, pinia } = await mountApp()
    const companion = usePiCompanionStore(pinia)

    companion.open()
    await flushPromises()
    companion.close()
    await nextTick()

    expect(wrapper.find('[data-testid="pi-host"]').exists()).toBe(true)
  })
})
