import { mount, shallowMount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { computed, ref } from 'vue'
import { createI18n } from 'vue-i18n'
import IntelCompanion from '@/components/intel/IntelCompanion.vue'
import IntelCompanionBar from '@/components/intel/IntelCompanionBar.vue'
import IntelCompanionFooter from '@/components/intel/IntelCompanionFooter.vue'
import IntelCompanionHeader from '@/components/intel/IntelCompanionHeader.vue'
import IntelCompanionPilots from '@/components/intel/IntelCompanionPilots.vue'
import IntelCompanionReports from '@/components/intel/IntelCompanionReports.vue'
import IntelCompanionThreat from '@/components/intel/IntelCompanionThreat.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PilotSummary } from '@/intel/pilotDanger'
import type { NearestThreat } from '@/intel/threats'
import { K7_MDS } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../../intel/intelFixtures'

const threatRef = ref<NearestThreat | null>(null)
const topDangerRef = ref<PilotSummary | null>(null)
const charactersErrorRef = ref<string | null>(null)
const selectPilot = vi.fn()

vi.mock('@/composables/useIntelCompanionView', () => ({
  useIntelCompanionView: () => ({
    now: ref(NOW_MS),
    ownCharacters: ref([{ characterId: 1 }]),
    charactersLoading: computed(() => false),
    mapError: computed(() => null),
    charactersError: computed(() => charactersErrorRef.value),
    activeCharacter: ref(null),
    characterSolarSystemId: ref(null),
    characterSystem: ref(null),
    displayedSolarSystemId: ref(null),
    displayedSystems: ref([]),
    displayedLinks: ref([]),
    focusedSolarSystemId: ref(null),
    focusedSystemName: ref(null),
    jumpsBySolarSystemId: ref(new Map()),
    bridgeCountsBySolarSystemId: ref(new Map()),
    latestBySystem: ref(new Map()),
    threat: threatRef,
    clearedThreat: ref(null),
    recentReports: ref([]),
    ownCharacterNamesBySystem: ref(new Map()),
    trackedShips: ref([]),
    fleetBySystem: ref(new Map()),
    selectedShipKey: ref(null),
    trail: ref([]),
    selectShip: () => undefined,
    focusOn: () => undefined,
    recenter: () => undefined,
  }),
}))

vi.mock('@/composables/useIntelCompanionPilots', () => ({
  useIntelCompanionPilots: () => ({
    rows: ref([]),
    dangers: ref(new Map()),
    retryAfterSeconds: ref(null),
    topDanger: topDangerRef,
    selectedCharacterId: ref(null),
    selectedRow: ref(null),
    selectedSummary: ref(null),
    selectedCard: ref(null),
    position: ref(null),
    dangerOfReport: () => null,
    cardError: ref(null),
    select: selectPilot,
    selectNext: () => undefined,
    closeCard: () => undefined,
  }),
}))

vi.mock('@/composables/useIntelCompanionDetail', () => ({
  useIntelCompanionDetail: () => ({
    stat: ref(null),
    statError: ref(null),
    bridgesWithinRange: ref([]),
    bridgesError: ref(null),
    characterDistances: ref([]),
    routeError: ref(null),
  }),
}))

vi.mock('@/composables/useIntelReader', () => ({
  useIntelReader: () => ({ state: ref('reading'), errorCause: ref(null), chosenChannels: ref(['aldarin.intel']) }),
}))

vi.mock('@/composables/useIntelAlertSettings', () => ({
  useIntelAlertSettings: () => ({ alertSettings: ref({ soundThresholdJumps: 5 }) }),
}))

vi.mock('@/composables/useOpenWindow', () => ({
  useOpenWindow: () => ({ openWaypoint: async () => true }),
}))

const HIGH_DANGER: PilotSummary = {
  characterId: 1,
  state: 'ready',
  score: 92,
  level: 'high',
} as PilotSummary

function companion(size: 'compact' | 'detail' | 'bar', notice: string | null = null) {
  return shallowMount(IntelCompanion, {
    props: { size, notice },
    global: { plugins: [createPinia(), createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
}

function threatBannerOf(topDanger: PilotSummary | null, locale: 'en' | 'fr' = 'en') {
  return mount(IntelCompanionThreat, {
    props: {
      threat: { report: reportOf(K7_MDS, 2 * MINUTE_MS), jumps: 2, characterName: null },
      topDanger,
      nowMs: NOW_MS,
      feedback: null,
    },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
}

describe('intel companion pinned threat', () => {
  beforeEach(() => {
    threatRef.value = { report: reportOf(K7_MDS, 2 * MINUTE_MS), jumps: 2, characterName: null }
    topDangerRef.value = HIGH_DANGER
    charactersErrorRef.value = null
    selectPilot.mockClear()
  })

  it.each(['compact', 'detail'] as const)('pins the threat banner outside the scrolling region in %s', size => {
    const wrapper = companion(size)
    const banner = wrapper.findComponent(IntelCompanionThreat).element

    expect(banner.closest('.overflow-y-auto')).toBeNull()
  })

  it.each(['compact', 'detail'] as const)('places the threat banner right after the header in %s', size => {
    const wrapper = companion(size)
    const header = wrapper.findComponent(IntelCompanionHeader).element
    const banner = wrapper.findComponent(IntelCompanionThreat).element

    expect(header.nextElementSibling).toBe(banner)
  })

  it('hands the window notice to the footer instead of the scrolling region', () => {
    const wrapper = companion('compact', 'Window notice')

    expect(wrapper.findComponent(IntelCompanionFooter).props('notice')).toBe('Window notice')
    expect(wrapper.findAll('p[role="status"]').filter(node => node.text() === 'Window notice')).toHaveLength(0)
  })

  it('keeps the character error below the threat banner', () => {
    charactersErrorRef.value = 'boom'
    const wrapper = companion('compact')
    const banner = wrapper.findComponent(IntelCompanionThreat).element
    const characterError = wrapper.get('p[role="alert"]')

    expect(banner.compareDocumentPosition(characterError.element) & Node.DOCUMENT_POSITION_FOLLOWING).toBeTruthy()
  })

  it('hands the danger of the most dangerous named pilot to the threat banner', () => {
    const wrapper = companion('compact')

    expect(wrapper.findComponent(IntelCompanionThreat).props('topDanger')).toStrictEqual(HIGH_DANGER)
  })

  it('leaves the bar layout without a separate threat banner', () => {
    const wrapper = companion('bar')

    expect(wrapper.findComponent(IntelCompanionBar).exists()).toBe(true)
    expect(wrapper.findComponent(IntelCompanionThreat).exists()).toBe(false)
  })

  it('shows the danger score and level of the most dangerous pilot in the banner', () => {
    const banner = threatBannerOf(HIGH_DANGER).get('[data-testid="intel-companion-threat"]')

    expect(banner.get('[data-testid="intel-danger-score"]').text()).toContain('92')
    expect(banner.get('[data-testid="intel-danger-score"]').text().toLowerCase()).toContain(en.intel.danger.levels.high.toLowerCase())
  })

  it('shows no danger score while no named pilot has a reading', () => {
    const banner = threatBannerOf(null).get('[data-testid="intel-companion-threat"]')

    expect(banner.find('[data-testid="intel-danger-score"]').exists()).toBe(false)
  })

  it('keeps the route button in the banner next to the danger score', () => {
    const banner = threatBannerOf(HIGH_DANGER).get('[data-testid="intel-companion-threat"]')

    expect(banner.find('[data-testid="intel-companion-route"]').exists()).toBe(true)
  })
})

describe('intel companion compact content', () => {
  beforeEach(() => {
    threatRef.value = { report: reportOf(K7_MDS, 2 * MINUTE_MS), jumps: 2, characterName: null }
    selectPilot.mockClear()
  })

  it('keeps the list of reported hostiles out of the compact size', () => {
    expect(companion('compact').findComponent(IntelCompanionPilots).exists()).toBe(false)
  })

  it('keeps the list of reported hostiles in the detail size', () => {
    expect(companion('detail').findComponent(IntelCompanionPilots).exists()).toBe(true)
  })

  it.each(['compact', 'detail'] as const)('shows the reports and the map in %s', size => {
    const wrapper = companion(size)

    expect(wrapper.findComponent(IntelCompanionReports).exists()).toBe(true)
    expect(wrapper.find('[data-testid="intel-companion-map"]').exists()).toBe(true)
  })

  it('opens the pilot card with the report when a report score is clicked', () => {
    const report = reportOf(K7_MDS, MINUTE_MS, { pilots: ['Aria Voss'] })

    companion('compact').findComponent(IntelCompanionReports).vm.$emit('select-pilot', 9001, report)

    expect(selectPilot).toHaveBeenCalledWith(9001, report)
  })
})
