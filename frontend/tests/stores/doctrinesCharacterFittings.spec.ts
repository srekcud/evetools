import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useDoctrinesStore } from '@/stores/industry/doctrines'
import { ARIA_FITTINGS, unreadableCharacter } from '../characterFittingsFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const CHARACTER_FITTINGS_PATH = '/industry/character-fittings'

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('doctrines store character fittings', () => {
  it('reads the saved fittings of every character with the status of each one', async () => {
    const characters = [ARIA_FITTINGS, unreadableCharacter('missing_scope')]
    vi.mocked(apiRequest).mockResolvedValue({ id: 'me', characters })
    const store = useDoctrinesStore()

    await store.fetchCharacterFittings()

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(CHARACTER_FITTINGS_PATH)
    expect({
      loading: store.characterFittingsLoading,
      error: store.characterFittingsError,
      characterFittings: store.characterFittings,
    }).toEqual({ loading: false, error: null, characterFittings: characters })
  })

  it('exposes the API error instead of a list without fittings when the characters cannot be read', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Fittings unavailable'))
    const store = useDoctrinesStore()

    await store.fetchCharacterFittings()

    expect({
      loading: store.characterFittingsLoading,
      error: store.characterFittingsError,
      characterFittings: store.characterFittings,
    }).toEqual({ loading: false, error: 'Fittings unavailable', characterFittings: [] })
  })
})
