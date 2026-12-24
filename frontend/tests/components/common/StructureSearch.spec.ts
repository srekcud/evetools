import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import StructureSearch from '@/components/common/StructureSearch.vue'

enableAutoUnmount(afterEach)

interface FoundStructure {
  id: number
  name: string
}

const SEARCH_DEBOUNCE_MS = 300
const MIN_LENGTH = 3
const FIELD_LABEL = 'Search a structure'
const KEEPSTAR: FoundStructure = { id: 1001, name: 'C-J6MT - 1st Taj Mahgoon' }
const FORTIZAR: FoundStructure = { id: 1002, name: 'Jita IV - Moon 4 - Fortizar With A Very Long Name Indeed' }

beforeEach(() => {
  vi.useFakeTimers()
})

afterEach(() => {
  vi.useRealTimers()
})

function mountSearch(search: (query: string) => Promise<readonly FoundStructure[]>, locale: 'en' | 'fr' = 'en'): VueWrapper {
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  return mount(StructureSearch<FoundStructure>, {
    props: {
      search,
      itemKey: (item: FoundStructure) => item.id,
      itemLabel: (item: FoundStructure) => item.name,
      label: FIELD_LABEL,
      minLength: MIN_LENGTH,
    },
    global: { plugins: [i18n] },
  })
}

async function type(wrapper: VueWrapper, text: string): Promise<void> {
  await wrapper.get('input').setValue(text)
  await vi.advanceTimersByTimeAsync(SEARCH_DEBOUNCE_MS)
  await flushPromises()
}

async function press(wrapper: VueWrapper, key: string): Promise<void> {
  await wrapper.get('input').trigger('keydown', { key })
}

describe('StructureSearch', () => {
  it('does not search below the minimum length', async () => {
    const search = vi.fn().mockResolvedValue([KEEPSTAR])
    const wrapper = mountSearch(search)

    await type(wrapper, 'ab')

    expect(search).not.toHaveBeenCalled()
    expect(wrapper.findAll('[role="option"]')).toHaveLength(0)
  })

  it('lists the found structures as options, each with its full name as a title', async () => {
    const wrapper = mountSearch(vi.fn().mockResolvedValue([KEEPSTAR, FORTIZAR]))

    await type(wrapper, 'jita')

    const options = wrapper.findAll('[role="option"]')
    expect(options.map(option => option.text())).toEqual([KEEPSTAR.name, FORTIZAR.name])
    expect(options[1]?.find('[title]').attributes('title')).toBe(FORTIZAR.name)
    expect(wrapper.get('[role="status"]').text()).toBe('2 results')
  })

  it('chooses a structure with the arrow keys and Enter, then empties the field', async () => {
    const wrapper = mountSearch(vi.fn().mockResolvedValue([KEEPSTAR, FORTIZAR]))
    await type(wrapper, 'jita')

    await press(wrapper, 'ArrowDown')
    await press(wrapper, 'ArrowDown')
    await press(wrapper, 'Enter')

    expect(wrapper.emitted('select')).toEqual([[FORTIZAR]])
    expect((wrapper.get('input').element as HTMLInputElement).value).toBe('')
    expect(wrapper.findAll('[role="option"]')).toHaveLength(0)
  })

  it('chooses a structure on click', async () => {
    const wrapper = mountSearch(vi.fn().mockResolvedValue([KEEPSTAR, FORTIZAR]))
    await type(wrapper, 'jita')

    await wrapper.findAll('[role="option"]')[0]?.trigger('click')

    expect(wrapper.emitted('select')).toEqual([[KEEPSTAR]])
  })

  it('tells the player when the search fails instead of leaving an empty list', async () => {
    const wrapper = mountSearch(vi.fn().mockRejectedValue(new Error('Server error')))

    await type(wrapper, 'jita')

    expect(wrapper.get('[role="alert"]').text()).toBe('The structure search failed. Try again.')
    expect(wrapper.findAll('[role="option"]')).toHaveLength(0)
  })

  it('tells the player in French when the search fails', async () => {
    const wrapper = mountSearch(vi.fn().mockRejectedValue(new Error('Server error')), 'fr')

    await type(wrapper, 'jita')

    expect(wrapper.get('[role="alert"]').text()).toBe('La recherche de structure a échoué. Réessayez.')
  })

  it('clears the error as soon as a new search succeeds', async () => {
    const search = vi.fn().mockRejectedValueOnce(new Error('Server error')).mockResolvedValue([KEEPSTAR])
    const wrapper = mountSearch(search)
    await type(wrapper, 'jita')

    await type(wrapper, 'jitaa')

    expect(wrapper.find('[role="alert"]').exists()).toBe(false)
    expect(wrapper.findAll('[role="option"]')).toHaveLength(1)
  })
})
