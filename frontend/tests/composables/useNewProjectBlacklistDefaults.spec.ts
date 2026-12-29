import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useNewProjectBlacklistDefaults } from '@/composables/useNewProjectBlacklistDefaults'
import { apiRequest } from '@/services/api'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SETTINGS = {
  categories: [
    { key: 'fuel_blocks', label: 'Fuel Blocks', groupIds: [1136], blacklisted: true, partiallyBlacklisted: false },
    { key: 'tools', label: 'Tools', groupIds: [332], blacklisted: false, partiallyBlacklisted: false },
  ],
  groupIds: [],
  items: [],
  excludeInvention: true,
}

function mountDefaults(excludesInventionChosen = false) {
  const excludesInvention = ref(false)
  const { result } = mountComposable(() => useNewProjectBlacklistDefaults(excludesInvention, ref(excludesInventionChosen)))
  return { excludesInvention, defaults: result }
}

function checkedIds(defaults: ReturnType<typeof mountDefaults>['defaults']): string[] {
  return defaults.blacklistCategories.value.filter(category => category.checked).map(category => category.id)
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('useNewProjectBlacklistDefaults', () => {
  it('checks the categories blacklisted in the settings and follows the invention default', async () => {
    vi.mocked(apiRequest).mockResolvedValue(SETTINGS)
    const { excludesInvention, defaults } = mountDefaults()

    await defaults.applyBlacklistDefaults()

    expect(checkedIds(defaults)).toEqual(['fuel_blocks'])
    expect(excludesInvention.value).toBe(true)
    expect(defaults.blacklistDefaultsUnavailable.value).toBe(false)
  })

  it('keeps the invention choice already made by the user', async () => {
    vi.mocked(apiRequest).mockResolvedValue(SETTINGS)
    const { excludesInvention, defaults } = mountDefaults(true)

    await defaults.applyBlacklistDefaults()

    expect(excludesInvention.value).toBe(false)
  })

  it('flags the defaults as unavailable when the settings cannot be read', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('offline'))
    const { defaults } = mountDefaults()

    await defaults.applyBlacklistDefaults()
    await flushPromises()

    expect(defaults.blacklistDefaultsUnavailable.value).toBe(true)
    expect(checkedIds(defaults)).toEqual([])
  })

  it('unchecks every category on reset', async () => {
    vi.mocked(apiRequest).mockResolvedValue(SETTINGS)
    const { defaults } = mountDefaults()
    await defaults.applyBlacklistDefaults()

    defaults.reset()

    expect(checkedIds(defaults)).toEqual([])
  })
})
