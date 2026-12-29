import { enableAutoUnmount, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import { createMemoryHistory, createRouter } from 'vue-router'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import { apiRequest } from '@/services/api'
import SkillsConfig from '@/components/industry/SkillsConfig.vue'
import { useStructuresStore } from '@/stores/industry/structures'
import type { CharacterSkill } from '@/stores/industry/types'
import { expectNoneOf, type TestLocale } from '../../localeTexts'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const EmptyView = { render: () => null }
const SKILL_HEADER_FIRST_COLUMN = 1
const SKILL_HEADER_COUNT = 3

const SKILLS: CharacterSkill[] = [
  { characterId: '6f1d0c1e-0000-4000-8000-000000000001', characterName: 'Pilot One', industry: 5, advancedIndustry: 4, reactions: 3, source: 'esi', lastSyncAt: null },
  { characterId: '6f1d0c1e-0000-4000-8000-000000000002', characterName: 'Pilot Two', industry: 3, advancedIndustry: 1, reactions: 0, source: 'manual', lastSyncAt: null },
]

function mountSkills(locale: TestLocale) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockResolvedValue([])
  const structuresStore = useStructuresStore()
  structuresStore.characterSkills = SKILLS
  vi.spyOn(structuresStore, 'fetchCharacterSkills').mockResolvedValue(undefined)
  const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: EmptyView }, { path: '/characters', component: EmptyView }] })
  return mount(SkillsConfig, {
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } }), router] },
  })
}

function skillHeaders(wrapper: ReturnType<typeof mountSkills>): string[] {
  return wrapper.findAll('thead th').map(header => header.text()).slice(SKILL_HEADER_FIRST_COLUMN, SKILL_HEADER_FIRST_COLUMN + SKILL_HEADER_COUNT)
}

function skillSelectLabels(wrapper: ReturnType<typeof mountSkills>): string {
  return wrapper.findAll('select').map(select => select.attributes('aria-label')).join(' | ')
}

enableAutoUnmount(afterEach)

describe('SkillsConfig in french', () => {
  it('shows the game skill names with their french label next to them in the headers and the select labels', () => {
    const wrapper = mountSkills('fr')

    expect(skillHeaders(wrapper)).toEqual([
      'Industry (Fabrication)',
      'Advanced Industry (Fabrication avancée)',
      'Reactions (Réactions)',
    ])
    expectNoneOf(skillSelectLabels(wrapper), ['Adv. Industry'])
  })
})

describe('SkillsConfig in english', () => {
  it('shows the game skill names alone, without the abbreviation, in the headers and the select labels', () => {
    const wrapper = mountSkills('en')

    expect(skillHeaders(wrapper)).toEqual(['Industry', 'Advanced Industry', 'Reactions'])
    expectNoneOf(skillSelectLabels(wrapper), ['Adv. Industry', 'Fabrication'])
  })
})
