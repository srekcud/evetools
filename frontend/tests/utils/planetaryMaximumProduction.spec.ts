import { buildPlanetPlan, maximumProduction, type PlannerAccount } from '@/utils/planetaryPlanets'
import { DEFAULT_SETTINGS, type BuildChoice, type PlannedProduction } from '@/utils/planetaryPlanner'
import {
  ALMA_CHARACTER_ID,
  BRAN_CHARACTER_ID,
  COOLANT,
  MECHANICAL_PARTS,
  PLANNER_ACCOUNT,
  PLANNER_CATALOG,
  ROBOTICS,
  WATER,
  withMaxPlanets,
} from '../planetaryPlannerFixtures'

const COOLANT_DEFAULT_PER_DAY = 120
const ROBOTICS_DEFAULT_PER_DAY = 72

function production(typeId: number, targetPerDay: number): PlannedProduction {
  return { typeId, targetPerDay }
}

function maximumOf(productions: PlannedProduction[], account: PlannerAccount | null, choices: Record<number, BuildChoice> = {}, planetBudget: number | null = null) {
  return maximumProduction(productions, PLANNER_CATALOG, choices, DEFAULT_SETTINGS, account, {}, 'perTier', planetBudget)
}

function planetsOf(productions: PlannedProduction[], account: PlannerAccount) {
  return buildPlanetPlan(productions, PLANNER_CATALOG, {}, DEFAULT_SETTINGS, account, {}, 'perTier').totalPlanets
}

describe('maximumProduction', () => {
  it('sets Coolant alone to 15600 per day on a budget of 10 planets: 13 factories per planet (Lava and Temperate, 4 launchpads, 2918.4 m3 per 4 days, the lowest of the hosts), so 130 factories of 120 per day', () => {
    const account = withMaxPlanets(PLANNER_ACCOUNT, { [ALMA_CHARACTER_ID]: 6, [BRAN_CHARACTER_ID]: 4 })

    const result = maximumOf([production(COOLANT, 5_000)], account)

    expect(result).toEqual({ status: 'applied', targets: [15_600], totalPlanets: 10, budget: 10 })
    expect(planetsOf([production(COOLANT, 15_600)], account)).toBe(10)
    expect(planetsOf([production(COOLANT, 15_601)], account)).toBe(11)
  })

  it('shares the 13 factories per planet of the P2 tier between Coolant and Mechanical Parts: 130 factories on 10 planets, 65 each, 7800 per day each', () => {
    const result = maximumOf([production(COOLANT, 5_000), production(MECHANICAL_PARTS, 9_000)], PLANNER_ACCOUNT)

    expect(result).toEqual({ status: 'applied', targets: [7_800, 7_800], totalPlanets: 10, budget: 10 })
  })

  it('keeps the targets of Coolant and Robotics proportional to their default per day within one unit, stays within 7 planets and goes over with one more unit on a production', () => {
    const account = withMaxPlanets(PLANNER_ACCOUNT, { [ALMA_CHARACTER_ID]: 4, [BRAN_CHARACTER_ID]: 3 })
    const productions = [production(COOLANT, 5_000), production(ROBOTICS, 9_000)]

    const result = maximumOf(productions, account)

    if (result.status !== 'applied') throw new Error(`Expected applied, got ${result.status}`)
    const [coolantTarget, roboticsTarget] = result.targets
    expect(Math.abs(coolantTarget / COOLANT_DEFAULT_PER_DAY - roboticsTarget / ROBOTICS_DEFAULT_PER_DAY)).toBeLessThan(1 / ROBOTICS_DEFAULT_PER_DAY)
    expect(result.budget).toBe(7)
    expect(result.totalPlanets).toBeLessThanOrEqual(7)
    expect(planetsOf([production(COOLANT, coolantTarget), production(ROBOTICS, roboticsTarget)], account)).toBe(result.totalPlanets)
    const oneUnitMore = [
      planetsOf([production(COOLANT, coolantTarget + 1), production(ROBOTICS, roboticsTarget)], account),
      planetsOf([production(COOLANT, coolantTarget), production(ROBOTICS, roboticsTarget + 1)], account),
    ]
    expect(Math.max(...oneUnitMore)).toBeGreaterThan(7)
  })

  it('reports an unknown budget when a character has no maximum of planets or the account is missing', () => {
    const productions = [production(COOLANT, 5_000)]

    expect(maximumOf(productions, withMaxPlanets(PLANNER_ACCOUNT, { [BRAN_CHARACTER_ID]: null }))).toEqual({ status: 'unknownBudget' })
    expect(maximumOf(productions, null)).toEqual({ status: 'unknownBudget' })
  })

  it('reports an incomplete plan when a made Water has no extraction yield for its Aqueous Liquids', () => {
    const account: PlannerAccount = { ...PLANNER_ACCOUNT, extractionYields: [] }

    const result = maximumOf([production(COOLANT, 5_000)], account, { [WATER]: 'produce' })

    expect(result).toEqual({ status: 'incomplete' })
  })

  it('reports no productions when the plan is empty', () => {
    expect(maximumOf([], PLANNER_ACCOUNT)).toEqual({ status: 'noProductions' })
  })

  it('does not fit a budget of 0 planets, as one factory already needs one planet', () => {
    const account = withMaxPlanets(PLANNER_ACCOUNT, { [ALMA_CHARACTER_ID]: 0, [BRAN_CHARACTER_ID]: 0 })

    expect(maximumOf([production(COOLANT, 5_000)], account)).toEqual({ status: 'doesNotFit' })
  })

  it('throws an explicit error instead of a target when the budget is too large for 64 doublings', () => {
    const account = withMaxPlanets(PLANNER_ACCOUNT, { [ALMA_CHARACTER_ID]: 1e30, [BRAN_CHARACTER_ID]: 1e30 })

    expect(() => maximumOf([production(COOLANT, 5_000)], account)).toThrow(Error)
  })

  it('sets Coolant alone to 1560 per day on a budget of 1 planet out of the 10 of the account: 13 factories of 120 per day on one planet', () => {
    const result = maximumOf([production(COOLANT, 5_000)], PLANNER_ACCOUNT, {}, 1)

    expect(result).toEqual({ status: 'applied', targets: [1_560], totalPlanets: 1, budget: 1 })
    expect(planetsOf([production(COOLANT, 1_561)], PLANNER_ACCOUNT)).toBe(2)
  })

  it('caps a planet budget above the account maximum to the 10 planets of the account', () => {
    const result = maximumOf([production(COOLANT, 5_000)], PLANNER_ACCOUNT, {}, 50)

    expect(result).toEqual({ status: 'applied', targets: [15_600], totalPlanets: 10, budget: 10 })
  })

  it('keeps the account maximum when no planet budget is given', () => {
    expect(maximumOf([production(COOLANT, 5_000)], PLANNER_ACCOUNT, {}, null)).toEqual({ status: 'applied', targets: [15_600], totalPlanets: 10, budget: 10 })
  })

  it('still reports an unknown budget when the account maximum is unknown, whatever the planet budget', () => {
    expect(maximumOf([production(COOLANT, 5_000)], withMaxPlanets(PLANNER_ACCOUNT, { [BRAN_CHARACTER_ID]: null }), {}, 1)).toEqual({ status: 'unknownBudget' })
  })

  it.each([0, -1, 1.5, Number.NaN])('throws an explicit error for the invalid planet budget %s', planetBudget => {
    expect(() => maximumOf([production(COOLANT, 5_000)], PLANNER_ACCOUNT, {}, planetBudget)).toThrow(Error)
  })
})
