import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { forgetAllAnswers, recallAnswer, rememberAnswer } from '@/services/keptAnswers'
import { useAuthStore } from '@/stores/auth'
import { useSkillGainsStore, type SkillGainLine, type SkillGains } from '@/stores/industry/skillGains'
import type { Character, User } from '@/types'
import IndustrySkills from '@/views/IndustrySkills.vue'
import { gatedBackend, type GatedRoutes } from '../gatedBackend'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn(), resolve: vi.fn() })) as never,
}))

const MAIN_ID = '00000000-0000-4000-8000-0000000000c1'
const ALT_ID = '00000000-0000-4000-8000-0000000000c2'
const MAIN_KEY = `/me/characters/${MAIN_ID}/skill-gains`
const ALT_KEY = `/me/characters/${ALT_ID}/skill-gains`
const SELECT = '[data-testid="skills-character-select"]'
const MARKER = '[data-testid="skills-refreshing"]'
const ROW_NAME = '[data-testid="skill-gain-name"] .truncate'
const ERROR_BANNER = '[role="alert"]'
const OVERLAY = '[data-testid="loading-overlay"]'
const EMPTY = '[data-testid="skills-empty"]'

function character(id: string, name: string, isMain: boolean): Character {
  return {
    id,
    eveCharacterId: 2_112_000_200 + Number(id.slice(-1)),
    name,
    corporationId: 98_000_003,
    corporationName: 'Kept Corp',
    allianceId: null,
    allianceName: null,
    isMain,
    hasValidToken: true,
    lastSyncAt: null,
  }
}

function skillLine(skillId: number, name: string, monthlyGain: number): SkillGainLine {
  return {
    skillId,
    skillName: name,
    currentLevel: 2,
    targetLevel: 3,
    effect: 'manufacturing_time',
    hoursSavedPerMonth: 4.35,
    monthlyGain,
    gainUnknownReason: null,
    trainingSeconds: 345_600,
    trainingUnknownReason: null,
    gainPerTrainingDay: 1_304_348,
  }
}

function skillGains(characterId: string, lines: SkillGainLine[], iskPerHour: number): SkillGains {
  return { characterId, period: { from: '2026-10-10', to: '2026-11-09', days: 30 }, iskPerHour, lines }
}

const KEPT_MAIN = skillGains(MAIN_ID, [skillLine(3380, 'Industry', 5_217_391), skillLine(3388, 'Advanced Industry', 3_100_000)], 1_200_000)
const KEPT_ALT = skillGains(ALT_ID, [skillLine(3402, 'Science', 2_450_000)], 900_000)
const FRESH_MAIN = skillGains(MAIN_ID, [skillLine(3395, 'Reactions', 7_800_000)], 1_500_000)

const FRESH_READ: GatedRoutes = url => (url === `/api${MAIN_KEY}` ? { body: FRESH_MAIN } : undefined)
const FAILING_READ: GatedRoutes = url => (url === `/api${MAIN_KEY}` ? { status: 500 } : undefined)

let backend: ReturnType<typeof gatedBackend>

function openSkills(pinia = createPinia()): VueWrapper {
  setActivePinia(pinia)
  const authStore = useAuthStore()
  authStore.token = 'token-a'
  authStore.user = {
    id: 'user-1',
    authStatus: 'valid',
    mainCharacter: null,
    characters: [character(ALT_ID, 'Alt Pilot', false), character(MAIN_ID, 'Main Pilot', true)],
    corporationId: 98_000_003,
    corporationName: 'Kept Corp',
  } as User
  return mount(IndustrySkills, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale: 'en', messages: { en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, IndustryModuleTabs: true, IndustryPageBreadcrumb: true },
    },
  })
}

async function serve(routes: GatedRoutes): Promise<void> {
  backend.serve(routes)
  await flushPromises()
}

function shown(wrapper: VueWrapper) {
  return {
    names: wrapper.findAll(ROW_NAME).map(name => name.text()),
    marker: wrapper.find(MARKER).exists(),
    skeleton: wrapper.findComponent(SkeletonRows).exists(),
    overlay: wrapper.find(OVERLAY).exists(),
    error: wrapper.find(ERROR_BANNER).exists(),
  }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  forgetAllAnswers()
  localStorage.setItem('jwt_token', 'token-a')
  backend = gatedBackend()
})

afterEach(() => {
  vi.unstubAllGlobals()
})

