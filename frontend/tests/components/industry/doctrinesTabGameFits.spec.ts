import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import DoctrinesTab from '@/components/industry/DoctrinesTab.vue'
import { apiRequest } from '@/services/api'
import { useDoctrinesStore } from '@/stores/industry/doctrines'
import { ARIA_FITTINGS, BRANN_FITTINGS, CRUCIFIER_TACKLE_EFT, RIFTER_BRAWL_EFT } from '../../characterFittingsFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const CHARACTERS = [ARIA_FITTINGS, BRANN_FITTINGS]

describe('doctrines tab game fittings', () => {
  it('fills the paste area of the form with the EFT texts of the fittings used from the game', async () => {
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation(((endpoint: string) => {
      if (endpoint === '/industry/doctrines') return Promise.resolve([])
      if (endpoint === '/industry/character-fittings') return Promise.resolve({ id: 'me', characters: CHARACTERS })
      return new Promise(() => {})
    }) as never)
    setActivePinia(createPinia())
    useDoctrinesStore().characterFittings = CHARACTERS
    const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })
    const wrapper = mount(DoctrinesTab, { global: { plugins: [i18n] } })
    await flushPromises()

    const rows = wrapper.findAll('[data-testid="game-fit"]')
    const rowOf = (fitName: string) => rows.find(row => row.text().includes(fitName))
    await rowOf('Rifter brawl')?.get('[data-testid="game-fit-check"]').setValue(true)
    await rowOf('Crucifier tackle')?.get('[data-testid="game-fit-check"]').setValue(true)
    await wrapper.get('[data-testid="game-fits-use"]').trigger('click')

    expect((wrapper.get('[data-testid="doctrine-eft"]').element as HTMLTextAreaElement).value).toBe(`${RIFTER_BRAWL_EFT}\n\n${CRUCIFIER_TACKLE_EFT}`)
  })
})
