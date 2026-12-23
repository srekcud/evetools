import {
  INTEL_COMPANION_WINDOW_SIZES,
  recallIntelCompanionSize,
  rememberIntelCompanionSize,
} from '@/intel/intelCompanionSize'

const STORAGE_KEY = 'intelCompanion.size'

beforeEach(() => {
  localStorage.clear()
})

afterEach(() => {
  vi.restoreAllMocks()
})

describe('intel companion window sizes', () => {
  it('sizes the bar at 1240 by 72, the compact window at 360 by 640 and the detail window at 520 by 760', () => {
    expect(INTEL_COMPANION_WINDOW_SIZES).toEqual({
      bar: { width: 1240, height: 72 },
      compact: { width: 360, height: 640 },
      detail: { width: 520, height: 760 },
    })
  })

  it('recalls the compact size by default, falls back to it for an unknown value or a storage that throws, and recalls a remembered size', () => {
    expect(recallIntelCompanionSize()).toBe('compact')

    localStorage.setItem(STORAGE_KEY, 'column')
    expect(recallIntelCompanionSize()).toBe('compact')

    rememberIntelCompanionSize('detail')
    expect(localStorage.getItem(STORAGE_KEY)).toBe('detail')
    expect(recallIntelCompanionSize()).toBe('detail')

    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('storage denied')
    })
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('storage denied')
    })

    expect(recallIntelCompanionSize()).toBe('compact')
    expect(() => rememberIntelCompanionSize('bar')).not.toThrow()
  })
})
