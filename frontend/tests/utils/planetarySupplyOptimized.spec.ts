import { buildSupplyGrid, planOptimizedLaunchpadRefill } from '@/utils/planetarySupply'
import {
  COOLANT,
  CONSUMER_ELECTRONICS,
  FERTILIZER,
  MECHANICAL_PARTS,
  WATER,
  feedOf,
  launchpadOf,
  referenceLaunchpad,
  secondLaunchpad,
  unknownCapacityLaunchpad,
} from '../planetarySupplyFixtures'

const DAYS = 4
const SHORT_DAYS = 2
const LONG_DAYS = 7
const NO_STEP = 0
const STEP_HUNDRED = 100
const STEP_THOUSAND = 1000
const CAPACITY_M3 = 10_000

function quantities(refill: { lines: { quantity: number }[] }): number[] {
  return refill.lines.map(line => line.quantity)
}

describe('planOptimizedLaunchpadRefill', () => {
  it('stops at the duration limit: 4 days with a step of 100 gives 11 600 each and 8 816 m3', () => {
    const refill = planOptimizedLaunchpadRefill(referenceLaunchpad(), DAYS, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([11_600, 11_600, 11_600, 11_600])
    expect(refill.fillVolumeM3).toBeCloseTo(8816, 6)
  })

  it('keeps 13 000 each when the capacity is the limit with a coarse step of 1 000 because 14 000 does not fit', () => {
    const refill = planOptimizedLaunchpadRefill(referenceLaunchpad(), LONG_DAYS, STEP_THOUSAND)

    expect(quantities(refill)).toEqual([13_000, 13_000, 13_000, 13_000])
    expect(refill.fillVolumeM3).toBeCloseTo(9880, 6)
  })

  it('adds the two steps of 100 left in the capacity to the first feeds: 13 200, 13 200, 13 100, 13 100 and 9 994 m3', () => {
    const refill = planOptimizedLaunchpadRefill(referenceLaunchpad(), LONG_DAYS, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([13_200, 13_200, 13_100, 13_100])
    expect(refill.lines.map(line => line.unroundedQuantity)).toEqual([13_158, 13_158, 13_158, 13_158])
    expect(refill.lines.map(line => line.rounding)).toEqual(['up', 'up', 'down', 'down'])
    expect(refill.fillVolumeM3).toBeCloseTo(9994, 6)
  })

  it('never brings less with a step of 100 than with a step of 1 000: 52 600 against 52 000', () => {
    const fine = planOptimizedLaunchpadRefill(referenceLaunchpad(), LONG_DAYS, STEP_HUNDRED)
    const coarse = planOptimizedLaunchpadRefill(referenceLaunchpad(), LONG_DAYS, STEP_THOUSAND)

    expect(quantities(fine).reduce((sum, quantity) => sum + quantity, 0)).toBe(52_600)
    expect(quantities(coarse).reduce((sum, quantity) => sum + quantity, 0)).toBe(52_000)
  })

  it('fills one unit at a time without rounding: 13 158, 13 158, 13 158, 13 157 and 9 999.89 m3', () => {
    const refill = planOptimizedLaunchpadRefill(referenceLaunchpad(), LONG_DAYS, NO_STEP)

    expect(quantities(refill)).toEqual([13_158, 13_158, 13_158, 13_157])
    expect(refill.fillVolumeM3).toBeCloseTo(9999.89, 6)
  })

  it('stops every feed at the maximum duration: 2 days gives 5 800 each because 5 900 would pass 2 days of autonomy', () => {
    const refill = planOptimizedLaunchpadRefill(referenceLaunchpad(), SHORT_DAYS, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([5_800, 5_800, 5_800, 5_800])
    expect(refill.fillVolumeM3).toBeCloseTo(4408, 6)
  })

  it('counts the projected stock of the first feed: 6 600 for it and 11 600 for the others', () => {
    const launchpad = referenceLaunchpad({
      feeds: [
        feedOf(COOLANT, { projectedStock: 5000 }),
        feedOf(MECHANICAL_PARTS),
        feedOf(CONSUMER_ELECTRONICS),
        feedOf(FERTILIZER),
      ],
    })

    const refill = planOptimizedLaunchpadRefill(launchpad, DAYS, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([6_600, 11_600, 11_600, 11_600])
    expect(refill.lines[0].unroundedQuantity).toBe(6_520)
    expect(refill.bringM3).toBeCloseTo(7866, 6)
    expect(refill.fillVolumeM3).toBeCloseTo(8816, 6)
  })

  it('brings nothing for a feed without consumption and never adds a step to it', () => {
    const launchpad = referenceLaunchpad({
      feeds: [
        feedOf(COOLANT),
        feedOf(MECHANICAL_PARTS),
        feedOf(CONSUMER_ELECTRONICS),
        feedOf(FERTILIZER, { dailyRate: 0, projectedStock: 300 }),
      ],
    })

    const refill = planOptimizedLaunchpadRefill(launchpad, DAYS, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([11_600, 11_600, 11_600, 0])
    expect(refill.fillVolumeM3).toBeCloseTo(6669, 6)
  })

  it('stays unknown without lines when the capacity or a feed volume is unknown', () => {
    const unknownCapacity = planOptimizedLaunchpadRefill(unknownCapacityLaunchpad(), DAYS, STEP_HUNDRED)
    const unknownVolume = planOptimizedLaunchpadRefill(
      referenceLaunchpad({ feeds: [feedOf(COOLANT, { volumePerUnit: null }), feedOf(MECHANICAL_PARTS)] }),
      DAYS,
      STEP_HUNDRED,
    )

    expect(unknownCapacity.status).toBe('unknown')
    expect(unknownCapacity.lines).toEqual([])
    expect(unknownCapacity.bringM3).toBeNull()
    expect(unknownVolume.status).toBe('unknown')
    expect(unknownVolume.lines).toEqual([])
    expect(unknownVolume.fillVolumeM3).toBeNull()
  })

  it('derives the days, the limit, the volume to bring and the fill volume from the capacity: 4.5687 days, limited, 9 994 m3 of 10 000', () => {
    const limited = planOptimizedLaunchpadRefill(referenceLaunchpad(), LONG_DAYS, STEP_HUNDRED)
    const unlimited = planOptimizedLaunchpadRefill(referenceLaunchpad(), DAYS, STEP_HUNDRED)

    expect(limited.status).toBe('known')
    expect(limited.capacityDays).toBeCloseTo(4.5687, 4)
    expect(limited.balancedDays).toBeCloseTo(4.5687, 4)
    expect(limited.limited).toBe(true)
    expect(limited.capacityM3).toBe(CAPACITY_M3)
    expect(limited.bringM3).toBeCloseTo(9994, 6)
    expect(limited.fillVolumeM3).toBeCloseTo(9994, 6)
    expect(limited.fillVolumeM3).toBeLessThanOrEqual(CAPACITY_M3)
    expect(limited.autonomyDays).toBeCloseTo(13_100 / 2880, 6)
    expect(unlimited.balancedDays).toBe(DAYS)
    expect(unlimited.limited).toBe(false)
  })
})

describe('planOptimizedLaunchpadRefill boundaries', () => {
  it('keeps 11 520 each and 8 755.2 m3 when the autonomy of every feed is exactly the 4 days maximum without rounding', () => {
    const refill = planOptimizedLaunchpadRefill(referenceLaunchpad(), DAYS, NO_STEP)

    expect(quantities(refill)).toEqual([11_520, 11_520, 11_520, 11_520])
    expect(refill.fillVolumeM3).toBeCloseTo(8755.2, 6)
  })

  it('reaches a capacity of 9 000 m3 exactly: 10 000 and 8 000 for two feeds of 900 per day at 0.5 m3', () => {
    const launchpad = launchpadOf({
      capacityM3: 9000,
      feeds: [
        feedOf(COOLANT, { dailyRate: 900, volumePerUnit: 0.5 }),
        feedOf(MECHANICAL_PARTS, { dailyRate: 900, volumePerUnit: 0.5 }),
      ],
    })

    const refill = planOptimizedLaunchpadRefill(launchpad, 20, 2000)

    expect(quantities(refill)).toEqual([10_000, 8000])
    expect(refill.fillVolumeM3).toBeCloseTo(9000, 6)
  })

  it('raises the feed with the lowest autonomy first: 500 and 500 when the stock of the second feed is 50', () => {
    const launchpad = launchpadOf({
      capacityM3: 1050,
      feeds: [
        feedOf(COOLANT, { dailyRate: 100, volumePerUnit: 1 }),
        feedOf(MECHANICAL_PARTS, { dailyRate: 100, volumePerUnit: 1, projectedStock: 50 }),
      ],
    })

    const refill = planOptimizedLaunchpadRefill(launchpad, 20, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([500, 500])
    expect(refill.fillVolumeM3).toBeCloseTo(1050, 6)
  })

  it('keeps raising the next feed when the feed with the lowest autonomy no longer fits: 500 and 100', () => {
    const launchpad = launchpadOf({
      capacityM3: 600,
      feeds: [
        feedOf(COOLANT, { dailyRate: 100, volumePerUnit: 1 }),
        feedOf(MECHANICAL_PARTS, { dailyRate: 10, volumePerUnit: 0.1, projectedStock: 60 }),
      ],
    })

    const refill = planOptimizedLaunchpadRefill(launchpad, 10, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([500, 100])
    expect(refill.fillVolumeM3).toBeCloseTo(516, 6)
  })

  it('never brings a negative quantity when the stock exceeds the need: 0 for 13 000 held and 100 for 11 500 held', () => {
    const covered = planOptimizedLaunchpadRefill(
      referenceLaunchpad({ feeds: [feedOf(COOLANT, { projectedStock: 13_000 }), feedOf(MECHANICAL_PARTS)] }),
      DAYS,
      STEP_HUNDRED,
    )
    const almostCovered = planOptimizedLaunchpadRefill(
      referenceLaunchpad({ feeds: [feedOf(COOLANT, { projectedStock: 11_500 }), feedOf(MECHANICAL_PARTS)] }),
      DAYS,
      STEP_HUNDRED,
    )

    expect(quantities(covered)).toEqual([0, 11_600])
    expect(almostCovered.lines[0].unroundedQuantity).toBe(20)
    expect(quantities(almostCovered)).toEqual([100, 11_600])
  })

  it('brings 0 for a feed without consumption and without stock, and 0 everywhere when no feed consumes', () => {
    const oneIdle = planOptimizedLaunchpadRefill(
      referenceLaunchpad({
        feeds: [feedOf(COOLANT), feedOf(MECHANICAL_PARTS), feedOf(FERTILIZER, { dailyRate: 0, projectedStock: 0 })],
      }),
      DAYS,
      STEP_HUNDRED,
    )
    const allIdle = planOptimizedLaunchpadRefill(
      referenceLaunchpad({
        feeds: [feedOf(COOLANT, { dailyRate: 0 }), feedOf(MECHANICAL_PARTS, { dailyRate: 0 })],
      }),
      DAYS,
      STEP_HUNDRED,
    )

    expect(quantities(oneIdle)).toEqual([11_600, 11_600, 0])
    expect(quantities(allIdle)).toEqual([0, 0])
    expect(allIdle.fillVolumeM3).toBe(0)
    expect(allIdle.autonomyDays).toBeNull()
  })
})

describe('buildSupplyGrid with the optimized refill', () => {
  const launchpads = () => [referenceLaunchpad(), secondLaunchpad(), unknownCapacityLaunchpad()]

  it('uses the optimized lines in the rows, the totals and the m3 to bring: 31 400 Coolant, 10 100 Water and 17 290 m3', () => {
    const grid = buildSupplyGrid(launchpads(), LONG_DAYS, STEP_HUNDRED, true)

    expect(grid.rows.map(row => quantities(row.refill))).toEqual([
      [13_200, 13_200, 13_100, 13_100],
      [18_200, 10_100],
      [],
    ])
    expect(grid.totals).toEqual([
      { typeId: COOLANT, quantity: 31_400 },
      { typeId: MECHANICAL_PARTS, quantity: 13_200 },
      { typeId: CONSUMER_ELECTRONICS, quantity: 13_100 },
      { typeId: FERTILIZER, quantity: 13_100 },
      { typeId: WATER, quantity: 10_100 },
    ])
    expect(grid.totalM3).toBeCloseTo(17_290, 6)
    expect(grid.excludedCount).toBe(1)
  })

  it('keeps the manual rule without the fourth argument: 13 100 each and 9 956 m3 for the reference launchpad', () => {
    const withoutArgument = buildSupplyGrid([referenceLaunchpad()], LONG_DAYS, STEP_HUNDRED)
    const withFalse = buildSupplyGrid([referenceLaunchpad()], LONG_DAYS, STEP_HUNDRED, false)

    expect(quantities(withoutArgument.rows[0].refill)).toEqual([13_100, 13_100, 13_100, 13_100])
    expect(withoutArgument.totalM3).toBeCloseTo(9956, 6)
    expect(withFalse).toEqual(withoutArgument)
  })
})