describe('IndustrySkills kept skill gains', () => {
  it('shows the kept gains with the marker, no skeleton and no loading veil while the server is silent, then the fresh gains without the marker', async () => {
    rememberAnswer(MAIN_KEY, KEPT_MAIN)

    const wrapper = openSkills()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ names: ['Industry', 'Advanced Industry'], marker: true, skeleton: false, overlay: false, error: false })
    expect(wrapper.get(MARKER).text()).toBe('Updating…')

    await serve(FRESH_READ)

    expect(shown(wrapper)).toEqual({ names: ['Reactions'], marker: false, skeleton: false, overlay: false, error: false })
    expect(recallAnswer(MAIN_KEY)).toEqual(FRESH_MAIN)
  })

  it('shows the load error without the kept gains when the read fails, and keeps nothing for the next visit', async () => {
    rememberAnswer(MAIN_KEY, KEPT_MAIN)
    const wrapper = openSkills()
    await flushPromises()

    await serve(FAILING_READ)

    expect(shown(wrapper)).toEqual({ names: [], marker: false, skeleton: false, overlay: false, error: true })
    expect(wrapper.get(ERROR_BANNER).text()).toContain('API error: 500')
    expect(useSkillGainsStore().error).toContain('API error: 500')
    expect(useSkillGainsStore().skillGains).toBeNull()
    expect(recallAnswer(MAIN_KEY)).toBeUndefined()
  })

  it('shows the skeleton without the marker on a first visit, and with no empty message while the kept gains have no line, until the fresh read arrives', async () => {
    const firstVisit = openSkills()
    await flushPromises()

    expect(shown(firstVisit)).toEqual({ names: [], marker: false, skeleton: true, overlay: false, error: false })

    firstVisit.unmount()
    rememberAnswer(MAIN_KEY, skillGains(MAIN_ID, [], 1_200_000))
    const wrapper = openSkills()
    await flushPromises()

    expect(shown(wrapper)).toEqual({ names: [], marker: false, skeleton: true, overlay: false, error: false })
    expect(wrapper.find(EMPTY).exists()).toBe(false)

    await serve(FRESH_READ)

    expect(shown(wrapper)).toEqual({ names: ['Reactions'], marker: false, skeleton: false, overlay: false, error: false })
  })

  it('shows the skeleton, never the kept gains of another character, when the picked character has nothing kept', async () => {
    rememberAnswer(MAIN_KEY, KEPT_MAIN)
    const wrapper = openSkills()
    await flushPromises()
    expect(shown(wrapper).names).toEqual(['Industry', 'Advanced Industry'])

    await wrapper.get(SELECT).setValue(ALT_ID)
    await flushPromises()

    expect(shown(wrapper)).toEqual({ names: [], marker: false, skeleton: true, overlay: false, error: false })
  })

  it('never replaces the gains already loaded in the store by a kept answer of the same character', async () => {
    const pinia = createPinia()
    const firstVisit = openSkills(pinia)
    await serve(FRESH_READ)
    expect(shown(firstVisit).names).toEqual(['Reactions'])
    firstVisit.unmount()
    backend.hold()
    rememberAnswer(MAIN_KEY, KEPT_MAIN)

    const secondVisit = openSkills(pinia)
    await flushPromises()

    expect(shown(secondVisit)).toEqual({ names: ['Reactions'], marker: false, skeleton: false, overlay: true, error: false })
  })

  it('shows the kept gains of the picked character with the marker when the displayed gains are those of another character', async () => {
    rememberAnswer(ALT_KEY, KEPT_ALT)
    const wrapper = openSkills()
    await serve(FRESH_READ)
    expect(shown(wrapper).names).toEqual(['Reactions'])

    await wrapper.get(SELECT).setValue(ALT_ID)
    await flushPromises()

    expect(shown(wrapper)).toEqual({ names: ['Science'], marker: true, skeleton: false, overlay: false, error: false })
  })

  it('takes the kept gains out of the store when the page closes before the fresh read arrives, and keeps the entry for the next visit', async () => {
    rememberAnswer(MAIN_KEY, KEPT_MAIN)
    const wrapper = openSkills()
    await flushPromises()
    const store = useSkillGainsStore()
    expect(store.skillGains).toEqual(KEPT_MAIN)
    expect(store.isShowingKept).toBe(true)

    wrapper.unmount()

    expect(store.skillGains).toBeNull()
    expect(store.isShowingKept).toBe(false)
    expect(recallAnswer(MAIN_KEY)).toEqual(KEPT_MAIN)
  })
})
