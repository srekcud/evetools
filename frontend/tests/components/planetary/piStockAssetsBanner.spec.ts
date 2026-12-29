import { enableAutoUnmount, mount, RouterLinkStub } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiStockBanner from '@/components/planetary/PiStockBanner.vue'
import { usePlanetaryStockStore, type PlanetaryStock } from '@/stores/planetaryStock'
import { PLASMA_ROW, stockOf } from '../../planetaryStockFixtures'

const ASSETS_BANNER = '[data-testid="stock-banner-assets"]'
const NO_HOME = '[data-testid="stock-banner-no-home"]'
const STALE_AFTER_HOURS = 48

type AssetsReadState = PlanetaryStock['assetsReadState']

function mountBanner(locale: 'en' | 'fr', stock: PlanetaryStock) {
  setActivePinia(createPinia())
  usePlanetaryStockStore().stock = stock
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(PiStockBanner, { global: { plugins: [i18n], stubs: { RouterLink: RouterLinkStub } } })

  return { wrapper, t: i18n.global.t as (key: string, params?: Record<string, unknown>) => string }
}

function stockRead(assetsReadState: AssetsReadState, overrides: Partial<PlanetaryStock> = {}): PlanetaryStock {
  return stockOf([PLASMA_ROW], { assetsReadState, assetsStaleAfterHours: STALE_AFTER_HOURS, ...overrides })
}

enableAutoUnmount(afterEach)

describe('PiStockBanner assets notice', () => {
  it.each([['en'], ['fr']] as const)('names that the assets were never synchronised (%s)', locale => {
    const { wrapper, t } = mountBanner(locale, stockRead('never_synced'))

    expect(wrapper.get(ASSETS_BANNER).text()).toContain(t('pi.stock.banner.assetsNeverSynced'))
  })

  it.each([['en'], ['fr']] as const)('names the age threshold when the last sync is stale (%s)', locale => {
    const { wrapper, t } = mountBanner(locale, stockRead('stale'))

    const banner = wrapper.get(ASSETS_BANNER)
    expect(banner.text()).toContain(t('pi.stock.banner.assetsStale', { hours: STALE_AFTER_HOURS }))
    expect(banner.text()).toContain(String(STALE_AFTER_HOURS))
  })

  it.each([['never_synced'], ['stale']] as const)('links to the assets refresh when the state is %s', state => {
    const { wrapper, t } = mountBanner('en', stockRead(state))

    const link = wrapper.get(ASSETS_BANNER).getComponent(RouterLinkStub)
    expect(link.props('to')).toEqual({ name: 'assets' })
    expect(link.text()).toBe(t('pi.stock.banner.assetsRefresh'))
  })

  it('shows no assets notice when the state is ok', () => {
    const { wrapper } = mountBanner('en', stockRead('ok'))

    expect(wrapper.find(ASSETS_BANNER).exists()).toBe(false)
  })

  it('keeps the other notices when the assets notice is shown', () => {
    const { wrapper } = mountBanner('en', stockRead('stale', { homeLocationId: null, homeLocationName: null, complete: false }))

    expect(wrapper.find(ASSETS_BANNER).exists()).toBe(true)
    expect(wrapper.find(NO_HOME).exists()).toBe(true)
  })
})
