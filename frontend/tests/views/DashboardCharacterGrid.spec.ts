import { enableAutoUnmount, flushPromises, mount, type DOMWrapper, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import Dashboard from '@/views/Dashboard.vue'
import { useAuthStore } from '@/stores/auth'
import type { User } from '@/types'
import { INVALID_TOKEN, todoUser } from '../composables/todoSources'

const ILYRA_ID = '00000000-0000-4000-8000-000000230001'
const DORAN_ID = '00000000-0000-4000-8000-000000230002'

interface WalletAnswer {
  totalBalance: number
  incomplete: boolean
  wallets: { characterId: string; characterName: string; isMain: boolean; balance: number | null }[]
}

const COMPLETE_WALLETS: WalletAnswer = {
  totalBalance: 2_480_000.25,
  incomplete: false,
  wallets: [
    { characterId: ILYRA_ID, characterName: 'Ilyra Castell', isMain: true, balance: 1_980_000.25 },
    { characterId: DORAN_ID, characterName: 'Doran Vex', isMain: false, balance: 500_000 },
  ],
}

const PARTIAL_WALLETS: WalletAnswer = {
  totalBalance: 1_500_000.5,
  incomplete: true,
  wallets: [
    { characterId: ILYRA_ID, characterName: 'Ilyra Castell', isMain: true, balance: 1_500_000.5 },
    { characterId: DORAN_ID, characterName: 'Doran Vex', isMain: false, balance: null },
  ],
}

const NO_BALANCE_READ_WALLETS: WalletAnswer = {
  totalBalance: 0,
  incomplete: true,
  wallets: [
    { characterId: ILYRA_ID, characterName: 'Ilyra Castell', isMain: true, balance: null },
    { characterId: DORAN_ID, characterName: 'Doran Vex', isMain: false, balance: null },
  ],
}

type WalletsAnswer = () => Response | Promise<Response>

function walletsOf(answer: WalletAnswer): WalletsAnswer {
  return () => new Response(JSON.stringify(answer), { status: 200 })
}

interface MountOptions {
  user?: User
  wallets?: WalletsAnswer
  redirect?: () => Response | Promise<Response>
  locale?: 'en' | 'fr'
}

async function mountDashboard(options: MountOptions = {}): Promise<VueWrapper> {
  const pinia = createPinia()
  setActivePinia(pinia)
  useAuthStore().user = options.user ?? todoUser()
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url === '/api/me/wallets') return (options.wallets ?? walletsOf(COMPLETE_WALLETS))()
    if (url === '/auth/eve/redirect' && options.redirect) return options.redirect()
    return new Response(JSON.stringify([]), { status: 200 })
  }))
  const wrapper = mount(Dashboard, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: options.locale ?? 'en', messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, BridgeProgress: true, BridgeBalance: true },
    },
  })
  await flushPromises()
  return wrapper
}

function rowOf(wrapper: VueWrapper, characterId: string): DOMWrapper<Element> {
  const row = wrapper.find(`[data-testid="character-grid-row"][data-character-id="${characterId}"]`)
  expect(row.exists()).toBe(true)
  return row
}

function textOf(node: DOMWrapper<Element>): string {
  return node.text().replace(/\s+/g, ' ')
}

function totalText(wrapper: VueWrapper): string {
  const total = wrapper.find('[data-testid="character-grid-total"]')
  expect(total.exists()).toBe(true)
  return textOf(total)
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
  sessionStorage.clear()
})

