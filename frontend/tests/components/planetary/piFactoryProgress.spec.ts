import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiFactoryProgress from '@/components/planetary/PiFactoryProgress.vue'
import type { FactoryProgress } from '@/stores/planetary'

const FACTORY_TIMER = '[data-testid="pi-factory-timer"]'
const COOLANT_TYPE_ID = 9_832
const NOW = new Date('2026-11-12T10:00:00+00:00')

const RUNNING_PROGRESS: FactoryProgress = {
  finalProductTypeId: COOLANT_TYPE_ID,
  finalProductName: 'Coolant',
  factoryCount: 2,
  stockedFinalProduct: 0,
  maxProducts: 50,
  remainingSeconds: 7_200,
  endsAt: '2026-11-12T12:00:00+00:00',
}

const USED_UP_PROGRESS: FactoryProgress = {
  ...RUNNING_PROGRESS,
  maxProducts: 0,
  remainingSeconds: 0,
  endsAt: '2026-11-12T09:00:00+00:00',
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.useFakeTimers()
  vi.setSystemTime(NOW)
})

afterEach(() => {
  vi.useRealTimers()
})

function mountProgress(progress: FactoryProgress, locale: 'en' | 'fr' = 'en') {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(PiFactoryProgress, { global: { plugins: [i18n] }, props: { progress } })
}

describe('PiFactoryProgress used-up inputs', () => {
  it('shows its own label in English instead of the extractor expired label', () => {
    const wrapper = mountProgress(USED_UP_PROGRESS)

    expect(wrapper.find(FACTORY_TIMER).text()).toBe('Inputs used up')
    expect(wrapper.text()).not.toContain('EXPIRED')
  })

  it('shows its own label in French instead of the extractor expired label', () => {
    const wrapper = mountProgress(USED_UP_PROGRESS, 'fr')

    expect(wrapper.find(FACTORY_TIMER).text()).toBe('Entrées épuisées')
    expect(wrapper.text()).not.toContain('EXPIRÉ')
  })

  it('keeps the countdown while the inputs last', () => {
    const wrapper = mountProgress(RUNNING_PROGRESS)

    expect(wrapper.find(FACTORY_TIMER).text()).toBe('02:00:00')
    expect(wrapper.text()).not.toContain('Inputs used up')
  })
})

describe('PiFactoryProgress stock text', () => {
  it('says in English that the stock is the one on the planet at the last view', () => {
    const wrapper = mountProgress({ ...USED_UP_PROGRESS, stockedFinalProduct: 5 })

    expect(wrapper.text()).toContain('Coolant: 5 on the planet at the last view, 0 left to make')
  })

  it('says in French that the stock is the one on the planet at the last view', () => {
    const wrapper = mountProgress({ ...USED_UP_PROGRESS, stockedFinalProduct: 5 }, 'fr')

    expect(wrapper.text()).toContain('Coolant : 5 sur la planète à la dernière vue, 0 encore fabricables')
  })
})
