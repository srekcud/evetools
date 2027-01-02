import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelCompanionBar from '@/components/intel/IntelCompanionBar.vue'
import IntelCompanionThreat from '@/components/intel/IntelCompanionThreat.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { K7_MDS } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, SECOND_MS, reportOf } from '../../intel/intelFixtures'

enableAutoUnmount(afterEach)

const i18nPlugin = () => createI18n({ legacy: false, locale: 'en', messages: { en, fr } })

function threatOfAge(ageMs: number) {
  return { report: reportOf(K7_MDS, ageMs, { hostileCount: 3 }), jumps: 2 }
}

function bannerOf(ageMs: number) {
  return mount(IntelCompanionThreat, {
    props: { threat: threatOfAge(ageMs), nowMs: NOW_MS, feedback: null },
    global: { plugins: [i18nPlugin()] },
  })
}

function barOf(ageMs: number) {
  return mount(IntelCompanionBar, {
    props: { size: 'bar', systemName: 'Q2F-9X', security: -0.4, threat: threatOfAge(ageMs), nowMs: NOW_MS, readerStatus: 'live', soundThresholdJumps: 3 },
    global: { plugins: [createPinia(), i18nPlugin()] },
  })
}

const AGE_CASES = [
  { label: 'under 2 minutes', ageMs: 119 * SECOND_MS, tone: 'red' },
  { label: 'exactly 2 minutes', ageMs: 2 * MINUTE_MS, tone: 'orange' },
  { label: 'just under 5 minutes', ageMs: 299 * SECOND_MS, tone: 'orange' },
  { label: 'exactly 5 minutes', ageMs: 5 * MINUTE_MS, tone: 'amber' },
  { label: 'just under 15 minutes', ageMs: 899 * SECOND_MS, tone: 'amber' },
] as const

const OTHER_TONES = ['red', 'orange', 'amber']

describe('intel companion threat colour follows the report age', () => {
  it.each(AGE_CASES)('colours the pinned banner $tone at $label', ({ ageMs, tone }) => {
    const banner = bannerOf(ageMs).get('[data-testid="intel-companion-threat"]')

    expect(banner.classes()).toContain(`border-${tone}-400`)
    expect(banner.get('[data-testid="intel-companion-threat-jumps"]').classes()).toContain(`text-${tone}-400`)
    for (const other of OTHER_TONES.filter(candidate => candidate !== tone)) {
      expect(banner.classes()).not.toContain(`border-${other}-400`)
    }
  })

  it.each(AGE_CASES)('colours the bar jumps $tone at $label', ({ ageMs, tone }) => {
    const jumps = barOf(ageMs).get('[data-testid="intel-companion-bar-jumps"]')

    expect(jumps.classes()).toContain(`text-${tone}-400`)
    for (const other of OTHER_TONES.filter(candidate => candidate !== tone)) {
      expect(jumps.classes()).not.toContain(`text-${other}-400`)
    }
  })

  it('keeps the unknown-threat banner amber whatever the clock says', () => {
    const wrapper = mount(IntelCompanionThreat, {
      props: { threat: null, nowMs: NOW_MS, feedback: null, blindReason: 'none' },
      global: { plugins: [i18nPlugin()] },
    })

    expect(wrapper.get('[data-testid="intel-companion-unknown-threat"]').classes()).toContain('border-amber-400')
  })
})
