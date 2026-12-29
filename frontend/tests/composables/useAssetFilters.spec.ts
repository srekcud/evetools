import { reactive } from 'vue'
import type { LocationQuery } from 'vue-router'
import { useAssetFilters } from '@/composables/useAssetFilters'
import { useAuthStore } from '@/stores/auth'
import type { User } from '@/types'
import { mountComposable } from './mountComposable'

const route = reactive<{ query: LocationQuery }>({ query: {} })
const replace = vi.fn()

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ replace })) as never,
}))

const USER_ID = 'user-1'
const MAIN_ID = 'char-main'
const ALT_ID = 'char-alt'

function mountFilters(query: LocationQuery = {}) {
  route.query = query
  const mounted = mountComposable(() => {
    const authStore = useAuthStore()
    authStore.user = {
      id: USER_ID,
      characters: [{ id: ALT_ID, isMain: false }, { id: MAIN_ID, isMain: true }],
    } as unknown as User
    const filters = useAssetFilters()
    filters.syncOwnerAndQuery()
    return filters
  })
  return mounted.result
}

describe('useAssetFilters', () => {
  beforeEach(() => {
    localStorage.clear()
    replace.mockClear()
  })

  it('starts from the filters carried by the URL', () => {
    const filters = mountFilters({ q: 'tritanium', system: 'Jita', view: 'corporation' })

    expect(filters.searchQuery.value).toBe('tritanium')
    expect(filters.selectedSolarSystem.value).toBe('Jita')
    expect(filters.viewMode.value).toBe('corporation')
  })

  it('resolves the owner to the main character when nothing else is known', () => {
    expect(mountFilters().selectedCharacterId.value).toBe(MAIN_ID)
  })

  it('prefers the character named in the URL when the user owns it', () => {
    expect(mountFilters({ character: ALT_ID }).selectedCharacterId.value).toBe(ALT_ID)
  })

  it('remembers the resolved character for the next visit', () => {
    mountFilters({ character: ALT_ID })

    expect(localStorage.getItem(`assetsLastCharacterId:${USER_ID}`)).toBe(ALT_ID)
  })

  it('writes the owner and the filters back to the URL', () => {
    mountFilters({ q: 'tritanium' })

    expect(replace).toHaveBeenLastCalledWith({ query: expect.objectContaining({ q: 'tritanium', character: MAIN_ID }) })
  })

  it('clears the search and the location, system and division filters', () => {
    const filters = mountFilters({ q: 'tritanium', system: 'Jita', location: 'Jita IV', division: 'Hangar 1' })

    filters.clearFilters()

    expect([filters.searchQuery.value, filters.selectedSolarSystem.value, filters.selectedLocation.value, filters.selectedDivision.value]).toEqual(['', '', '', ''])
  })
})
