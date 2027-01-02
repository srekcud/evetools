import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import IntelCompanionBar from '@/components/intel/IntelCompanionBar.vue'
import IntelCompanionThreat from '@/components/intel/IntelCompanionThreat.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { K7_MDS, MJ_5F9 } from '../../intel/chatLogFixtures'
import { NOW_MS, SECOND_MS, MINUTE_MS, reportOf } from '../../intel/intelFixtures'

const CLEARED_HALF_MINUTE_AGO = reportOf(K7_MDS, 30 * SECOND_MS, { status: 'clear' })

function i18nOf(locale: 'en' | 'fr') {
  return createI18n({ legacy: false, locale, messages: { en, fr } })
}

describe('intel companion clear mention', () => {
  it('names the cleared system and its age next to the next threat', () => {
    const wrapper = mount(IntelCompanionThreat, {
      props: { threat: { report: reportOf(MJ_5F9, 4 * MINUTE_MS), jumps: 3 }, clearedThreat: CLEARED_HALF_MINUTE_AGO, nowMs: NOW_MS, feedback: null },
      global: { plugins: [i18nOf('fr')] },
    })

    expect(wrapper.get('[data-testid="intel-companion-threat"]').text()).toContain('K7-MDS clr il y a 0:30')
  })

  it('names the cleared system in the no-threat state of the card and of the bar', () => {
    const card = mount(IntelCompanionThreat, {
      props: { threat: null, clearedThreat: CLEARED_HALF_MINUTE_AGO, nowMs: NOW_MS, feedback: null },
      global: { plugins: [i18nOf('en')] },
    })
    const bar = mount(IntelCompanionBar, {
      props: { size: 'bar', systemName: 'AM-4GT', security: null, threat: null, clearedThreat: CLEARED_HALF_MINUTE_AGO, nowMs: NOW_MS, readerStatus: 'live', soundThresholdJumps: 5 },
      global: { plugins: [i18nOf('en')] },
    })

    expect(card.get('[data-testid="intel-companion-no-threat"]').text()).toContain('K7-MDS clr 0:30 ago')
    expect(bar.text()).toContain('K7-MDS clr 0:30 ago')
  })

  it('shows nothing about a clear when none moved the threat', () => {
    const wrapper = mount(IntelCompanionThreat, {
      props: { threat: null, nowMs: NOW_MS, feedback: null },
      global: { plugins: [i18nOf('en')] },
    })

    expect(wrapper.find('[data-testid="intel-companion-cleared"]').exists()).toBe(false)
  })
})
