import { flushPromises } from '@vue/test-utils'
import { isValidLineRentalRate, useNewProjectLineRental } from '@/composables/useNewProjectLineRental'
import { apiRequest } from '@/services/api'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PLAYER_RATES = {
  component_t1: 250,
  module_t1: 10_000,
  ship_t1: 100_000,
  module_t2: 100_000,
  ship_t2: 2_500_000,
  capital_t1: 25_000,
  capital_t2: 125_000,
  location_factor: 1_000_000,
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('useNewProjectLineRental', () => {
  it('loads the player rates the first time the override is opened', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'rates', rates: PLAYER_RATES })
    const { result: lineRental } = mountComposable(() => useNewProjectLineRental())

    lineRental.toggleLineRentalOverride()
    await flushPromises()

    expect(lineRental.showLineRentalOverride.value).toBe(true)
    expect(lineRental.lineRentalRates.value).toHaveLength(8)
    expect(lineRental.lineRentalRates.value.find(rate => rate.key === 'ship_t2')?.value).toBe(2_500_000)
    expect(lineRental.lineRentalUnavailable.value).toBe(false)
  })

  it('flags the rates as unavailable when one category is missing', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'rates', rates: { component_t1: 250 } })
    const { result: lineRental } = mountComposable(() => useNewProjectLineRental())

    lineRental.toggleLineRentalOverride()
    await flushPromises()

    expect(lineRental.lineRentalRates.value).toEqual([])
    expect(lineRental.lineRentalUnavailable.value).toBe(true)
  })

  it('does not reload the rates once they were edited', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'rates', rates: PLAYER_RATES })
    const { result: lineRental } = mountComposable(() => useNewProjectLineRental())
    lineRental.lineRentalEdited.value = true

    lineRental.toggleLineRentalOverride()
    await flushPromises()

    expect(apiRequest).not.toHaveBeenCalled()
  })

  it('detects an invalid rate and resets the state', async () => {
    vi.mocked(apiRequest).mockResolvedValue({ id: 'rates', rates: PLAYER_RATES })
    const { result: lineRental } = mountComposable(() => useNewProjectLineRental())
    lineRental.toggleLineRentalOverride()
    await flushPromises()

    lineRental.lineRentalRates.value[0].value = -1
    expect(lineRental.hasInvalidLineRentalRate.value).toBe(true)

    lineRental.reset()
    expect(lineRental.lineRentalRates.value).toEqual([])
    expect(lineRental.showLineRentalOverride.value).toBe(false)
  })

  it('accepts only finite non-negative numbers as a rate', () => {
    expect([0, 250, -1, Number.NaN, '12', null].map(isValidLineRentalRate)).toEqual([true, true, false, false, false, false])
  })
})
