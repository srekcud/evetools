import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { useIntelCompanionStore } from '@/stores/intelCompanion'

const CHARACTER_KEY = 'intelCompanionCharacter'
const RANGE_KEY = 'intelCompanionRange'
const CHARACTER_ID = 2_119_100_004

function freshStore(): ReturnType<typeof useIntelCompanionStore> {
  setActivePinia(createPinia())
  return useIntelCompanionStore()
}

beforeEach(() => {
  localStorage.clear()
})

describe('intel companion store', () => {
  it('opens and closes the companion, closed at first', () => {
    const store = freshStore()
    expect(store.isOpen).toBe(false)

    store.open()
    expect(store.isOpen).toBe(true)

    store.close()
    expect(store.isOpen).toBe(false)
  })

  it('remembers the selected character, recalls only a whole positive id and forgets a cleared selection', async () => {
    expect(freshStore().selectedCharacterId).toBeNull()

    localStorage.setItem(CHARACTER_KEY, String(CHARACTER_ID))
    const store = freshStore()
    expect(store.selectedCharacterId).toBe(CHARACTER_ID)

    store.selectedCharacterId = 2_119_100_007
    await nextTick()
    expect(localStorage.getItem(CHARACTER_KEY)).toBe('2119100007')

    store.selectedCharacterId = null
    await nextTick()
    expect(localStorage.getItem(CHARACTER_KEY)).toBeNull()

    const recalled = ['abc', '0', '1.5', '-3'].map(stored => {
      localStorage.setItem(CHARACTER_KEY, stored)
      return freshStore().selectedCharacterId
    })
    expect(recalled).toEqual([null, null, null, null])
  })

  it('defaults the range to 3 jumps, remembers 2, 5 and 8, and ignores a stored value that is not an allowed range', async () => {
    expect(freshStore().rangeJumps).toBe(3)

    const recalled = ['2', '5', '8', '3', '4', '0', '10', 'abc', '5.5'].map(stored => {
      localStorage.setItem(RANGE_KEY, stored)
      return freshStore().rangeJumps
    })
    expect(recalled).toEqual([2, 5, 8, 3, 3, 3, 3, 3, 3])

    localStorage.clear()
    const store = freshStore()
    store.rangeJumps = 8
    await nextTick()
    expect(localStorage.getItem(RANGE_KEY)).toBe('8')
  })
})
