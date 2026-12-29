import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectInvention from '@/components/group-industry/ProjectInvention.vue'
import { apiRequest } from '@/services/api'
import { useAuthStore } from '@/stores/auth'
import { useGroupInventionStore } from '@/stores/group-industry/invention'
import type { ProjectInvention as ProjectInventionPayload, ProjectInventionProduct } from '@/stores/group-industry/types'
import type { Character } from '@/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-hail-batch'
const PROJECT_PATH = `/industry/projects/${PROJECT_ID}`
const MAIN_CHARACTER_ID = '0192f5a0-7c1e-7d2a-9b4e-3a5c6d7e8f90'
const ALT_CHARACTER_ID = '0192f5a0-7c1e-7d2a-9b4e-3a5c6d7e8faa'
const HAIL_L_TYPE_ID = 12_779

const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
const frenchI18n = createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })

type PlanningFallback = ProjectInventionProduct['planningFallback']
type AppliedInventor = ProjectInventionPayload['appliedInventor']

function character(id: string, name: string, isMain: boolean): Character {
  return { id, eveCharacterId: 2_113_000_000 + name.length, name, corporationId: 98_000_007, corporationName: 'Sabre Doctrine Corp', allianceId: null, allianceName: null, isMain, hasValidToken: true, lastSyncAt: null }
}

function product(planningFallback: PlanningFallback): ProjectInventionProduct {
  return {
    typeId: HAIL_L_TYPE_ID,
    typeName: 'Hail L',
    runs: 200,
    me: 2,
    te: 4,
    selectedDecryptorTypeId: null,
    planningFallback,
    ignoredEfficiency: null,
    invention: { baseProbability: 0.34, unknownReason: null, datacores: [], datacoresCostPerAttempt: 74_000, inventor: null, options: [] },
  }
}

function payload(appliedInventor: AppliedInventor, planningFallback: PlanningFallback): ProjectInventionPayload {
  return { id: PROJECT_ID, appliedInventor, products: [product(planningFallback)] }
}

async function mountInvention(answer: ProjectInventionPayload, canEdit = true, plugin = i18n) {
  vi.mocked(apiRequest).mockImplementation((_endpoint: string, options?: RequestInit) => Promise.resolve(options?.method === 'PATCH' ? {} : answer))
  setActivePinia(createPinia())
  const characters = [character(MAIN_CHARACTER_ID, 'Pilot Prime', true), character(ALT_CHARACTER_ID, 'Pilot Alt', false)]
  useAuthStore().user = { id: 'user-1', authStatus: 'authenticated', mainCharacter: characters[0] ?? null, characters, corporationId: 98_000_007, corporationName: 'Sabre Doctrine Corp' }
  const wrapper = mount(ProjectInvention, { props: { projectId: PROJECT_ID, canEdit }, global: { plugins: [plugin] } })
  await flushPromises()
  return wrapper
}

function patches(): Array<[string, string | null]> {
  return vi.mocked(apiRequest).mock.calls
    .filter(([, options]) => options?.method === 'PATCH')
    .map(([endpoint, options]) => [String(endpoint), typeof options?.body === 'string' ? options.body : null])
}

async function chooseInventor(wrapper: VueWrapper, characterId: string): Promise<void> {
  await wrapper.find('[data-testid="invention-inventor-select"]').setValue(characterId)
}

function applyButton(wrapper: VueWrapper) {
  return wrapper.find('[data-testid="invention-apply-inventor"]')
}

