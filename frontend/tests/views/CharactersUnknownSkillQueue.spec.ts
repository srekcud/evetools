import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import Characters from '@/views/Characters.vue'
import CharacterCard from '@/components/characters/CharacterCard.vue'
import MainCharacterCard from '@/components/characters/MainCharacterCard.vue'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRouter: vi.fn(() => ({ push: vi.fn() })) as never,
}))

const MAIN_CHARACTER_ID = '00000000-0000-4000-8000-000000196101'
const ALT_CHARACTER_ID = '00000000-0000-4000-8000-000000196102'
const FINISH_DATE = '2099-03-14T08:30:00Z'

function character(id: string, eveCharacterId: number, name: string, isMain: boolean) {
  return {
    id,
    eveCharacterId,
    name,
    corporationId: 98196101,
    corporationName: 'Castell Freight Union',
    allianceId: null,
    allianceName: null,
    isMain,
    hasValidToken: true,
    hasMissingScopes: false,
    lastSyncAt: null,
  }
}

function responsesFor(skillQueues: unknown[]): Record<string, unknown> {
  return {
    '/api/me/characters': {
      member: [
        character(MAIN_CHARACTER_ID, 2112196101, 'Ilyra Castell', true),
        character(ALT_CHARACTER_ID, 2112196102, 'Doran Vex', false),
      ],
    },
    '/api/me/wallets': {
      id: 'current',
      totalBalance: 0,
      incomplete: false,
      wallets: [
        { characterId: MAIN_CHARACTER_ID, characterName: 'Ilyra Castell', isMain: true, balance: 1000 },
        { characterId: ALT_CHARACTER_ID, characterName: 'Doran Vex', isMain: false, balance: 2000 },
      ],
    },
    '/api/me/skillqueues': { skillQueues },
  }
}

const unknownEntry = (characterId: string) => ({
  characterId,
  unknown: true,
  skillId: null,
  skillName: null,
  finishedLevel: null,
  finishDate: null,
  queueSize: null,
})

const trainingEntry = (characterId: string) => ({
  characterId,
  unknown: false,
  skillId: 3380,
  skillName: 'Industry',
  finishedLevel: 5,
  finishDate: FINISH_DATE,
  queueSize: 1,
})

async function mountCharacters(skillQueues: unknown[]) {
  const responsesByUrl = responsesFor(skillQueues)
  const pinia = createPinia()
  setActivePinia(pinia)
  vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL) => {
    const body = responsesByUrl[String(input)]
    return body === undefined
      ? new Response('{}', { status: 404 })
      : new Response(JSON.stringify(body), { status: 200 })
  }))
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  const wrapper = mount(Characters, {
    global: {
      plugins: [pinia, i18n],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, ErrorBanner: true, ConfirmModal: true },
    },
  })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

describe('Characters skill training with an unknown queue', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it('labels an alt whose skill queue read failed as unknown, not as no training', async () => {
    const wrapper = await mountCharacters([trainingEntry(MAIN_CHARACTER_ID), unknownEntry(ALT_CHARACTER_ID)])

    const altCardText = wrapper.findComponent(CharacterCard).text()

    expect(altCardText).toContain(en.characters.skillQueueUnknown)
    expect(altCardText).not.toContain(en.characters.noSkillTraining)
  })

  it('labels the main character whose skill queue read failed as unknown, not as no training', async () => {
    const wrapper = await mountCharacters([unknownEntry(MAIN_CHARACTER_ID)])

    const mainCardText = wrapper.findComponent(MainCharacterCard).text()

    expect(mainCardText).toContain(en.characters.skillQueueUnknown)
    expect(mainCardText).not.toContain(en.characters.noSkillTraining)
  })

  it('keeps the training skill of a readable character and the no-training label of an absent entry', async () => {
    const wrapper = await mountCharacters([trainingEntry(MAIN_CHARACTER_ID)])

    const mainCardText = wrapper.findComponent(MainCharacterCard).text()
    const altCardText = wrapper.findComponent(CharacterCard).text()

    expect(mainCardText).toContain('Industry')
    expect(mainCardText).not.toContain(en.characters.skillQueueUnknown)
    expect(altCardText).toContain(en.characters.noSkillTraining)
    expect(altCardText).not.toContain(en.characters.skillQueueUnknown)
  })

  it('translates the unknown skill queue label in French', () => {
    expect(fr.characters.skillQueueUnknown).toBeTruthy()
  })
})
