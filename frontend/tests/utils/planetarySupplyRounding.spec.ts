import { SUPPLY_ROUNDING_STEPS, buildSupplyGrid, planLaunchpadRefill, planStockTransfers } from '@/utils/planetarySupply'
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
import { ALPHA, BRAVO, X, Y, referenceHolders, transferLaunchpads } from '../planetarySupplyTransferFixtures'

const DAYS = 4
const LONG_DAYS = 7
const STEP_HUNDRED = 100
const STEP_THOUSAND = 1000

function quantities(refill: { lines: { quantity: number }[] }): number[] {
  return refill.lines.map(line => line.quantity)
}

function roundings(refill: { lines: { rounding: string }[] }): string[] {
  return refill.lines.map(line => line.rounding)
}

describe('SUPPLY_ROUNDING_STEPS', () => {
  it('offers no rounding, 100 and 1000', () => {
    expect(SUPPLY_ROUNDING_STEPS).toEqual([0, 100, 1000])
  })
})

describe('planLaunchpadRefill without rounding step', () => {
  it('keeps the unrounded quantities and details each line with its daily rate, projected stock and fill volume', () => {
    const refill = planLaunchpadRefill(referenceLaunchpad(), DAYS)

    expect(refill.lines).toEqual([COOLANT, MECHANICAL_PARTS, CONSUMER_ELECTRONICS, FERTILIZER].map(typeId => ({
      typeId,
      quantity: 11_520,
      dailyRate: 2880,
      projectedStock: 0,
      unroundedQuantity: 11_520,
      rounding: 'none',
    })))
    expect(refill.fillVolumeM3).toBeCloseTo(8755.2, 6)
    expect(refill.capacityM3).toBe(10_000)
    expect(planLaunchpadRefill(referenceLaunchpad(), DAYS, 0)).toEqual(refill)
  })
})

