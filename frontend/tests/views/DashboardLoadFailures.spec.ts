import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import Dashboard from '@/views/Dashboard.vue'

const WALLET_ERROR = 'The wallet could not be loaded'
const ADD_CHARACTER_ERROR = 'The character could not be added'
const WALLET_TOTAL = 1500000.5
const COMPLETE_NET_WORTH = {
  id: 'current',
  characterCount: 2,
  inventoryCharactersSynced: 2,
  inventoryCharactersNeverSynced: 0,
  inventoryValue: 3000,
  inventoryUnpricedTypeCount: 0,
  sellOrdersValue: 500,
  buyOrdersValue: 250,
}

type Answers = { wallets: () => Response | Promise<Response>; redirect?: () => Response | Promise<Response> }

async function mountDashboard(answers: Answers): Promise<VueWrapper> {
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async (url: string) => {
    if (url === '/api/me/wallets') return answers.wallets()
    if (url === '/api/me/net-worth') return new Response(JSON.stringify(COMPLETE_NET_WORTH), { status: 200 })
    if (url === '/auth/eve/redirect' && answers.redirect) return answers.redirect()
    return new Response(JSON.stringify([]), { status: 200 })
  }))
  const wrapper = mount(Dashboard, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, LoadingSpinner: true, BridgeProgress: true, BridgeBalance: true },
    },
  })
  await flushPromises()
  return wrapper
}

function walletsOk(): Response {
  return new Response(JSON.stringify({ totalBalance: WALLET_TOTAL, incomplete: false, wallets: [] }), { status: 200 })
}

function alertTexts(wrapper: VueWrapper): string[] {
  return wrapper.findAll('[role="alert"]').map(alert => alert.text())
}

enableAutoUnmount(afterEach)

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('Dashboard wallet card when the wallet cannot be loaded', () => {
  it('explains the failure with an error banner and offers a Retry that loads the wallet again', async () => {
    let attempts = 0
    const wrapper = await mountDashboard({
      wallets: () => (attempts++ === 0 ? new Response('{}', { status: 500 }) : walletsOk()),
    })

    expect(alertTexts(wrapper).some(text => text.includes(WALLET_ERROR))).toBe(true)

    const retry = wrapper.findAll('[role="alert"] button').find(button => button.text() === 'Retry')
    await retry?.trigger('click')
    await flushPromises()

    expect(alertTexts(wrapper).some(text => text.includes(WALLET_ERROR))).toBe(false)
    expect(wrapper.text()).toContain('1.50 M')
  })

  it('shows the same banner when the wallet request throws', async () => {
    const wrapper = await mountDashboard({ wallets: () => Promise.reject(new TypeError('network down')) })

    expect(alertTexts(wrapper).some(text => text.includes(WALLET_ERROR))).toBe(true)
  })

  it('shows no banner when the wallet loads', async () => {
    const wrapper = await mountDashboard({ wallets: walletsOk })

    expect(alertTexts(wrapper)).toEqual([])
  })
})

describe('Dashboard character addition', () => {
  it('shows an error banner when the SSO redirect cannot be obtained', async () => {
    const wrapper = await mountDashboard({ wallets: walletsOk, redirect: () => Promise.reject(new TypeError('network down')) })

    const addButton = wrapper.findAll('button').find(button => button.text() === en.dashboard.addCharacter)
    await addButton?.trigger('click')
    await flushPromises()

    expect(alertTexts(wrapper).some(text => text.includes(ADD_CHARACTER_ERROR))).toBe(true)
  })
})
