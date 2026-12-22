import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { usePiCompanionChecksStore } from '@/stores/planetaryCompanionChecks'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'

const REFILL_STORAGE_KEY = 'piSupplyRefill'
const CHECKS_STORAGE_KEY = 'piCompanionChecks'
const CHARACTER_STORAGE_KEY = 'piCompanionCharacter'
const CHARACTER_ID = 2_119_100_002

function recalledRefill(stored: string): { days: number; roundingStep: number } {
  localStorage.setItem(REFILL_STORAGE_KEY, stored)
  setActivePinia(createPinia())
  const store = usePlanetarySupplyStore()
  return { days: Number(store.daysInput), roundingStep: store.roundingStep }
}

function recalledCharacter(stored: string): number | null {
  localStorage.setItem(CHARACTER_STORAGE_KEY, stored)
  setActivePinia(createPinia())
  return usePiCompanionStore().selectedCharacterId
}

describe('pi companion stored values', () => {
  it('falls back to the defaults for a rounding step or a duration out of range and a corrupted value, keeps only the text checks and recalls only a whole positive character id', async () => {
    expect(recalledRefill(JSON.stringify({ days: 3, roundingStep: 77 }))).toEqual({ days: 3, roundingStep: 0 })
    expect(recalledRefill(JSON.stringify({ days: 999, roundingStep: 1000 }))).toEqual({ days: 4, roundingStep: 1000 })
    expect(recalledRefill(JSON.stringify({ days: 90, roundingStep: 100 }))).toEqual({ days: 90, roundingStep: 100 })
    expect(recalledRefill('{not json')).toEqual({ days: 4, roundingStep: 0 })
    expect(recalledRefill('42')).toEqual({ days: 4, roundingStep: 0 })

    localStorage.setItem(CHECKS_STORAGE_KEY, JSON.stringify([1, 'a']))
    setActivePinia(createPinia())
    const checks = usePiCompanionChecksStore()
    expect([checks.isChecked('a'), checks.isChecked('1'), checks.checkedKeys.size]).toEqual([true, false, 1])

    localStorage.setItem(CHECKS_STORAGE_KEY, '{not json')
    setActivePinia(createPinia())
    expect(usePiCompanionChecksStore().checkedKeys.size).toBe(0)

    expect(['abc', '0', '1.5', '-3'].map(recalledCharacter)).toEqual([null, null, null, null])
    expect(recalledCharacter(String(CHARACTER_ID))).toBe(CHARACTER_ID)

    const store = usePiCompanionStore()
    store.selectedCharacterId = 2_119_100_004
    await nextTick()

    expect(localStorage.getItem(CHARACTER_STORAGE_KEY)).toBe('2119100004')
  })
})
