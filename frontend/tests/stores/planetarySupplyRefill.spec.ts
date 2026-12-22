import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'

const REFILL_STORAGE_KEY = 'piSupplyRefill'

function storedRefill(): unknown {
  return JSON.parse(localStorage.getItem(REFILL_STORAGE_KEY) ?? 'null')
}

function freshStore() {
  setActivePinia(createPinia())
  return usePlanetarySupplyStore()
}

describe('planetary supply refill settings', () => {
  it('reads the stored duration and rounding step in a new Pinia and falls back to the defaults for a stored duration of 0 (A9)', () => {
    localStorage.setItem(REFILL_STORAGE_KEY, JSON.stringify({ days: 6, roundingStep: 100 }))

    const restored = freshStore()

    expect({ days: Number(restored.daysInput), roundingStep: restored.roundingStep }).toEqual({ days: 6, roundingStep: 100 })

    localStorage.setItem(REFILL_STORAGE_KEY, JSON.stringify({ days: 0 }))

    const fallback = freshStore()

    expect({ days: Number(fallback.daysInput), roundingStep: fallback.roundingStep }).toEqual({ days: 4, roundingStep: 0 })
  })

  it('writes the duration and the rounding step when they change and does not write an invalid duration', async () => {
    const store = freshStore()

    store.daysInput = '7'
    store.roundingStep = 1000
    await nextTick()

    expect(storedRefill()).toEqual({ days: 7, roundingStep: 1000 })

    store.daysInput = '0'
    await nextTick()

    expect(storedRefill()).toEqual({ days: 7, roundingStep: 1000 })

    store.roundingStep = 100
    await nextTick()

    expect(storedRefill()).toEqual({ days: 7, roundingStep: 100 })
  })
})
