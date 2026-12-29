import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Dashboard from '@/views/Dashboard.vue'
import { forgetKeptMemory } from '@/services/keptAnswers'
import { forgetPendingReads } from '@/services/pendingReads'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

const WALLETS = '/api/me/wallets'
const NET_WORTH = '/api/me/net-worth'
const MARKER = '[data-testid="dashboard-refreshing"]'
const CARD = '[data-testid="net-worth-card"]'
const SPINNER = '[data-testid="net-worth-spinner"]'

function wallets(totalBalance: number) {
  return { id: 'current', totalBalance, incomplete: false, wallets: [] }
}

function netWorth(inventoryValue: number, sellOrdersValue: number, buyOrdersValue: number) {
  return {
    id: 'current',
    characterCount: 2,
    inventoryCharactersSynced: 2,
    inventoryCharactersNeverSynced: 0,
    inventoryValue,
    inventoryUnpricedTypeCount: 0,
    sellOrdersValue,
    buyOrdersValue,
  }
}

const KEPT_FIGURES: GatedRoutes = url => {
  if (url === WALLETS) return { body: wallets(800_000_000) }
  if (url === NET_WORTH) return { body: netWorth(310_000_000, 60_000_000, 30_000_000) }
  return undefined
}

const FRESH_FIGURES: GatedRoutes = url => {
  if (url === WALLETS) return { body: wallets(900_000_000) }
  if (url === NET_WORTH) return { body: netWorth(340_000_000, 35_000_000, 25_000_000) }
  return undefined
}

const NET_WORTH_FAILING: GatedRoutes = url => {
  if (url === WALLETS) return { body: wallets(900_000_000) }
  if (url === NET_WORTH) return { status: 500 }
  return undefined
}

const WALLETS_ONLY_KEPT: GatedRoutes = url => {
  if (url === WALLETS) return { body: wallets(800_000_000) }
  if (url === NET_WORTH) return { body: netWorth(0, 0, 0) }
  return undefined
}

const WALLETS_ONLY_FRESH: GatedRoutes = url => {
  if (url === WALLETS) return { body: wallets(900_000_000) }
  return undefined
}

const NET_WORTH_ONLY_FRESH: GatedRoutes = url => {
  if (url === WALLETS) return { body: wallets(900_000_000) }
  if (url === NET_WORTH) return { body: netWorth(0, 0, 0) }
  return undefined
}

const WALLETS_FAILING: GatedRoutes = url => {
  if (url === WALLETS) return { status: 500 }
  if (url === NET_WORTH) return { body: netWorth(0, 0, 0) }
  return undefined
}

let backend: ReturnType<typeof gatedBackend>
let current: VueWrapper | null = null

async function openPage(): Promise<VueWrapper> {
  current?.unmount()
  forgetKeptMemory()
  forgetPendingReads()
  backend.hold()
  const pinia = createPinia()
  setActivePinia(pinia)
  current = mount(Dashboard, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        LoadingSpinner: { template: '<span data-testid="net-worth-spinner" />' },
        BridgeProgress: true,
        BridgeBalance: true,
        RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' },
      },
    },
  })
  await flushPromises()
  return current
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  const total = wrapper.find('[data-testid="net-worth-total"]')
  return {
    total: total.exists() ? total.text() : null,
    marker: wrapper.find(MARKER).exists(),
    spinner: wrapper.find(`${CARD} ${SPINNER}`).exists(),
  }
}

const KEPT = { total: '1.20 B', marker: true, spinner: false }
const WAITING_FIRST_ANSWER = { total: null, marker: false, spinner: true }

async function visitThenReturn(): Promise<VueWrapper> {
  await openPage()
  await serve(KEPT_FIGURES)
  return openPage()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  localStorage.setItem('jwt_token', 'token-a')
  current = null
  backend = gatedBackend()
  vi.spyOn(console, 'error').mockImplementation(() => undefined)
})

afterEach(() => {
  vi.unstubAllGlobals()
  vi.restoreAllMocks()
})

describe('Dashboard kept figures', () => {
  it('shows the kept net worth of 1.20 B with the marker and no spinner before the answer, then the fresh 1.30 B without the marker', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(KEPT)

    await serve(FRESH_FIGURES)

    expect(shown(wrapper)).toEqual({ total: '1.30 B', marker: false, spinner: false })
  })

  it('shows the net worth failure without the kept figure when the reread fails, and keeps nothing for the next visit', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(KEPT)

    await serve(NET_WORTH_FAILING)

    expect(wrapper.find('[data-testid="dashboard-net-worth-error"]').exists()).toBe(true)
    expect(wrapper.find(CARD).text()).not.toContain('310.00 M')
    expect(shown(wrapper).marker).toBe(false)
    const next = await openPage()
    expect(next.find(`${CARD} ${SPINNER}`).exists()).toBe(true)
    expect(next.find(CARD).text()).not.toContain('310.00 M')
  })

  it('shows the loading indicator and no marker on a first visit', async () => {
    const wrapper = await openPage()

    expect(shown(wrapper)).toEqual(WAITING_FIRST_ANSWER)
  })

  it('shows nothing kept under another session token', async () => {
    const wrapper = await visitThenReturn()
    expect(shown(wrapper)).toEqual(KEPT)
    localStorage.setItem('jwt_token', 'token-b')

    expect(shown(await openPage())).toEqual(WAITING_FIRST_ANSWER)
  })

  it('shows the kept wallets of 800.00 M with the marker before the answer, then the fresh 900.00 M without the marker', async () => {
    await openPage()
    await serve(WALLETS_ONLY_KEPT)
    const wrapper = await openPage()
    expect(shown(wrapper)).toEqual({ total: '800.00 M', marker: true, spinner: false })

    await serve(NET_WORTH_ONLY_FRESH)

    expect(shown(wrapper)).toEqual({ total: '900.00 M', marker: false, spinner: false })
  })

  it('keeps the marker while the net worth is still kept after the wallets answered, and drops it when the net worth answers', async () => {
    await openPage()
    await serve(WALLETS_ONLY_KEPT)
    const wrapper = await openPage()

    await serve(WALLETS_ONLY_FRESH)

    expect(shown(wrapper)).toEqual({ total: '900.00 M', marker: true, spinner: false })

    await serve(NET_WORTH_ONLY_FRESH)

    expect(shown(wrapper)).toEqual({ total: '900.00 M', marker: false, spinner: false })
  })

  it('shows the wallet failure without the kept 800.00 M when the wallets reread fails, and keeps no wallets for the next visit', async () => {
    await openPage()
    await serve(WALLETS_ONLY_KEPT)
    const wrapper = await openPage()
    expect(shown(wrapper)).toEqual({ total: '800.00 M', marker: true, spinner: false })

    await serve(WALLETS_FAILING)

    expect(wrapper.find('[data-testid="dashboard-wallet-error"]').exists()).toBe(true)
    expect(wrapper.find(CARD).text()).not.toContain('800.00 M')
    expect(shown(wrapper).total).toBe('0')
    const next = await openPage()
    expect(next.find(`${CARD} ${SPINNER}`).exists()).toBe(true)
    expect(next.find(CARD).text()).not.toContain('800.00 M')
  })
})