describe('planLaunchpadRefill with a rounding step', () => {
  it('raises 11 520 to 11 600 with a step of 100 because 8 816 m3 fits the 10 000 m3 capacity', () => {
    const refill = planLaunchpadRefill(referenceLaunchpad(), DAYS, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([11_600, 11_600, 11_600, 11_600])
    expect(roundings(refill)).toEqual(['up', 'up', 'up', 'up'])
    expect(refill.lines.map(line => line.unroundedQuantity)).toEqual([11_520, 11_520, 11_520, 11_520])
    expect(refill.bringM3).toBeCloseTo(8816, 6)
    expect(refill.fillVolumeM3).toBeCloseTo(8816, 6)
  })

  it('raises 11 520 to 12 000 with a step of 1 000 and derives 9 120 m3 to bring and an autonomy of 4.1667 days', () => {
    const refill = planLaunchpadRefill(referenceLaunchpad(), DAYS, STEP_THOUSAND)

    expect(quantities(refill)).toEqual([12_000, 12_000, 12_000, 12_000])
    expect(roundings(refill)).toEqual(['up', 'up', 'up', 'up'])
    expect(refill.bringM3).toBeCloseTo(9120, 6)
    expect(refill.autonomyDays).toBeCloseTo(4.1667, 4)
    expect(refill.limited).toBe(false)
  })

  it('lowers every line to 13 000 when raising 13 158 to 14 000 would reach 10 640 m3 over the 10 000 m3 capacity', () => {
    const refill = planLaunchpadRefill(referenceLaunchpad(), LONG_DAYS, STEP_THOUSAND)

    expect(quantities(refill)).toEqual([13_000, 13_000, 13_000, 13_000])
    expect(roundings(refill)).toEqual(['down', 'down', 'down', 'down'])
    expect(refill.lines.map(line => line.unroundedQuantity)).toEqual([13_158, 13_158, 13_158, 13_158])
    expect(refill.bringM3).toBeCloseTo(9880, 6)
    expect(refill.fillVolumeM3).toBeCloseTo(9880, 6)
    expect(refill.balancedDays).toBeCloseTo(4.5687, 4)
    expect(refill.capacityDays).toBeCloseTo(4.5687, 4)
    expect(refill.limited).toBe(true)
    expect(refill.autonomyDays).toBeCloseTo(4.5139, 4)
  })

  it('keeps a multiple of the step and a covered need at zero while raising the other line, the decision staying per launchpad', () => {
    const launchpad = referenceLaunchpad({
      feeds: [
        feedOf(COOLANT, { projectedStock: 520 }),
        feedOf(MECHANICAL_PARTS, { projectedStock: 12_000 }),
        feedOf(FERTILIZER),
      ],
    })

    const refill = planLaunchpadRefill(launchpad, DAYS, STEP_THOUSAND)

    expect(quantities(refill)).toEqual([11_000, 0, 12_000])
    expect(roundings(refill)).toEqual(['none', 'none', 'up'])
    expect(refill.lines.map(line => line.projectedStock)).toEqual([520, 12_000, 0])
    expect(refill.fillVolumeM3).toBeCloseTo(6748.8, 6)
  })

  it('deducts the projected stock before rounding up: 9 520 becomes 9 600 and 5 760 becomes 5 800', () => {
    const launchpad = launchpadOf({
      feeds: [
        feedOf(COOLANT, { projectedStock: 2000 }),
        feedOf(WATER, { dailyRate: 1440, volumePerUnit: 0.38 }),
      ],
    })

    const refill = planLaunchpadRefill(launchpad, DAYS, STEP_HUNDRED)

    expect(quantities(refill)).toEqual([9600, 5800])
    expect(refill.lines.map(line => line.unroundedQuantity)).toEqual([9520, 5760])
    expect(refill.lines.map(line => line.dailyRate)).toEqual([2880, 1440])
    expect(refill.bringM3).toBeCloseTo(4028, 6)
    expect(refill.autonomyDays).toBeCloseTo(4.0278, 4)
  })

  it('lowers a need of 60 to 0 marked down with a step of 1 000 when 1 000 would exceed the 500 m3 capacity, keeping a covered line at 0 unmarked', () => {
    const launchpad = launchpadOf({
      capacityM3: 500,
      feeds: [
        feedOf(COOLANT, { dailyRate: 30, volumePerUnit: 1 }),
        feedOf(WATER, { dailyRate: 10, volumePerUnit: 1, projectedStock: 100 }),
      ],
    })

    const refill = planLaunchpadRefill(launchpad, 2, STEP_THOUSAND)

    expect(quantities(refill)).toEqual([0, 0])
    expect(roundings(refill)).toEqual(['down', 'none'])
    expect(refill.lines.map(line => line.unroundedQuantity)).toEqual([60, 0])
    expect(refill.bringM3).toBe(0)
    expect(refill.fillVolumeM3).toBe(100)
    expect(refill.capacityM3).toBe(500)
    expect(refill.autonomyDays).toBe(0)
  })

  it('rounds nothing and exposes no fill volume nor capacity when the launchpad capacity is unknown', () => {
    const refill = planLaunchpadRefill(unknownCapacityLaunchpad(), DAYS, STEP_THOUSAND)

    expect(refill.status).toBe('unknown')
    expect(refill.lines).toEqual([])
    expect(refill.bringM3).toBeNull()
    expect(refill.fillVolumeM3).toBeNull()
    expect(refill.capacityM3).toBeNull()
  })
})

describe('buildSupplyGrid with a rounding step', () => {
  it('totals the rounded quantities and the rounded m3 of the known launchpads only', () => {
    const grid = buildSupplyGrid([referenceLaunchpad(), secondLaunchpad(), unknownCapacityLaunchpad()], DAYS, STEP_HUNDRED)

    expect(grid.totals).toEqual([
      { typeId: COOLANT, quantity: 21_200 },
      { typeId: MECHANICAL_PARTS, quantity: 11_600 },
      { typeId: CONSUMER_ELECTRONICS, quantity: 11_600 },
      { typeId: FERTILIZER, quantity: 11_600 },
      { typeId: WATER, quantity: 5800 },
    ])
    expect(grid.totalM3).toBeCloseTo(12_844, 6)
    expect(grid.excludedCount).toBe(1)
  })
})

describe('planStockTransfers with a rounding step', () => {
  it('needs the rounded quantities: Alpha 2 000 X and 1 000 Y, Bravo 1 000 X, minus what each holds', () => {
    const plan = planStockTransfers(transferLaunchpads(), DAYS, referenceHolders(), STEP_THOUSAND)

    expect(plan.recipients.map(recipient => [
      recipient.characterId,
      recipient.lines.map(line => [line.typeId, line.need, line.transfer, line.volumeM3]),
      recipient.totalM3,
    ])).toEqual([
      [ALPHA.characterId, [[X, 2000, 1700, 1275], [Y, 1000, 1000, 750]], 2025],
      [BRAVO.characterId, [[X, 1000, 1000, 750]], 750],
    ])
  })
})
