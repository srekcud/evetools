import { pinDesignatorOf } from '@/utils/planetaryPinDesignator'

const PUBLISHED_PIN_ID = 1013025681175
const PUBLISHED_DESIGNATOR = 'QE-K4X'

describe('pinDesignatorOf', () => {
  it('gives the code the game shows for the published pin id', () => {
    expect(pinDesignatorOf(PUBLISHED_PIN_ID)).toBe(PUBLISHED_DESIGNATOR)
  })

  it('writes the five base 34 digits from the lowest, with a dash after the second', () => {
    expect(pinDesignatorOf(0)).toBe('11-111')
    expect(pinDesignatorOf(1)).toBe('21-111')
    expect(pinDesignatorOf(33)).toBe('Y1-111')
    expect(pinDesignatorOf(34)).toBe('12-111')
    expect(pinDesignatorOf(34 ** 2)).toBe('11-211')
    expect(pinDesignatorOf(34 ** 5)).toBe('11-111')
  })
})
