import { enableAutoUnmount, mount, shallowMount } from '@vue/test-utils'
import { createPinia } from 'pinia'
import { computed, nextTick, ref } from 'vue'
import { createI18n } from 'vue-i18n'
import IntelCompanion from '@/components/intel/IntelCompanion.vue'
import IntelCompanionBar from '@/components/intel/IntelCompanionBar.vue'
import IntelCompanionThreat from '@/components/intel/IntelCompanionThreat.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { NearestThreat } from '@/intel/threats'
import { K7_MDS } from '../../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../../intel/intelFixtures'

enableAutoUnmount(afterEach)

const threatRef = ref<NearestThreat | null>(null)
const soundThresholdRef = ref(3)

vi.mock('@/composables/useIntelCompanionView', () => ({
  useIntelCompanionView: () => ({
    now: ref(NOW_MS),
    ownCharacters: ref([{ characterId: 1 }]),
    charactersLoading: computed(() => false),
    mapError: computed(() => null),
    charactersError: computed(() => null),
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
    focusOn: () => undefined,
    recenter: () => undefined,
  }),
}))

vi.mock('@/composables/useIntelCompanionPilots', () => ({
  useIntelCompanionPilots: () => ({
    rows: ref([]),
    dangers: ref(new Map()),
    retryAfterSeconds: ref(null),
    topDanger: ref(null),
    selectedCharacterId: ref(null),
    selectedRow: ref(null),
    selectedSummary: ref(null),
    selectedCard: ref(null),
    position: ref(null),
    dangerOfReport: () => null,
    cardError: ref(null),
    select: () => undefined,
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
  useIntelAlertSettings: () => ({ alertSettings: ref({ get soundThresholdJumps() { return soundThresholdRef.value } }), soundMutedForSession: ref(true) }),
}))

vi.mock('@/composables/useOpenWindow', () => ({
  useOpenWindow: () => ({ openWaypoint: async () => true }),
}))

const DEFAULT_TITLE = 'EVE Tools · Intel companion'

function i18nPlugin(locale: 'en' | 'fr' = 'en') {
  return createI18n({ legacy: false, locale, messages: { en, fr } })
}

function threatOf(jumps: number | null, hostileCount: number | null = 3): NearestThreat {
  return { report: reportOf(K7_MDS, MINUTE_MS, { hostileCount }), jumps }
}

function companion(size: 'compact' | 'bar' = 'compact', locale: 'en' | 'fr' = 'en') {
  return shallowMount(IntelCompanion, { props: { size }, global: { plugins: [createPinia(), i18nPlugin(locale)] } })
}

function banner(alertActive: boolean, pulsing: boolean) {
  return mount(IntelCompanionThreat, {
    props: { threat: threatOf(2), nowMs: NOW_MS, feedback: null, alertActive, pulsing },
    global: { plugins: [i18nPlugin()] },
  }).get('[data-testid="intel-companion-threat"]')
}

function bar(alertActive: boolean, pulsing: boolean) {
  return mount(IntelCompanionBar, {
    props: { size: 'bar', systemName: 'Q2F-9X', security: -0.4, threat: threatOf(2), nowMs: NOW_MS, readerStatus: 'live', soundThresholdJumps: 3, alertActive, pulsing },
    global: { plugins: [createPinia(), i18nPlugin()] },
  }).get('[data-testid="intel-companion-bar"]')
}

describe('intel companion threat alert frame', () => {
  it.each([
    { label: 'banner', build: banner },
    { label: 'bar', build: bar },
  ])('keeps the $label frame fixed without a pulse once the pulses are over', ({ build }) => {
    const element = build(true, false)

    expect(element.attributes('data-threat-alert')).toBe('true')
    expect(element.classes()).toContain('shadow-[inset_0_0_0_2px_rgb(248_113_113/0.8)]')
    expect(element.classes()).not.toContain('intel-threat-pulse')
  })

  it.each([
    { label: 'banner', build: banner },
    { label: 'bar', build: bar },
  ])('pulses the $label frame on a new threat', ({ build }) => {
    expect(build(true, true).classes()).toContain('intel-threat-pulse')
  })

  it.each([
    { label: 'banner', build: banner },
    { label: 'bar', build: bar },
  ])('shows no alert frame on the $label when the threat is outside the threshold', ({ build }) => {
    const element = build(false, true)

    expect(element.attributes('data-threat-alert')).toBe('false')
    expect(element.classes()).not.toContain('shadow-[inset_0_0_0_2px_rgb(248_113_113/0.8)]')
    expect(element.classes()).not.toContain('intel-threat-pulse')
  })
})

describe('intel companion window title', () => {
  beforeEach(() => {
    threatRef.value = null
    soundThresholdRef.value = 3
    document.title = DEFAULT_TITLE
  })

  it('shows jumps, system and hostiles while a threat is within the threshold', async () => {
    threatRef.value = threatOf(2)
    companion()
    await nextTick()

    expect(document.title).toBe('⚠ 2 jumps · K7-MDS · 3 hostiles')
  })

  it('uses the singular for one jump and one hostile', async () => {
    threatRef.value = threatOf(1, 1)
    companion()
    await nextTick()

    expect(document.title).toBe('⚠ 1 jump · K7-MDS · 1 hostile')
  })

  it('writes the title in the French wording', async () => {
    threatRef.value = threatOf(2)
    companion('compact', 'fr')
    await nextTick()

    expect(document.title).toBe('⚠ 2 sauts · K7-MDS · 3 hostiles')
  })

  it('leaves the hostile count out when the report gives none', async () => {
    threatRef.value = threatOf(2, null)
    companion()
    await nextTick()

    expect(document.title).toBe('⚠ 2 jumps · K7-MDS')
  })

  it('titles the window the same way in the bar size', async () => {
    threatRef.value = threatOf(3)
    companion('bar')
    await nextTick()

    expect(document.title).toBe('⚠ 3 jumps · K7-MDS · 3 hostiles')
  })

  it('goes back to the default title when the threat goes away', async () => {
    threatRef.value = threatOf(2)
    companion()
    await nextTick()

    threatRef.value = null
    await nextTick()

    expect(document.title).toBe(DEFAULT_TITLE)
  })

  it('keeps the default title for a threat beyond the threshold', async () => {
    threatRef.value = threatOf(4)
    companion()
    await nextTick()

    expect(document.title).toBe(DEFAULT_TITLE)
  })

  it('follows the threshold setting', async () => {
    threatRef.value = threatOf(4)
    companion()
    await nextTick()

    soundThresholdRef.value = 5
    await nextTick()

    expect(document.title).toBe('⚠ 4 jumps · K7-MDS · 3 hostiles')
  })
})
