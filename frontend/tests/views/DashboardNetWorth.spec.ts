import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Dashboard from '@/views/Dashboard.vue'

const EM_DASH = '—'
const LINE_KEYS = ['wallets', 'inventory', 'sell-orders', 'buy-orders'] as const

type Answer = () => Response | Promise<Response>
type Answers = { wallets?: Answer; netWorth?: Answer }

function walletsAnswer(overrides: Record<string, unknown> = {}): Answer {
  return () => new Response(JSON.stringify({ id: 'current', totalBalance: 1000, incomplete: false, wallets: [], ...overrides }), { status: 200 })
}

function netWorthAnswer(overrides: Record<string, unknown> = {}): Answer {
  return () => new Response(JSON.stringify({
    id: 'current',
    characterCount: 2,
    inventoryCharactersSynced: 2,
    inventoryCharactersNeverSynced: 0,
    inventoryValue: 3000,
    inventoryUnpricedTypeCount: 0,
    sellOrdersValue: 500,
    buyOrdersValue: 250,
    ...overrides,
  }), { status: 200 })
}

async function mountDashboard(answers: Answers = {}): Promise<VueWrapper> {
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url === '/api/me/wallets') return (answers.wallets ?? walletsAnswer())()
    if (url === '/api/me/net-worth') return (answers.netWorth ?? netWorthAnswer())()
    return new Response(JSON.stringify([]), { status: 200 })
  }))
  const wrapper = mount(Dashboard, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: {
        MainLayout: { template: '<div><slot /></div>' },
        LoadingSpinner: true,
        BridgeProgress: true,
        BridgeBalance: true,
        RouterLink: { props: ['to'], template: '<a :href="to"><slot /></a>' },
      },
    },
  })
  await flushPromises()
  return wrapper
}

function textOf(wrapper: VueWrapper, testId: string): string {
  const element = wrapper.find(`[data-testid="${testId}"]`)
  return element.exists() ? element.text().replace(/\s+/g, ' ') : ''
}

