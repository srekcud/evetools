import { mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import IntelCompanionReports from '@/components/intel/IntelCompanionReports.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { ChannelReport } from '@/intel/chatLogWatcher'
import type { ReportDanger } from '@/intel/reportDanger'
import { K7_MDS, MJ_5F9 } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../../intel/intelFixtures'

const HOSTILE = reportOf(K7_MDS, MINUTE_MS, { pilots: ['Aria Voss'], ships: ['Sabre'] })
const CLEAR = reportOf(MJ_5F9, 2 * MINUTE_MS, { status: 'clear' })
const HIGH: ReportDanger = { danger: { state: 'ready', score: 92, level: 'high' }, characterId: 9001 }
const UNKNOWN: ReportDanger = { danger: null, characterId: null }

function mountReports(options: {
  reports?: ChannelReport[]
  dangerOf?: (report: ChannelReport) => ReportDanger | null
  bridges?: Map<number, number>
  locale?: 'en' | 'fr'
} = {}) {
  return mount(IntelCompanionReports, {
    props: {
      reports: options.reports ?? [HOSTILE],
      jumpsBySolarSystemId: new Map([[K7_MDS.id, 2], [MJ_5F9.id, 1]]),
      bridgeCountsBySolarSystemId: options.bridges ?? new Map(),
      focusedSolarSystemId: null,
      nowMs: NOW_MS,
      dangerOf: options.dangerOf ?? (() => HIGH),
    },
    global: { plugins: [createI18n({ legacy: false, locale: options.locale ?? 'en', messages: { en, fr } })] },
  })
}

describe('intel companion reports', () => {
  it('shows the danger score and level of the most dangerous pilot on the line', () => {
    const score = mountReports().get('[data-testid="intel-companion-report-danger"]')

    expect(score.text()).toContain('92')
    expect(score.text().toLowerCase()).toContain(en.intel.danger.levels.high.toLowerCase())
  })

  it('opens the pilot card of that pilot, with the report, when the score is clicked', async () => {
    const wrapper = mountReports()

    await wrapper.get('button[data-testid="intel-companion-report-danger"]').trigger('click')

    expect(wrapper.emitted('select-pilot')).toEqual([[9001, HOSTILE]])
  })

  it('does not center the map when the score is clicked', async () => {
    const wrapper = mountReports()

    await wrapper.get('button[data-testid="intel-companion-report-danger"]').trigger('click')

    expect(wrapper.emitted('focus')).toBeUndefined()
  })

  it('centers the map on the system when the line itself is clicked', async () => {
    const wrapper = mountReports()

    await wrapper.get('[data-testid="intel-companion-report"] button').trigger('click')

    expect(wrapper.emitted('focus')).toEqual([[K7_MDS.id]])
  })

  it('never nests a button inside a button', () => {
    expect(mountReports().find('button button').exists()).toBe(false)
  })

  it('shows an unknown score that cannot be clicked when no pilot has a reading', () => {
    const wrapper = mountReports({ dangerOf: () => UNKNOWN })

    expect(wrapper.get('[data-testid="intel-companion-report-danger"]').element.tagName).not.toBe('BUTTON')
    expect(wrapper.get('[data-testid="intel-companion-report-danger"]').text().toLowerCase()).toContain(en.intel.unknown.toLowerCase())
  })

  it('shows no score on a report that has none to show', () => {
    expect(mountReports({ reports: [CLEAR], dangerOf: () => null }).find('[data-testid="intel-companion-report-danger"]').exists()).toBe(false)
  })

  it('gives each line its own score', () => {
    const wrapper = mountReports({ reports: [HOSTILE, CLEAR], dangerOf: report => (report.status === 'hostile' ? HIGH : null) })

    expect(wrapper.findAll('[data-testid="intel-companion-report-danger"]')).toHaveLength(1)
    expect(wrapper.findAll('[data-testid="intel-companion-report"]')).toHaveLength(2)
  })

  it('shows the jumps alone when no bridge counts in the distance', () => {
    expect(mountReports().get('[data-testid="intel-companion-report-jumps"]').text()).toBe('2')
  })

  it('adds the number of bridges to the jumps when a bridge counts in the distance', () => {
    const jumps = mountReports({ bridges: new Map([[K7_MDS.id, 1]]) }).get('[data-testid="intel-companion-report-jumps"]')

    expect(jumps.text()).toBe('2 · 1 bridge')
  })

  it('pluralizes the bridges and speaks French', () => {
    const jumps = mountReports({ bridges: new Map([[K7_MDS.id, 2]]), locale: 'fr' }).get('[data-testid="intel-companion-report-jumps"]')

    expect(jumps.text()).toBe('2 · 2 ponts')
  })
})
