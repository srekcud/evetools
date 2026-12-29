import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import IndustrySlotsSection from '@/components/industry/IndustrySlotsSection.vue'
import { apiRequest } from '@/services/api'
import { slotTrackerWithoutCharacters } from '../../industrySlotsFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const BANNER = '[data-testid="slots-assets-banner"]'
const STALE_AFTER_HOURS = 48

type AssetsReadState = 'ok' | 'stale' | 'never_synced' | null

const TIMELINE_JOB = {
  jobId: 7_540_001,
  characterName: 'Ilyra Castell',
  productTypeId: 587,
  productTypeName: 'Rifter',
  activityType: 'manufacturing',
  runs: 5,
  timeLeftSeconds: 3_600,
  endDate: '2026-11-16T12:00:00+00:00',
  project: null,
}

const CHARACTER = {
  characterId: 2_150_001,
  characterName: 'Ilyra Castell',
  isMain: true,
  slots: {
    manufacturing: { used: 1, max: 10 },
    reaction: { used: 0, max: 5 },
    science: { used: 0, max: 8 },
  },
  skillsUnknown: false,
  jobsStale: false,
  jobs: [],
  freeSlots: [],
}

enableAutoUnmount(afterEach)

async function mountSlotsSectionWith(locale: 'en' | 'fr', assetsReadState: AssetsReadState): Promise<{ wrapper: VueWrapper; t: (key: string, params?: Record<string, unknown>) => string }> {
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/industry/slots') {
      return Promise.resolve({
        ...slotTrackerWithoutCharacters([TIMELINE_JOB]),
        characters: [CHARACTER],
        assetsReadState,
        assetsStaleAfterHours: STALE_AFTER_HOURS,
      })
    }
    return new Promise(() => {})
  })
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(IndustrySlotsSection, { global: { plugins: [i18n], stubs: { RouterLink: RouterLinkStub } } })
  await flushPromises()
  return { wrapper, t: i18n.global.t as (key: string, params?: Record<string, unknown>) => string }
}

describe('IndustrySlotsSection assets banner', () => {
  it.each([['en'], ['fr']] as const)('names that the assets were never synchronised (%s)', async locale => {
    const { wrapper, t } = await mountSlotsSectionWith(locale, 'never_synced')

    expect(wrapper.get(BANNER).text()).toContain(t('industry.slots.assetsBanner.neverSynced'))
  })

  it.each([['en'], ['fr']] as const)('names the age threshold when the last sync is stale (%s)', async locale => {
    const { wrapper, t } = await mountSlotsSectionWith(locale, 'stale')

    const banner = wrapper.get(BANNER)
    expect(banner.text()).toContain(t('industry.slots.assetsBanner.stale', { hours: STALE_AFTER_HOURS }))
    expect(banner.text()).toContain(String(STALE_AFTER_HOURS))
  })

  it.each([['never_synced'], ['stale']] as const)('links to the assets refresh when the state is %s', async state => {
    const { wrapper, t } = await mountSlotsSectionWith('en', state)

    const link = wrapper.get(BANNER).getComponent(RouterLinkStub)
    expect(link.props('to')).toEqual({ name: 'assets' })
    expect(link.text()).toBe(t('industry.slots.assetsBanner.refresh'))
  })

  it.each([['ok'], [null]] as const)('shows no banner when the state is %s and keeps the figures', async state => {
    const { wrapper } = await mountSlotsSectionWith('en', state)

    expect(wrapper.find(BANNER).exists()).toBe(false)
    expect(wrapper.text()).toContain('Ilyra Castell')
  })
})
