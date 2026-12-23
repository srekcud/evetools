import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import Characters from '@/views/Characters.vue'
import { expectOnlyLocaleTexts, messageOf, TEST_LOCALES, type TestLocale } from '../localeTexts'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRouter: vi.fn(() => ({ push: vi.fn() })) as never,
}))

const MAIN_CHARACTER_ID = '00000000-0000-4000-8000-000000602001'
const ALT_CHARACTER_ID = '00000000-0000-4000-8000-000000602002'
const SAME_CORPORATION_ID = 98602001
const OTHER_CORPORATION_ID = 98602002

function character(id: string, eveCharacterId: number, name: string, isMain: boolean, corporationId: number) {
  return {
    id,
    eveCharacterId,
    name,
    corporationId,
    corporationName: 'Castell Freight Union',
    allianceId: null,
    allianceName: null,
    isMain,
    hasValidToken: true,
    hasMissingScopes: false,
    lastSyncAt: null,
  }
}

interface Scenario {
  altCorporationId?: number
  charactersStatus?: number
  mutationStatus?: number
}

async function mountCharacters(locale: TestLocale, scenario: Scenario = {}) {
  const pinia = createPinia()
  setActivePinia(pinia)
  const altCorporationId = scenario.altCorporationId ?? OTHER_CORPORATION_ID
  const responsesByUrl: Record<string, unknown> = {
    '/api/me/characters': {
      member: [
        character(MAIN_CHARACTER_ID, 2112602001, 'Ilyra Castell', true, SAME_CORPORATION_ID),
        character(ALT_CHARACTER_ID, 2112602002, 'Doran Vex', false, altCorporationId),
      ],
    },
    '/api/me/wallets': { wallets: [] },
    '/api/me/skillqueues': { skillQueues: [] },
  }
  vi.stubGlobal('fetch', vi.fn(async (input: RequestInfo | URL, init?: RequestInit) => {
    const url = String(input)
    if (init?.method === 'DELETE' || init?.method === 'POST') {
      return new Response('{}', { status: scenario.mutationStatus ?? 200 })
    }
    if (url === '/api/me/characters' && scenario.charactersStatus !== undefined) {
      return new Response('{}', { status: scenario.charactersStatus })
    }
    const body = responsesByUrl[url]
    return body === undefined
      ? new Response('{}', { status: 404 })
      : new Response(JSON.stringify(body), { status: 200 })
  }))
  const wrapper = mount(Characters, {
    global: {
      plugins: [pinia, createI18n({ legacy: false, locale, messages: { fr, en } })],
      stubs: { MainLayout: { template: '<div><slot /></div>' }, teleport: true },
    },
  })
  await flushPromises()
  return wrapper
}

async function openRemoveConfirmation(wrapper: Awaited<ReturnType<typeof mountCharacters>>, locale: TestLocale) {
  await wrapper.get(`[aria-label="${messageOf(locale, 'characters.removeCharacter')}"]`).trigger('click')
  await flushPromises()
}

async function openSetMainConfirmation(wrapper: Awaited<ReturnType<typeof mountCharacters>>, locale: TestLocale) {
  await wrapper.get(`[aria-label="${messageOf(locale, 'characters.setAsMain')}"]`).trigger('click')
  await flushPromises()
}

function confirmButton(wrapper: Awaited<ReturnType<typeof mountCharacters>>, locale: TestLocale, labelKey: string) {
  const label = messageOf(locale, labelKey)
  const button = wrapper.findAll('[role="alertdialog"] button').find(candidate => candidate.text() === label)
  if (!button) throw new Error(`no confirm button labelled ${label}`)
  return button
}

enableAutoUnmount(afterEach)

describe('Characters confirmations in the player language', () => {
  afterEach(() => {
    vi.unstubAllGlobals()
  })

  it.each(TEST_LOCALES)('asks to remove a character in %s inside a standard alert dialog', async locale => {
    const wrapper = await mountCharacters(locale)

    await openRemoveConfirmation(wrapper, locale)

    const dialog = wrapper.get('[role="alertdialog"]')
    expectOnlyLocaleTexts(dialog.text(), locale, [
      'characters.remove.title',
      'characters.remove.subtitle',
      'characters.remove.confirmLabel',
      'common.actions.cancel',
    ])
    expect(dialog.text()).toContain(messageOf(locale, 'characters.remove.message').replace('{name}', 'Doran Vex'))
  })

  it.each(TEST_LOCALES)('asks to set a main in %s and warns about the corporation change', async locale => {
    const wrapper = await mountCharacters(locale)

    await openSetMainConfirmation(wrapper, locale)

    const dialog = wrapper.get('[role="alertdialog"]')
    expectOnlyLocaleTexts(dialog.text(), locale, [
      'characters.setMain.title',
      'characters.setMain.subtitle',
      'characters.setMain.differentCorporation',
      'characters.setMain.confirmLabel',
      'common.actions.cancel',
    ])
    expect(dialog.text()).toContain(messageOf(locale, 'characters.setMain.message').replace('{name}', 'Doran Vex'))
  })

  it('does not warn about a corporation change when the new main shares the corporation', async () => {
    const wrapper = await mountCharacters('fr', { altCorporationId: SAME_CORPORATION_ID })

    await openSetMainConfirmation(wrapper, 'fr')

    expect(wrapper.get('[role="alertdialog"]').text()).not.toContain(messageOf('fr', 'characters.setMain.differentCorporation'))
  })

  it('removes the character on confirmation and closes the dialog', async () => {
    const wrapper = await mountCharacters('fr')
    await openRemoveConfirmation(wrapper, 'fr')

    await confirmButton(wrapper, 'fr', 'characters.remove.confirmLabel').trigger('click')
    await flushPromises()

    expect(wrapper.text()).not.toContain('Doran Vex')
    expect(wrapper.find('[role="alertdialog"]').exists()).toBe(false)
  })

  it('shows a French message when removing a character fails', async () => {
    const wrapper = await mountCharacters('fr', { mutationStatus: 500 })
    await openRemoveConfirmation(wrapper, 'fr')

    await confirmButton(wrapper, 'fr', 'characters.remove.confirmLabel').trigger('click')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe(messageOf('fr', 'characters.errors.deleteFailed'))
  })

  it('shows a French message when setting the main character fails', async () => {
    const wrapper = await mountCharacters('fr', { mutationStatus: 500 })
    await openSetMainConfirmation(wrapper, 'fr')

    await confirmButton(wrapper, 'fr', 'characters.setMain.confirmLabel').trigger('click')
    await flushPromises()

    expect(wrapper.get('[role="alert"]').text()).toBe(messageOf('fr', 'characters.errors.setMainFailed'))
  })

  it('shows a French message when the characters cannot be loaded', async () => {
    vi.spyOn(console, 'error').mockImplementation(() => undefined)
    const wrapper = await mountCharacters('fr', { charactersStatus: 500 })

    expect(wrapper.get('[role="alert"]').text()).toBe(messageOf('fr', 'characters.errors.loadFailed'))
  })
})
