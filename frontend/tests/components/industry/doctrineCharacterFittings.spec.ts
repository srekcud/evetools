import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import DoctrineCharacterFittings from '@/components/industry/DoctrineCharacterFittings.vue'
import { apiRequest } from '@/services/api'
import { useDoctrinesStore } from '@/stores/industry/doctrines'
import { expectedMessage } from '../../expectedMessage'
import { TEST_LOCALES, type TestLocale } from '../../localeTexts'
import {
  ARIA_FITTINGS,
  BRANN_FITTINGS,
  CLEO_WITHOUT_FITTING,
  CRUCIFIER_TACKLE_EFT,
  MERLIN_BLASTER_EFT,
  RIFTER_BRAWL_EFT,
  unreadableCharacter,
  type CharacterFittingsFixture,
  type CharacterFittingsStatusFixture,
} from '../../characterFittingsFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const GAME_FITS = 'industry.doctrines.gameFits'
const CHARACTER_BLOCKS = '[data-testid="game-fits-character"]'
const STATUS_MESSAGE = '[data-testid="game-fits-status"]'
const FIT_ROWS = '[data-testid="game-fit"]'
const FIT_CHECKBOX = '[data-testid="game-fit-check"]'
const USE_BUTTON = '[data-testid="game-fits-use"]'
const LOAD_ERROR = '[data-testid="game-fits-error"]'

const UNREADABLE_STATUSES: CharacterFittingsStatusFixture[] = [
  'missing_token',
  'authentication_required',
  'missing_scope',
  'esi_rate_limited',
  'esi_unavailable',
  'esi_error',
]

async function mountPanel(characters: CharacterFittingsFixture[], locale: TestLocale = 'en', loadError: string | null = null): Promise<VueWrapper> {
  vi.mocked(apiRequest).mockReset()
  if (loadError === null) vi.mocked(apiRequest).mockResolvedValue({ id: 'me', characters })
  else vi.mocked(apiRequest).mockRejectedValue(new Error(loadError))
  setActivePinia(createPinia())
  const store = useDoctrinesStore()
  store.characterFittings = characters
  store.characterFittingsError = loadError
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(DoctrineCharacterFittings, { global: { plugins: [i18n] } })
  await flushPromises()
  return wrapper
}

function blockOf(wrapper: VueWrapper, characterName: string) {
  const block = wrapper.findAll(CHARACTER_BLOCKS).find(candidate => candidate.text().includes(characterName))
  if (block === undefined) throw new Error(`no block for ${characterName}`)
  return block
}

async function check(wrapper: VueWrapper, fitName: string): Promise<void> {
  const row = wrapper.findAll(FIT_ROWS).find(candidate => candidate.text().includes(fitName))
  if (row === undefined) throw new Error(`no fit row for ${fitName}`)
  await row.get(FIT_CHECKBOX).setValue(true)
}

describe('doctrine character fittings', () => {
  it.each(UNREADABLE_STATUSES)('says why a character with the status %s has no fitting to offer, in both languages', async (status) => {
    for (const locale of TEST_LOCALES) {
      const wrapper = await mountPanel([unreadableCharacter(status)], locale)

      expect(blockOf(wrapper, 'Dora Lind').get(STATUS_MESSAGE).text(), `${status} ${locale}`).toBe(expectedMessage(locale, `${GAME_FITS}.status.${status}`))
      expect(wrapper.findAll(FIT_ROWS)).toHaveLength(0)
      wrapper.unmount()
    }
  })

  it.each<CharacterFittingsStatusFixture>(['missing_scope', 'authentication_required'])('asks to reconnect the character with the status %s and never says it has no saved fitting', async (status) => {
    const expectedWording: Record<TestLocale, RegExp> = { en: /reconnect/i, fr: /reconnect|reconnexion/i }
    for (const locale of TEST_LOCALES) {
      const wrapper = await mountPanel([unreadableCharacter(status)], locale)

      const message = blockOf(wrapper, 'Dora Lind').get(STATUS_MESSAGE).text()

      expect(message, `${status} ${locale}`).toMatch(expectedWording[locale])
      expect(message).not.toBe(expectedMessage(locale, `${GAME_FITS}.noFits`))
      wrapper.unmount()
    }
  })

  it('says that a character read without any fitting has no saved fitting, in both languages', async () => {
    for (const locale of TEST_LOCALES) {
      const wrapper = await mountPanel([CLEO_WITHOUT_FITTING], locale)

      expect(blockOf(wrapper, 'Cleo Vance').get(STATUS_MESSAGE).text(), locale).toBe(expectedMessage(locale, `${GAME_FITS}.noFits`))
      wrapper.unmount()
    }
  })

  it('lists the fittings of a character read with their name and their hull', async () => {
    const wrapper = await mountPanel([ARIA_FITTINGS])

    const rows = blockOf(wrapper, 'Aria Solberg').findAll(FIT_ROWS).map(row => row.text())

    expect(rows).toEqual([
      expect.stringMatching(/Rifter brawl.*Rifter|Rifter.*Rifter brawl/),
      expect.stringMatching(/Merlin blaster.*Merlin|Merlin.*Merlin blaster/),
    ])
    expect(blockOf(wrapper, 'Aria Solberg').find(STATUS_MESSAGE).exists()).toBe(false)
  })

  it('emits the EFT texts of the checked fittings joined by a blank line, in the order of the list', async () => {
    const wrapper = await mountPanel([ARIA_FITTINGS, BRANN_FITTINGS])

    await check(wrapper, 'Crucifier tackle')
    await check(wrapper, 'Rifter brawl')
    await wrapper.get(USE_BUTTON).trigger('click')

    expect(wrapper.emitted('use')).toEqual([[`${RIFTER_BRAWL_EFT}\n\n${CRUCIFIER_TACKLE_EFT}`]])
  })

  it('emits only the checked fitting and nothing when no fitting is checked', async () => {
    const wrapper = await mountPanel([ARIA_FITTINGS])

    await wrapper.get(USE_BUTTON).trigger('click')
    expect(wrapper.emitted('use')).toBeUndefined()

    await check(wrapper, 'Merlin blaster')
    await wrapper.get(USE_BUTTON).trigger('click')
    expect(wrapper.emitted('use')).toEqual([[MERLIN_BLASTER_EFT]])
  })

  it('shows the error of the server instead of a character list when the fittings cannot be read', async () => {
    const wrapper = await mountPanel([], 'en', 'Fittings unavailable')

    expect(wrapper.get(LOAD_ERROR).text()).toContain('Fittings unavailable')
    expect(wrapper.findAll(CHARACTER_BLOCKS)).toHaveLength(0)
    expect(wrapper.text()).not.toContain(expectedMessage('en', `${GAME_FITS}.noFits`))
  })
})
