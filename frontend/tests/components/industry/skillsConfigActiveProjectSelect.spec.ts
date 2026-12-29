import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import SkillsConfig from '@/components/industry/SkillsConfig.vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useStructuresStore } from '@/stores/industry/structures'
import type { CharacterSkill } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SELECT = '[data-testid="character-active-project-select"]'
const EmptyView = { render: () => null }

const ARIA_ID = '6f1d0c1e-0000-4000-8000-0000000000a1'
const BRAN_ID = '6f1d0c1e-0000-4000-8000-0000000000b2'

const SKILLS: CharacterSkill[] = [
  { characterId: ARIA_ID, characterName: 'Aria Solberg', industry: 5, advancedIndustry: 4, reactions: 3, source: 'esi', lastSyncAt: null },
  { characterId: BRAN_ID, characterName: 'Bran Tamsin', industry: 3, advancedIndustry: 1, reactions: 0, source: 'manual', lastSyncAt: null },
]

const DEDICABLE_CHARACTERS = [
  { id: ARIA_ID, eveCharacterId: 2112000001, name: 'Aria Solberg', activeProjectId: null, activeProjectName: null },
]

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint === '/me/characters') return DEDICABLE_CHARACTERS
    throw new Error(`Unexpected request ${endpoint}`)
  })
})

async function mountSkillsConfig() {
  const structuresStore = useStructuresStore()
  structuresStore.characterSkills = SKILLS
  vi.spyOn(structuresStore, 'fetchCharacterSkills').mockResolvedValue(undefined)
  vi.spyOn(useGroupProjectStore(), 'fetchMyProjects').mockResolvedValue(undefined)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: EmptyView }, { path: '/characters', component: EmptyView }] })
  const wrapper = mount(SkillsConfig, { global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } }), router] } })
  await flushPromises()
  return wrapper
}

describe('SkillsConfig active project column', () => {
  it('offers the project selector on the row of the character whose identifier the characters list returns', async () => {
    const wrapper = await mountSkillsConfig()

    const selects = wrapper.findAll(SELECT)

    expect(selects).toHaveLength(1)
    expect(selects[0].attributes('aria-label')).toContain('Aria Solberg')
  })

  it('leaves a dash on the row of a character the characters list does not return', async () => {
    const wrapper = await mountSkillsConfig()

    const rows = wrapper.findAll('tbody tr')
    const branRow = rows.find(row => row.text().includes('Bran Tamsin'))

    expect(branRow?.find(SELECT).exists()).toBe(false)
  })
})
