import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelCompanionBar from '@/components/intel/IntelCompanionBar.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { NearestThreat } from '@/intel/threats'
import { K7_MDS, ZERO_P_F3K } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, SECOND_MS, reportOf } from '../../intel/intelFixtures'
import { summaryOf } from '../../intel/pilotDangerFixtures'

enableAutoUnmount(afterEach)

const SABRE_AND_LOKI = ['Sabre', 'Loki']
const LONG_SYSTEM_NAME = 'Q2F-9X-Extraordinarily-Long-System-Name'

function threatOf(overrides: Partial<NearestThreat> = {}, shipNames: string[] = SABRE_AND_LOKI): NearestThreat {
  return { report: reportOf(K7_MDS, 42 * SECOND_MS, { hostileCount: 3, ships: shipNames }), jumps: 2, viaSystemName: '4M-HGL', ...overrides }
}

function mountBar(props: Record<string, unknown> = {}, locale: 'en' | 'fr' = 'fr') {
  return mount(IntelCompanionBar, {
    props: {
      size: 'bar',
      systemName: 'Q2F-9X',
      security: -0.4,
      threat: null,
      nowMs: NOW_MS,
      readerStatus: 'live',
      soundThresholdJumps: 3,
      ...props,
    },
    global: { plugins: [createPinia(), createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
}

describe('intel companion bar with a threat', () => {
  it('stacks the system line, the labelled threat line and the detail line', () => {
    const wrapper = mountBar({ threat: threatOf(), topDanger: summaryOf(7, { score: 92, level: 'high' }) })

    expect(wrapper.get('[data-testid="intel-companion-bar-system"]').text()).toContain('Q2F-9X')
    expect(wrapper.get('[data-testid="intel-companion-bar-system"]').text()).toContain('direct')
    const threat = wrapper.get('[data-testid="intel-companion-bar-threat"]')
    expect(threat.text()).toContain('2')
    expect(threat.text()).toContain('sauts')
    expect(threat.text()).toContain('3 hostiles à K7-MDS')
    expect(threat.text()).toContain('Route')
    const details = wrapper.get('[data-testid="intel-companion-bar-details"]')
    expect(details.text()).toContain('il y a 0:42')
    expect(details.text()).toContain('Sabre, Loki')
    expect(details.text()).toContain('via 4M-HGL')
    expect(details.get('[data-testid="intel-danger-score"]').text()).toContain('92')
  })

  it('no longer writes the unlabelled headline string', () => {
    const wrapper = mountBar({ threat: threatOf() })

    expect(wrapper.text()).not.toContain('2 · K7-MDS · 3 · 0:42')
    expect(wrapper.find('[data-testid="intel-companion-headline"]').exists()).toBe(false)
  })

  it('drops the via and the ships when the report does not carry them, and the danger score when no pilot is scored', () => {
    const wrapper = mountBar({ threat: threatOf({ viaSystemName: undefined }, []) })

    const details = wrapper.get('[data-testid="intel-companion-bar-details"]')
    expect(details.text()).toContain('il y a 0:42')
    expect(details.text()).not.toContain('via')
    expect(details.find('[data-testid="intel-danger-score"]').exists()).toBe(false)
  })

  it('writes an unknown jump count and an unknown hostile count with the unknown word', () => {
    const wrapper = mountBar({ threat: threatOf({ jumps: null, report: reportOf(K7_MDS, 5 * MINUTE_MS, { hostileCount: null }) }) })

    const threat = wrapper.get('[data-testid="intel-companion-bar-threat"]')
    expect(threat.text()).toContain('inconnu')
    expect(threat.text()).toContain('Hostiles à K7-MDS')
  })

  it('emits route with the system of the threat', async () => {
    const wrapper = mountBar({ threat: threatOf() })

    await wrapper.get('[data-testid="intel-companion-route"]').trigger('click')

    expect(wrapper.emitted('route')).toEqual([[K7_MDS.id, K7_MDS.name]])
  })

  it('truncates a long system name, a long threat system and the ship list, each with the full text in a tooltip', () => {
    const longThreat = threatOf({ report: reportOf({ id: 30009, name: LONG_SYSTEM_NAME }, 42 * SECOND_MS, { hostileCount: 3, ships: ['Sabre', 'Loki', 'Huginn', 'Lachesis'] }) })
    const wrapper = mountBar({ threat: longThreat, systemName: LONG_SYSTEM_NAME })

    const systemTitle = wrapper.get('[data-testid="intel-companion-bar-system"] h2')
    expect(systemTitle.classes()).toContain('truncate')
    expect(systemTitle.attributes('title')).toBe(LONG_SYSTEM_NAME)
    const headline = wrapper.get('[data-testid="intel-companion-bar-headline"]')
    expect(headline.classes()).toContain('truncate')
    expect(headline.attributes('title')).toContain(LONG_SYSTEM_NAME)
    const summary = wrapper.get('[data-testid="intel-companion-bar-summary"]')
    expect(summary.classes()).toContain('truncate')
    expect(summary.attributes('title')).toContain('Sabre, Loki, Huginn, Lachesis')
  })

  it('keeps the size switch on the system line', async () => {
    const wrapper = mountBar({ threat: threatOf() })

    await wrapper.get('[data-testid="intel-companion-bar-system"] [data-testid="intel-companion-size-compact"]').trigger('click')

    expect(wrapper.emitted('set-size')).toEqual([['compact']])
  })
})

describe('intel companion bar without a threat', () => {
  it('shows the green no-threat line and the last report with its age on the detail line', () => {
    const lastReport = reportOf(ZERO_P_F3K, 4 * MINUTE_MS + 5 * SECOND_MS, { status: 'clear' })
    const wrapper = mountBar({ lastReport })

    expect(wrapper.get('[data-testid="intel-companion-no-threat"]').text()).toContain('Aucune menace signalée')
    const details = wrapper.get('[data-testid="intel-companion-bar-details"]')
    expect(details.text()).toContain('dernier rapport : 0P-F3K clr, il y a 4:05')
    expect(details.text()).toContain('≤ 3 sauts')
  })

  it('names a hostile last report as hostile in English', () => {
    const lastReport = reportOf(ZERO_P_F3K, 20 * MINUTE_MS, { status: 'hostile' })
    const wrapper = mountBar({ lastReport }, 'en')

    expect(wrapper.get('[data-testid="intel-companion-bar-details"]').text()).toContain('last report: 0P-F3K hostile, 20:00 ago')
  })

  it('says nothing about a last report when none was read', () => {
    const wrapper = mountBar()

    const details = wrapper.get('[data-testid="intel-companion-bar-details"]')
    expect(details.text()).not.toContain('dernier rapport')
    expect(details.text()).toContain('≤ 3 sauts')
  })

  it('prefers the clear that removed the threat over the last report', () => {
    const cleared = reportOf(K7_MDS, 30 * SECOND_MS, { status: 'clear' })
    const wrapper = mountBar({ clearedThreat: cleared, lastReport: cleared }, 'en')

    const details = wrapper.get('[data-testid="intel-companion-bar-details"]')
    expect(details.text()).toContain('K7-MDS clr 0:30 ago')
    expect(details.text()).not.toContain('last report')
  })
})

describe('intel companion bar reading stopped', () => {
  it('shows the unknown threat in amber with its cause on the detail line and the Sources button', async () => {
    const wrapper = mountBar({ readerStatus: 'stopped', blindReason: 'none' })

    expect(wrapper.get('[data-testid="intel-companion-bar-system"]').text()).toContain('lecture arrêtée')
    const threat = wrapper.get('[data-testid="intel-companion-unknown-threat"]')
    expect(threat.text()).toContain('Menace inconnue')
    expect(threat.html()).toContain('amber')
    expect(wrapper.get('[data-testid="intel-companion-bar-details"]').text()).toContain('Aucun dossier Chatlogs choisi')
    expect(wrapper.find('[data-testid="intel-companion-no-threat"]').exists()).toBe(false)
    await wrapper.get('[data-testid="intel-companion-open-sources"]').trigger('click')
    expect(wrapper.emitted('open-sources')).toEqual([[]])
  })
})
