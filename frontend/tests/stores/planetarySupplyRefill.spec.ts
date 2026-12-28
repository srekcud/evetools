import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { nextTick } from 'vue'
import { apiRequest } from '@/services/api'
import { SUPPLY_REFILL_SAVE_DELAY_MS, usePlanetarySupplyStore } from '@/stores/planetarySupply'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const LEGACY_STORAGE_KEY = 'piSupplyRefill'
const SETTINGS_ENDPOINT = '/planetary/settings'

interface StoredRefill {
  supplyDays: number
  supplyRoundingStep: number
  supplyOptimized: boolean
}

const DEFAULT_REFILL: StoredRefill = { supplyDays: 4, supplyRoundingStep: 0, supplyOptimized: false }

let serverRefill: StoredRefill
let failPatch: boolean

function patchBodies(): unknown[] {
  return vi.mocked(apiRequest).mock.calls
    .filter(([endpoint, options]) => endpoint === SETTINGS_ENDPOINT && options?.method === 'PATCH')
    .map(([, options]) => JSON.parse(String(options?.body)))
}

function freshStore() {
  setActivePinia(createPinia())
  return usePlanetarySupplyStore()
}

function refillOf(store: ReturnType<typeof usePlanetarySupplyStore>) {
  return { days: Number(store.daysInput), roundingStep: store.roundingStep, optimized: store.optimized }
}

async function waitForSave(): Promise<void> {
  await nextTick()
  vi.advanceTimersByTime(SUPPLY_REFILL_SAVE_DELAY_MS)
  await flushPromises()
}

beforeEach(() => {
  vi.useFakeTimers()
  localStorage.clear()
  serverRefill = { ...DEFAULT_REFILL }
  failPatch = false
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string, options?: RequestInit) => {
    if (endpoint !== SETTINGS_ENDPOINT) return new Promise(() => {})
    if (options?.method === 'PATCH') {
      if (failPatch) return Promise.reject(new Error('refused'))
      serverRefill = { ...serverRefill, ...JSON.parse(String(options.body)) }
    }
    return Promise.resolve({ ...serverRefill })
  })
})

afterEach(() => {
  vi.useRealTimers()
})

describe('planetary supply refill settings saved per account (#1875)', () => {
  it('shows four days, no rounding and Optimize off before and after loading the settings of a new account', async () => {
    const store = freshStore()

    expect(refillOf(store)).toEqual({ days: 4, roundingStep: 0, optimized: false })

    await store.loadRefill()

    expect(refillOf(store)).toEqual({ days: 4, roundingStep: 0, optimized: false })
    expect(patchBodies()).toEqual([])
  })

  it('reads the days, the rounding step and Optimize stored on the account', async () => {
    serverRefill = { supplyDays: 6.5, supplyRoundingStep: 1000, supplyOptimized: true }
    const store = freshStore()

    await store.loadRefill()

    expect(refillOf(store)).toEqual({ days: 6.5, roundingStep: 1000, optimized: true })
  })

  it('saves each change once after the delay, keeping the last valid duration', async () => {
    const store = freshStore()
    await store.loadRefill()

    store.daysInput = '1'
    await nextTick()
    store.daysInput = '12'
    store.roundingStep = 100
    store.optimized = true
    await waitForSave()

    expect(patchBodies()).toEqual([{ supplyDays: 12, supplyRoundingStep: 100, supplyOptimized: true }])

    store.daysInput = '0'
    await waitForSave()

    expect(patchBodies()).toHaveLength(1)

    store.roundingStep = 1000
    await waitForSave()

    expect(patchBodies()).toEqual([
      { supplyDays: 12, supplyRoundingStep: 100, supplyOptimized: true },
      { supplyDays: 12, supplyRoundingStep: 1000, supplyOptimized: true },
    ])
  })

  it('does not save anything changed before the settings of the account are read', async () => {
    const store = freshStore()

    store.roundingStep = 1000
    await waitForSave()

    expect(patchBodies()).toEqual([])
  })

  it('reads the settings once for the tab and the companion', async () => {
    const store = freshStore()

    await Promise.all([store.loadRefill(), store.loadRefill()])

    expect(vi.mocked(apiRequest).mock.calls.filter(([endpoint]) => endpoint === SETTINGS_ENDPOINT)).toHaveLength(1)
  })

  it('moves the values of the browser to the account on first load, then removes the browser key', async () => {
    serverRefill = { supplyDays: 4, supplyRoundingStep: 0, supplyOptimized: true }
    localStorage.setItem(LEGACY_STORAGE_KEY, JSON.stringify({ days: 6, roundingStep: 100 }))
    const store = freshStore()

    await store.loadRefill()

    expect(refillOf(store)).toEqual({ days: 6, roundingStep: 100, optimized: true })
    expect(patchBodies()).toEqual([{ supplyDays: 6, supplyRoundingStep: 100, supplyOptimized: true }])
    expect(localStorage.getItem(LEGACY_STORAGE_KEY)).toBeNull()
  })

  it('keeps the account value for an invalid browser value and removes the browser key without saving', async () => {
    serverRefill = { supplyDays: 9, supplyRoundingStep: 1000, supplyOptimized: false }
    localStorage.setItem(LEGACY_STORAGE_KEY, JSON.stringify({ days: 0, roundingStep: 7 }))
    const store = freshStore()

    await store.loadRefill()

    expect(refillOf(store)).toEqual({ days: 9, roundingStep: 1000, optimized: false })
    expect(patchBodies()).toEqual([])
    expect(localStorage.getItem(LEGACY_STORAGE_KEY)).toBeNull()
  })

  it.each(['{not json', '42', JSON.stringify({ days: 999, roundingStep: 77 })])('removes a corrupted browser value %s without changing the account', async stored => {
    serverRefill = { supplyDays: 5, supplyRoundingStep: 100, supplyOptimized: true }
    localStorage.setItem(LEGACY_STORAGE_KEY, stored)
    const store = freshStore()

    await store.loadRefill()

    expect(refillOf(store)).toEqual({ days: 5, roundingStep: 100, optimized: true })
    expect(patchBodies()).toEqual([])
    expect(localStorage.getItem(LEGACY_STORAGE_KEY)).toBeNull()
  })

  it('keeps the browser key and shows an error when the migrated values cannot be saved', async () => {
    failPatch = true
    localStorage.setItem(LEGACY_STORAGE_KEY, JSON.stringify({ days: 6, roundingStep: 100 }))
    const store = freshStore()

    await store.loadRefill()

    expect(localStorage.getItem(LEGACY_STORAGE_KEY)).not.toBeNull()
    expect(store.refillError).toBe('Your refill settings could not be saved.')
  })

  it('shows an error and keeps the defaults when the settings cannot be read, then reads them again on the next load', async () => {
    vi.mocked(apiRequest).mockRejectedValueOnce(new Error('down'))
    const store = freshStore()

    await store.loadRefill()

    expect(store.refillError).toBe('Your refill settings could not be loaded, the defaults are shown.')
    expect(refillOf(store)).toEqual({ days: 4, roundingStep: 0, optimized: false })

    serverRefill = { supplyDays: 3, supplyRoundingStep: 100, supplyOptimized: false }
    await store.loadRefill()

    expect(store.refillError).toBeNull()
    expect(refillOf(store)).toEqual({ days: 3, roundingStep: 100, optimized: false })
  })
})
