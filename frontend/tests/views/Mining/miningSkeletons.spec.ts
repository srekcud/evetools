import { enableAutoUnmount, flushPromises, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import MiningSiteHistory from '@/components/mining-site/MiningSiteHistory.vue'
import MiningOperationJoin from '@/views/MiningOperation/MiningOperationJoin.vue'
import { SITES_PATH, i18nFor, siteOf } from '../MiningSite/miningSiteFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ params: { token: 'invitation-token' }, query: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const ROW = '[data-testid="skeleton-row"]'
const CARD = '[data-testid="skeleton-card"]'
const DEFAULT_ROWS = 6
const KNOWN_SITE_COUNT = 3
const SITE_IDS = [
  '0198f1e0-7c1a-7a52-9d3e-5b6a1c2d3e71',
  '0198f1e0-7c1a-7a52-9d3e-5b6a1c2d3e72',
  '0198f1e0-7c1a-7a52-9d3e-5b6a1c2d3e73',
]

function neverAnswer(): void {
  vi.mocked(apiRequest).mockImplementation(() => new Promise(() => undefined))
}

function mountHistory() {
  const i18n = i18nFor('en')
  const wrapper = mount(MiningSiteHistory, {
    global: { plugins: [i18n], stubs: { teleport: true, RouterLink: RouterLinkStub } },
  })
  return { wrapper, t: i18n.global.t }
}

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  sessionStorage.clear()
  localStorage.setItem('jwt_token', 'session-token')
})

afterEach(() => {
  localStorage.clear()
})

describe('mining site history while loading', () => {
  it('shows six rows with the real column headers and no spinner when no count is known', () => {
    neverAnswer()

    const { wrapper, t } = mountHistory()

    expect(wrapper.find('[role="status"]').text()).toContain('Loading...')
    expect(wrapper.findAll(ROW)).toHaveLength(DEFAULT_ROWS)
    expect(wrapper.find('th').text()).toBe(t('miningSite.history.columns.label'))
    expect(wrapper.find('.animate-spin').exists()).toBe(false)
  })

  it('draws as many rows as the last answer held after a first load', async () => {
    vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
      if (endpoint === SITES_PATH) return SITE_IDS.map(id => siteOf({ id, label: `Belt ${id.slice(-2)}` })) as never
      throw new Error(`Unexpected request ${endpoint}`)
    })
    const first = mountHistory()
    await flushPromises()
    expect(first.wrapper.findAll(ROW)).toHaveLength(0)
    first.wrapper.unmount()

    neverAnswer()
    const second = mountHistory()

    expect(second.wrapper.findAll(ROW)).toHaveLength(KNOWN_SITE_COUNT)
  })
})

describe('mining operation invitation while loading', () => {
  it('reserves a card in a status region instead of a spinner', () => {
    neverAnswer()

    const wrapper = mount(MiningOperationJoin, {
      global: {
        plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
        stubs: { MainLayout: { template: '<div><slot /></div>' }, 'router-link': { template: '<a><slot /></a>' } },
      },
    })

    expect(wrapper.findAll(CARD)).toHaveLength(1)
    expect(wrapper.get('[role="status"]').text()).toBe('Loading...')
    expect(wrapper.find('.animate-spin').exists()).toBe(false)
  })
})