describe('Dashboard character grid', () => {
  it('replaces the KPI cards and the character cards with one grid row per character, main first', async () => {
    const wrapper = await mountDashboard({ user: todoUser() })

    const rows = wrapper.findAll('[data-testid="character-grid-row"]')
    expect(rows.map(row => row.attributes('data-character-id'))).toEqual([ILYRA_ID, DORAN_ID])
    expect(wrapper.text()).not.toContain(en.dashboard.kpi.linkedAccounts)
    expect(wrapper.text()).not.toContain(en.dashboard.kpi.iskTotal)
    expect(textOf(rows[0])).toContain('Ilyra Castell')
    expect(textOf(rows[0])).toContain('Main')
    expect(textOf(rows[0])).toContain('Castell Extraction')
    expect(textOf(rows[1])).not.toContain('Main')
  })

  it('puts the main character first even when the account lists it second', async () => {
    const user = todoUser()
    user.characters = [...user.characters].reverse()

    const wrapper = await mountDashboard({ user })

    const ids = wrapper.findAll('[data-testid="character-grid-row"]').map(row => row.attributes('data-character-id'))
    expect(ids).toEqual([ILYRA_ID, DORAN_ID])
  })

  it('shows a hexagonal portrait from the image server with an empty alt', async () => {
    const wrapper = await mountDashboard()

    const portrait = rowOf(wrapper, ILYRA_ID).find('img')
    expect(portrait.classes()).toContain('hud-hex')
    expect(portrait.attributes('alt')).toBe('')
    expect(portrait.attributes('src')).toBe('https://images.evetech.net/characters/2112000001/portrait?size=64')
  })

  it('shows the known balance of each character and the total in the footer', async () => {
    const wrapper = await mountDashboard()

    expect(textOf(rowOf(wrapper, ILYRA_ID))).toContain('1.98 M')
    expect(textOf(rowOf(wrapper, DORAN_ID))).toContain('500.00 K')
    expect(totalText(wrapper)).toContain('2.48 M')
    expect(totalText(wrapper)).not.toContain('Partial total')
  })

  it('shows an unknown balance with its reason, and the partial total in the footer', async () => {
    const user = todoUser({ doran: INVALID_TOKEN })
    const wrapper = await mountDashboard({ user, wallets: walletsOf(PARTIAL_WALLETS) })

    const doran = rowOf(wrapper, DORAN_ID)
    expect(textOf(doran)).toContain('Unknown value: token expired: re-authorise to read the balance')
    expect(totalText(wrapper)).toContain('1.50 M')
    expect(totalText(wrapper)).toContain('Partial total: 1 unknown balance')
  })

  it('explains an unknown balance of a character whose token is valid', async () => {
    const wrapper = await mountDashboard({ wallets: walletsOf(PARTIAL_WALLETS) })

    expect(textOf(rowOf(wrapper, DORAN_ID))).toContain('Unknown value: ESI did not return this balance')
  })

  it('shows an unknown total instead of 0 when no balance could be read', async () => {
    const wrapper = await mountDashboard({ wallets: walletsOf(NO_BALANCE_READ_WALLETS) })

    expect(totalText(wrapper)).toContain('Unknown value: no balance could be read')
    expect(totalText(wrapper)).not.toMatch(/\b0(\.00)?\b/)
  })

  it('shows every balance and the total as unknown when the wallet cannot be loaded', async () => {
    const wrapper = await mountDashboard({ wallets: () => new Response('{}', { status: 500 }) })

    expect(textOf(rowOf(wrapper, ILYRA_ID))).toContain('Unknown value: wallet could not be loaded')
    expect(totalText(wrapper)).toContain('Unknown value: wallet could not be loaded')
  })

  it('names the token state in words and offers Re-authorise only on an expired token', async () => {
    const wrapper = await mountDashboard({ user: todoUser({ doran: INVALID_TOKEN }) })

    expect(textOf(rowOf(wrapper, ILYRA_ID))).toContain('Valid')
    expect(rowOf(wrapper, ILYRA_ID).find('[data-testid="character-reauthorize"]').exists()).toBe(false)
    expect(textOf(rowOf(wrapper, DORAN_ID))).toContain('Expired')
    const button = rowOf(wrapper, DORAN_ID).find('[data-testid="character-reauthorize"]')
    expect(button.text()).toBe('Re-authorise')
    expect(button.attributes('aria-label')).toBe('Re-authorise Doran Vex')
  })

  it('starts the SSO re-authorisation of the row character', async () => {
    const wrapper = await mountDashboard({
      user: todoUser({ doran: INVALID_TOKEN }),
      redirect: () => new Response(JSON.stringify({ redirect_url: '#sso', state: 'state-1' }), { status: 200 }),
    })

    await rowOf(wrapper, DORAN_ID).find('[data-testid="character-reauthorize"]').trigger('click')
    await flushPromises()

    expect(sessionStorage.getItem('eve_oauth_action')).toBe('reauthorize')
    expect(sessionStorage.getItem('eve_oauth_character_id')).toBe(DORAN_ID)
    expect(sessionStorage.getItem('eve_oauth_state')).toBe('state-1')
  })

  it('announces a failed re-authorisation with an alert', async () => {
    const wrapper = await mountDashboard({
      user: todoUser({ doran: INVALID_TOKEN }),
      redirect: () => Promise.reject(new TypeError('network down')),
    })

    await rowOf(wrapper, DORAN_ID).find('[data-testid="character-reauthorize"]').trigger('click')
    await flushPromises()

    const alerts = wrapper.findAll('[role="alert"]').map(alert => alert.text())
    expect(alerts.some(text => text.includes(en.dashboard.reauthorizeError))).toBe(true)
  })

  it('shows the data freshness of the row, with an unknown date when none was recorded', async () => {
    const user = todoUser()
    user.characters[0].lastSyncAt = null

    const wrapper = await mountDashboard({ user })

    const ilyra = rowOf(wrapper, ILYRA_ID).find('[data-testid="data-freshness"]')
    expect(ilyra.text()).toContain('Character data')
    expect(ilyra.text()).toContain('unknown date')
    expect(rowOf(wrapper, DORAN_ID).find('[data-testid="data-freshness"]').text()).not.toContain('unknown date')
  })

  it('says so, without an alert, when no character is linked', async () => {
    const user = todoUser()
    user.characters = []

    const wrapper = await mountDashboard({ user })

    expect(wrapper.findAll('[data-testid="character-grid-row"]')).toHaveLength(0)
    expect(wrapper.text()).toContain('No characters linked yet')
    expect(wrapper.findAll('[role="alert"]')).toHaveLength(0)
  })

  it('names the table for screen readers and keeps the French labels', async () => {
    const wrapper = await mountDashboard({ locale: 'fr', user: todoUser({ doran: INVALID_TOKEN }) })

    expect(wrapper.find('table caption').text()).toBe(fr.dashboard.characterGrid.caption)
    expect(wrapper.find('[data-testid="character-reauthorize"]').text()).toBe(fr.dashboard.characterGrid.reauthorize)
  })
})
