import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelCompanionBar from '@/components/intel/IntelCompanionBar.vue'
import IntelCompanionThreat from '@/components/intel/IntelCompanionThreat.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { ThreatBlindReason } from '@/intel/threatBlind'
import type { NearestThreat } from '@/intel/threats'
import { K7_MDS } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../../intel/intelFixtures'

enableAutoUnmount(afterEach)

function globalOptions() {
  return { plugins: [createPinia(), createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })] }
}

const threatOf: NearestThreat = { report: reportOf(K7_MDS, 2 * MINUTE_MS), jumps: 3 }

function mountThreat(blindReason: ThreatBlindReason | null, threat: NearestThreat | null = null, errorCause: string | null = null) {
  return mount(IntelCompanionThreat, { props: { threat, nowMs: NOW_MS, feedback: null, blindReason, errorCause }, global: globalOptions() })
}

function mountBar(blindReason: ThreatBlindReason | null, threat: NearestThreat | null = null, errorCause: string | null = null) {
  return mount(IntelCompanionBar, {
    props: {
      size: 'bar',
      systemName: 'Q2F-9X',
      security: -0.4,
      threat,
      nowMs: NOW_MS,
      readerStatus: 'stopped',
      soundThresholdJumps: 3,
      blindReason,
      errorCause,
    },
    global: globalOptions(),
  })
}

describe.each([
  ['threat zone', mountThreat],
  ['bar', mountBar],
])('intel companion %s without a readable source', (_name, mountView) => {
  it('shows an unknown threat with its cause, never the no-threat line, when nothing is read', () => {
    const wrapper = mountView('none')

    expect(wrapper.find('[data-testid="intel-companion-no-threat"]').exists()).toBe(false)
    const unknown = wrapper.get('[data-testid="intel-companion-unknown-threat"]')
    expect(unknown.text()).toContain('Menace inconnue')
    expect(unknown.text()).toContain('Aucun dossier Chatlogs choisi')
    expect(unknown.html()).toContain('amber')
    expect(wrapper.text()).not.toContain('Aucune menace signalée')
  })

  it('gives the read error as the cause', () => {
    const wrapper = mountView('error', null, 'NotReadableError')

    expect(wrapper.get('[data-testid="intel-companion-unknown-threat"]').text()).toContain('NotReadableError')
  })

  it('names the missing permission', () => {
    const wrapper = mountView('permission')

    expect(wrapper.get('[data-testid="intel-companion-unknown-threat"]').text()).toContain('Autorisez la lecture du dossier Chatlogs')
  })

  it('emits open-sources from the Sources button', async () => {
    const wrapper = mountView('none')

    await wrapper.get('[data-testid="intel-companion-open-sources"]').trigger('click')

    expect(wrapper.emitted('open-sources')).toEqual([[]])
  })

  it('keeps the green no-threat line while reports are actually read', () => {
    const wrapper = mountView(null)

    expect(wrapper.find('[data-testid="intel-companion-unknown-threat"]').exists()).toBe(false)
    expect(wrapper.find('[data-testid="intel-companion-open-sources"]').exists()).toBe(false)
    expect(wrapper.get('[data-testid="intel-companion-no-threat"]').text()).toContain('Aucune menace signalée')
  })

  it('keeps showing a known threat instead of the unknown state', () => {
    const wrapper = mountView('none', threatOf)

    expect(wrapper.find('[data-testid="intel-companion-unknown-threat"]').exists()).toBe(false)
    expect(wrapper.text()).toContain('K7-MDS')
  })
})
