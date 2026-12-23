import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import fr from '@/i18n/locales/fr.json'
import IndustrySkills from '@/views/IndustrySkills.vue'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import type { SkillGainLine, SkillGains } from '@/stores/industry/skillGains'
import type { Character, User } from '@/types'
import { deferred } from '../deferred'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => ({ query: {}, params: {} })) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn(), resolve: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const MAIN_ID = '00000000-0000-4000-8000-0000000000b1'
const ALT_ID = '00000000-0000-4000-8000-0000000000b2'
const SELECT = '[data-testid="skills-character-select"]'
const ROW = '[data-testid="skill-gain-row"]'
const BUSY = '[aria-busy="true"]'

function character(id: string, name: string, isMain: boolean): Character {
  return {
    id,
    eveCharacterId: 2_112_000_100 + Number(id.slice(-1)),
    name,
    corporationId: 98_000_002,
    corporationName: 'Reload Corp',
    allianceId: null,
    allianceName: null,
    isMain,
    hasValidToken: true,
    lastSyncAt: null,
  }
}

function skillLine(name: string, monthlyGain: number): SkillGainLine {
  return {
    skillId: 3392,
    skillName: name,
    currentLevel: 1,
    targetLevel: 2,
    effect: 'manufacturing_time',
    hoursSavedPerMonth: 2.5,
    monthlyGain,
    gainUnknownReason: null,
    trainingSeconds: 172_800,
    trainingUnknownReason: null,
    gainPerTrainingDay: 2_000_000,
  }
}

function skillGains(characterId: string, lines: SkillGainLine[]): SkillGains {
  return { characterId, period: { from: '2026-10-10', to: '2026-11-09', days: 30 }, iskPerHour: 900_000, lines }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('IndustrySkills reload', () => {
  it('keeps the previous rows under a busy veil while the gains of another character load', async () => {
    const altAnswer = deferred<SkillGains>()
    vi.mocked(apiRequest).mockImplementation(url => (String(url).includes(ALT_ID)
      ? altAnswer.promise
      : Promise.resolve(skillGains(MAIN_ID, [skillLine('Main skill', 3_100_000)]))))
    const pinia = createPinia()
    setActivePinia(pinia)
    const authStore = useAuthStore()
    authStore.token = 'test-token'
    authStore.user = {
      id: 'user-1',
      authStatus: 'valid',
      mainCharacter: null,
      characters: [character(ALT_ID, 'Alt Pilot', false), character(MAIN_ID, 'Main Pilot', true)],
      corporationId: 98_000_002,
      corporationName: 'Reload Corp',
    } as User
    const wrapper = mount(IndustrySkills, {
      global: {
        plugins: [pinia, createI18n({ legacy: false, locale: 'fr', messages: { fr } })],
        stubs: { MainLayout: { template: '<div><slot /></div>' } },
      },
    })
    await flushPromises()
    expect(wrapper.find(BUSY).exists()).toBe(false)

    await wrapper.get(SELECT).setValue(ALT_ID)
    await flushPromises()

    expect(wrapper.findAll(ROW)).toHaveLength(1)
    expect(wrapper.get(ROW).text()).toContain('Main skill')
    expect(wrapper.get(BUSY).find(ROW).exists()).toBe(true)

    altAnswer.resolve(skillGains(ALT_ID, [skillLine('Alt skill', 1_700_000)]))
    await flushPromises()

    expect(wrapper.get(ROW).text()).toContain('Alt skill')
    expect(wrapper.find(BUSY).exists()).toBe(false)
  })
})
