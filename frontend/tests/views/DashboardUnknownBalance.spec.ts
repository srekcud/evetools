import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import Dashboard from '@/views/Dashboard.vue'

const KNOWN_BALANCE = 1500000.5

const walletsWithOneUnknownBalance = {
  '@context': '/api/contexts/Wallet',
  '@id': '/api/me/wallets',
  '@type': 'Wallet',
  id: 'current',
  totalBalance: KNOWN_BALANCE,
  incomplete: true,
  wallets: [
    { characterId: '00000000-0000-4000-8000-000000231001', characterName: 'Ilyra Castell', isMain: true, balance: KNOWN_BALANCE },
    { characterId: '00000000-0000-4000-8000-000000231002', characterName: 'Doran Vex', isMain: false, balance: null },
  ],
}

const knownPlanetaryStats = {
  totalColonies: 2,
  totalExtractors: 5,
  activeExtractors: 5,
  expiringExtractors: 0,
  expiredExtractors: 0,
  totalFactories: 9,
  estimatedDailyIsk: 2_150_000,
  nearestExpiry: '2026-10-29T15:00:00+00:00',
}

let walletsAnswer: unknown = walletsWithOneUnknownBalance

async function mountDashboard() {
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url === '/api/planetary/stats') return new Response(JSON.stringify(knownPlanetaryStats), { status: 200 })
    if (url === '/api/market/alerts') return new Response(JSON.stringify([]), { status: 200 })
    if (url === '/api/me/bridge/acknowledgements') return new Response(JSON.stringify([]), { status: 200 })
    return new Response(JSON.stringify(walletsAnswer), { status: 200 })
  }))
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(Dashboard, {
    global: {
      plugins: [pinia, i18n],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

describe('Dashboard wallet total with an unknown balance', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
    walletsAnswer = walletsWithOneUnknownBalance
  })

  it('shows an unknown total as the UnknownValue marker, never as a dash', async () => {
    walletsAnswer = { ...walletsWithOneUnknownBalance, totalBalance: null, wallets: [{ ...walletsWithOneUnknownBalance.wallets[0], balance: null }, walletsWithOneUnknownBalance.wallets[1]] }
    const wrapper = await mountDashboard()
    const total = wrapper.findAll('p').find(paragraph => paragraph.classes().includes('text-4xl') && paragraph.classes().includes('text-amber-400'))

    expect({
      marker: total?.find('[aria-hidden="true"]').text(),
      dash: total?.text().includes('—'),
      reader: total?.text().includes(en.common.unknownValue),
    }).toEqual({ marker: '?', dash: false, reader: true })
  })

  it('shows the partial total line counting the one unknown balance', async () => {
    const wrapper = await mountDashboard()

    const text = wrapper.text().replace(/\s+/g, ' ')

    expect(text).toContain('Partial total: 1 unknown balance')
    expect(text).toContain('1.50 M')
  })
})