function warning(wrapper: VueWrapper) {
  return wrapper.find(`[data-testid="invention-plan-warning-${HAIL_L_TYPE_ID}"]`)
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('ProjectInvention inventor of the plan', () => {
  it('starts the selector on the inventor applied to the project instead of the main character', async () => {
    const wrapper = await mountInvention(payload({ characterId: ALT_CHARACTER_ID, characterName: 'Pilot Alt' }, 'none'))

    expect((wrapper.find('[data-testid="invention-inventor-select"]').element as HTMLSelectElement).value).toBe(ALT_CHARACTER_ID)
    expect(applyButton(wrapper).exists()).toBe(false)
  })

  it('starts on the main character as before when no inventor is applied and offers to apply it', async () => {
    const wrapper = await mountInvention(payload(null, 'no_inventor'))

    expect((wrapper.find('[data-testid="invention-inventor-select"]').element as HTMLSelectElement).value).toBe(MAIN_CHARACTER_ID)
    expect(applyButton(wrapper).text()).toBe(en.groupIndustry.invention.applyInventor)
  })

  it('offers the apply button only to those who can edit the project', async () => {
    const wrapper = await mountInvention(payload(null, 'no_inventor'), false)

    expect(applyButton(wrapper).exists()).toBe(false)
  })

  it('patches the project with the chosen character then reads the comparison again', async () => {
    const wrapper = await mountInvention(payload({ characterId: MAIN_CHARACTER_ID, characterName: 'Pilot Prime' }, 'none'))

    await chooseInventor(wrapper, ALT_CHARACTER_ID)
    await applyButton(wrapper).trigger('click')
    await flushPromises()

    expect(patches()).toEqual([[PROJECT_PATH, JSON.stringify({ inventionInventorCharacterId: ALT_CHARACTER_ID })]])
    expect(vi.mocked(apiRequest).mock.calls.at(-1)?.[0]).toBe(`${PROJECT_PATH}/invention?inventorCharacterId=${ALT_CHARACTER_ID}`)
  })

  it('removes the inventor of the project with an empty id when without skills is chosen', async () => {
    const wrapper = await mountInvention(payload({ characterId: MAIN_CHARACTER_ID, characterName: 'Pilot Prime' }, 'none'))

    await chooseInventor(wrapper, '')
    await applyButton(wrapper).trigger('click')
    await flushPromises()

    expect(patches()).toEqual([[PROJECT_PATH, JSON.stringify({ inventionInventorCharacterId: '' })]])
  })

  it('emits applied once the inventor is applied', async () => {
    const wrapper = await mountInvention(payload(null, 'no_inventor'))

    await applyButton(wrapper).trigger('click')
    await flushPromises()

    expect(wrapper.emitted('applied')).toHaveLength(1)
  })

  it('shows no warning when the plan uses the skills of the inventor', async () => {
    const wrapper = await mountInvention(payload({ characterId: MAIN_CHARACTER_ID, characterName: 'Pilot Prime' }, 'none'))

    expect(warning(wrapper).exists()).toBe(false)
  })

  it('warns that the plan ignores the skills when no inventor is applied', async () => {
    const wrapper = await mountInvention(payload(null, 'no_inventor'))

    expect(warning(wrapper).text()).toBe(en.groupIndustry.invention.planWarning.noInventor)
  })

  it('warns with the name of the inventor when his skills are unknown', async () => {
    const wrapper = await mountInvention(payload({ characterId: ALT_CHARACTER_ID, characterName: 'Pilot Alt' }, 'unknown_skills'))

    expect(warning(wrapper).text()).toBe(en.groupIndustry.invention.planWarning.unknownSkills.replace('{name}', 'Pilot Alt'))
  })

  it('shows the warning in French', async () => {
    const wrapper = await mountInvention(payload(null, 'no_inventor'), true, frenchI18n)

    expect(warning(wrapper).text()).toBe(fr.groupIndustry.invention.planWarning.noInventor)
  })
})

describe('useGroupInventionStore applyInventor', () => {
  it('keeps the error of a refused application and reports the failure', async () => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('Character not found'))
    const store = useGroupInventionStore()

    const applied = await store.applyInventor(PROJECT_ID, ALT_CHARACTER_ID)

    expect({ applied, error: store.applyError }).toEqual({ applied: false, error: 'Character not found' })
  })
})
