import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import IntelReportFeed from '@/components/intel/IntelReportFeed.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { useIntelReportsStore } from '@/stores/intelReports'
import { K7_MDS, MJ_5F9 } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../../intel/intelFixtures'

const RELAY_SOURCE_KEY = 'intel.relay.source'

function mountFeedWith(relayedChannel: string) {
  setActivePinia(createPinia())
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
  const store = useIntelReportsStore()
  store.addReports([{ ...reportOf(K7_MDS, 2 * MINUTE_MS), channel: 'aldarin.intel' }])
  store.addReports([{ ...reportOf(MJ_5F9, MINUTE_MS), channel: relayedChannel, text: '', reporter: '' }], 'relay')
  const wrapper = mount(IntelReportFeed, {
    global: { plugins: [i18n] },
    props: { reports: store.reports, jumpsBySolarSystemId: new Map<number, number>(), nowMs: NOW_MS, rangeOnly: false },
  })
  return { wrapper, relaySourceLabel: i18n.global.t(RELAY_SOURCE_KEY) }
}

describe('intel report feed source', () => {
  it('shows the relay label instead of the channel for a relayed report and keeps the channel of a local one', () => {
    const { wrapper, relaySourceLabel } = mountFeedWith('delve.intel')

    const rows = wrapper.findAll('li')
    const relayedRow = rows.find(row => row.text().includes(MJ_5F9.name))
    const localRow = rows.find(row => row.text().includes(K7_MDS.name))

    expect(relaySourceLabel).not.toBe(RELAY_SOURCE_KEY)
    expect(relayedRow?.text()).toContain(relaySourceLabel)
    expect(relayedRow?.text()).not.toContain('delve.intel')
    expect(localRow?.text()).toContain('aldarin.intel')
    expect(localRow?.text()).not.toContain(relaySourceLabel)
  })
})