function partialMessages(wrapper: VueWrapper): string {
  return wrapper.findAll('[data-testid="net-worth-partial"]').map(message => message.text()).join(' ').replace(/\s+/g, ' ')
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('Dashboard net worth card', () => {
  it('replaces the wallet card and keeps the characters card', async () => {
    const wrapper = await mountDashboard()

    expect(wrapper.find('[data-testid="net-worth-card"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="dashboard-wallet-card"]').exists()).toBe(false)
    expect(wrapper.text()).not.toContain(en.dashboard.kpi.iskTotal)
    expect(wrapper.text()).toContain(en.dashboard.kpi.characters)
    expect(wrapper.text()).toContain(en.dashboard.kpi.linkedAccounts)
  })

  it('lists the wallets, inventory, sell orders and buy orders lines in that order with their amounts', async () => {
    const wrapper = await mountDashboard()

    const lineIds = wrapper.findAll('[data-testid^="net-worth-line-"]').map(line => line.attributes('data-testid'))
    expect(lineIds).toEqual(LINE_KEYS.map(key => `net-worth-line-${key}`))
    expect(textOf(wrapper, 'net-worth-line-wallets')).toContain('1.00 K')
    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain('3.00 K')
    expect(textOf(wrapper, 'net-worth-line-sell-orders')).toContain('500')
    expect(textOf(wrapper, 'net-worth-line-buy-orders')).toContain('250')
  })

  it('shows a complete total that is the sum of the four lines', async () => {
    const wrapper = await mountDashboard()

    expect(textOf(wrapper, 'net-worth-total')).toContain('4.75 K')
    expect(wrapper.find('[data-testid="net-worth-partial"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="net-worth-bar"]').exists()).toBe(true)
  })

  it('flags an inventory never synced for 2 characters, shows 0/2 with a sync link to the assets and leaves it out of the total', async () => {
    const wrapper = await mountDashboard({
      netWorth: netWorthAnswer({ characterCount: 2, inventoryCharactersSynced: 0, inventoryCharactersNeverSynced: 2, inventoryValue: 0 }),
    })

    expect(partialMessages(wrapper)).toContain('Partial total: inventory never synced for 2 characters')
    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain('0/2')
    expect(wrapper.find('[data-testid="net-worth-inventory-sync-link"]').attributes('href')).toBe('/assets')
    expect(textOf(wrapper, 'net-worth-total')).toContain('1.75 K')
  })

  it('counts the inventory of the synced characters while 2 of 3 characters were never synced', async () => {
    const wrapper = await mountDashboard({
      netWorth: netWorthAnswer({ characterCount: 3, inventoryCharactersSynced: 1, inventoryCharactersNeverSynced: 2, inventoryValue: 3000 }),
    })

    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain('1/3')
    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain('3.00 K')
    expect(partialMessages(wrapper)).toContain('inventory never synced for 2 characters')
    expect(textOf(wrapper, 'net-worth-total')).toContain('4.75 K')
  })

  it('does not show the sync link when every character inventory is synced', async () => {
    const wrapper = await mountDashboard()

    expect(wrapper.find('[data-testid="net-worth-inventory-sync-link"]').exists()).toBe(false)
  })

  it('reports the types without a Jita sell price, excludes them from the amount and makes the total partial', async () => {
    const wrapper = await mountDashboard({ netWorth: netWorthAnswer({ inventoryUnpricedTypeCount: 2 }) })

    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain('2 types without a Jita sell price')
    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain('3.00 K')
    expect(wrapper.find('[data-testid="net-worth-partial"]').exists()).toBe(true)
    expect(textOf(wrapper, 'net-worth-total')).toContain('4.75 K')
  })

  it('shows the inventory and both order lines as unknown and a banner when the net worth cannot be loaded', async () => {
    const wrapper = await mountDashboard({ netWorth: () => new Response('{}', { status: 500 }) })

    for (const key of ['inventory', 'sell-orders', 'buy-orders']) {
      expect(textOf(wrapper, `net-worth-line-${key}`)).toContain(EM_DASH)
    }
    expect(textOf(wrapper, 'net-worth-line-wallets')).toContain('1.00 K')
    expect(textOf(wrapper, 'net-worth-total')).toContain('1.00 K')
    expect(wrapper.find('[data-testid="dashboard-net-worth-error"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="dashboard-wallet-error"]').exists()).toBe(false)
  })

  it('shows the same banner when the net worth request throws', async () => {
    const wrapper = await mountDashboard({ netWorth: () => Promise.reject(new TypeError('network down')) })

    expect(wrapper.find('[data-testid="dashboard-net-worth-error"]').exists()).toBe(true)
    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain(EM_DASH)
  })

  it('loads the net worth again when Retry is clicked', async () => {
    let attempts = 0
    const wrapper = await mountDashboard({
      netWorth: () => (attempts++ === 0 ? new Response('{}', { status: 500 }) : netWorthAnswer()()),
    })

    const retry = wrapper.findAll('[data-testid="dashboard-net-worth-error"] button').find(button => button.text() === 'Retry')
    await retry?.trigger('click')
    await flushPromises()

    expect(wrapper.find('[data-testid="dashboard-net-worth-error"]').exists()).toBe(false)
    expect(textOf(wrapper, 'net-worth-line-inventory')).toContain('3.00 K')
    expect(textOf(wrapper, 'net-worth-total')).toContain('4.75 K')
  })

  it('shows the wallets line as unknown and totals the three other lines when the wallets cannot be loaded', async () => {
    const wrapper = await mountDashboard({ wallets: () => new Response('{}', { status: 500 }) })

    expect(textOf(wrapper, 'net-worth-line-wallets')).toContain(EM_DASH)
    expect(wrapper.find('[data-testid="dashboard-wallet-error"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="dashboard-net-worth-error"]').exists()).toBe(false)
    expect(textOf(wrapper, 'net-worth-total')).toContain('3.75 K')
  })

  it('keeps the unknown balance message and counts the known wallet balance in the total', async () => {
    const wrapper = await mountDashboard({
      wallets: walletsAnswer({
        totalBalance: 2_000_000.5,
        incomplete: true,
        wallets: [
          { characterId: '00000000-0000-4000-8000-000001702001', characterName: 'Ilyra Castell', isMain: true, balance: 2_000_000.5 },
          { characterId: '00000000-0000-4000-8000-000001702002', characterName: 'Doran Vex', isMain: false, balance: null },
        ],
      }),
      netWorth: netWorthAnswer({ inventoryValue: 300_000, sellOrdersValue: 40_000, buyOrdersValue: 20_000 }),
    })

    expect(partialMessages(wrapper)).toContain('Partial total: 1 unknown balance')
    expect(textOf(wrapper, 'net-worth-line-wallets')).toContain('2.00 M')
    expect(textOf(wrapper, 'net-worth-total')).toContain('2.36 M')
  })
})
