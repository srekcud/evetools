import { mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PivotAdvisorTab from '@/components/industry/PivotAdvisorTab.vue'
import { useScannerStore } from '@/stores/industry/scanner'
import type { PivotAnalysisResult } from '@/stores/industry/types'

const SOURCE_PRODUCT_TYPE_ID = 11379
const STALE_AFTER_HOURS = 48
const BANNER = '[data-testid="pivot-assets-banner"]'

type AssetsReadState = 'ok' | 'stale' | 'never_synced' | null

function pivotResultWith(assetsReadState: AssetsReadState): PivotAnalysisResult {
  return {
    typeId: SOURCE_PRODUCT_TYPE_ID,
    sourceProduct: {
      typeId: SOURCE_PRODUCT_TYPE_ID,
      typeName: 'Source Ship',
      groupName: 'Destroyer',
      marginPercent: 12.5,
      sellPrice: 4000,
      dailyVolume: 25,
      keyComponents: [],
    },
    matrix: [],
    candidates: [],
    matrixProductIds: [SOURCE_PRODUCT_TYPE_ID],
    assetsReadState,
    assetsStaleAfterHours: STALE_AFTER_HOURS,
  } as unknown as PivotAnalysisResult
}

function mountPivotAdvisorShowing(locale: 'en' | 'fr', assetsReadState: AssetsReadState) {
  useScannerStore().pivotResult = pivotResultWith(assetsReadState)
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper: VueWrapper = mount(PivotAdvisorTab, {
    global: { plugins: [i18n], stubs: { ProductSearch: true, RouterLink: RouterLinkStub } },
  })
  return { wrapper, t: i18n.global.t }
}

beforeEach(() => {
  setActivePinia(createPinia())
})

describe('PivotAdvisorTab assets banner', () => {
  it.each([['en'], ['fr']] as const)('names that the assets were never synchronised (%s)', locale => {
    const { wrapper, t } = mountPivotAdvisorShowing(locale, 'never_synced')

    expect(wrapper.get(BANNER).text()).toContain(t('industry.scanner.pivotAdvisor.assetsBanner.neverSynced'))
  })

  it.each([['en'], ['fr']] as const)('names the age threshold when the last sync is stale (%s)', locale => {
    const { wrapper, t } = mountPivotAdvisorShowing(locale, 'stale')

    const banner = wrapper.get(BANNER)
    expect(banner.text()).toContain(t('industry.scanner.pivotAdvisor.assetsBanner.stale', { hours: STALE_AFTER_HOURS }))
    expect(banner.text()).toContain(String(STALE_AFTER_HOURS))
  })

  it.each([['never_synced'], ['stale']] as const)('links to the assets refresh when the state is %s', state => {
    const { wrapper, t } = mountPivotAdvisorShowing('en', state)

    const link = wrapper.getComponent(RouterLinkStub)
    expect(link.props('to')).toEqual({ name: 'assets' })
    expect(link.text()).toBe(t('industry.scanner.pivotAdvisor.assetsBanner.refresh'))
  })

  it.each([['ok'], [null]] as const)('shows no banner when the state is %s and keeps the figures', state => {
    const { wrapper } = mountPivotAdvisorShowing('en', state)

    expect(wrapper.find(BANNER).exists()).toBe(false)
    expect(wrapper.text()).toContain('Source Ship')
    expect(wrapper.text()).toContain('+12.5%')
  })
})
