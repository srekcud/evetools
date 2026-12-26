import { DEFAULT_SETTINGS, type PlannedProduction, type PlannerCatalog } from '@/utils/planetaryPlanner'
import {
  LINK_LENGTH_KM,
  LINK_LEVEL,
  bestLayout,
  buildPlanetPlan,
  linkLoadOfCatalog,
  type PlanetPlan,
  type PlannerFacility,
  type PlannerPlanetType,
} from '@/utils/planetaryPlanets'
import { BROADCAST_NODE, PLANET_TYPES, PLANNER_CATALOG, withPlanetTypes } from '../planetaryPlannerFixtures'

type ChainRow = Extract<PlanetPlan['rows'][number], { role: 'chain' }>

const BARREN = PLANET_TYPES[0] as PlannerPlanetType
const TEMPERATE = PLANET_TYPES[2] as PlannerPlanetType
const ADVANCED = BARREN.facilities.advanced as PlannerFacility
const HIGH_TECH = BARREN.facilities.highTech as PlannerFacility
const DAYS = 4
const LEVEL_FIVE_LINK_AT_TEN_KM = { cpu: 92, pg: 29 }
const CPU_OF_ONE_PLANET_FOR_BROADCAST_24 = 21_788

const BROADCAST_24: PlannedProduction[] = [{ typeId: BROADCAST_NODE, targetPerDay: 24 }]

function planetTypeWithCpu(base: PlannerPlanetType, cpu: number): PlannerPlanetType {
  return { ...base, commandCenter: { ...base.commandCenter, cpu } }
}

function chainPlan(productions: PlannedProduction[], catalog: PlannerCatalog = PLANNER_CATALOG): PlanetPlan {
  return buildPlanetPlan(productions, catalog, {}, DEFAULT_SETTINGS, null, {}, 'wholeChain')
}

function chainRow(result: PlanetPlan): ChainRow {
  const row = result.rows.find((candidate): candidate is ChainRow => candidate.role === 'chain')
  expect(row?.role).toBe('chain')
  return row as ChainRow
}

describe('link load', () => {
  it('counts every link at level 5 and 10 km', () => {
    expect([LINK_LEVEL, LINK_LENGTH_KM]).toEqual([5, 10])
  })

  it('rounds up the CPU and power grid of a link at level 5 and 10 km: 17 CPU times 1.4 to the 5th and 11.5 power grid times 1.2 to the 5th', () => {
    expect(linkLoadOfCatalog(PLANNER_CATALOG)).toEqual(LEVEL_FIVE_LINK_AT_TEN_KM)
  })

  it('raises an explicit error when the catalog has no link instead of planning without link loads', () => {
    expect(() => linkLoadOfCatalog({ ...PLANNER_CATALOG, link: null })).toThrow('link')
  })
})

describe('bestLayout with the loads of the links', () => {
  it('fits 25 advanced factories instead of 26 once the links of a single launchpad planet are paid: power grid bound', () => {
    expect(bestLayout(BARREN, ADVANCED, LEVEL_FIVE_LINK_AT_TEN_KM, 90, DAYS)).toEqual({ launchpads: 1, factories: 25, dailyVolume: 90, capacity: 10_000, days: DAYS })
  })

  it('fits 18 high-tech plants instead of 19 with the links: CPU bound', () => {
    expect(bestLayout(BARREN, HIGH_TECH, LEVEL_FIVE_LINK_AT_TEN_KM, 1, 1)).toEqual({ launchpads: 1, factories: 18, dailyVolume: 1, capacity: 10_000, days: 1 })
  })

  it('pays the link between two launchpads: 3 factories need 200 + 92 + 3 x 1,092 = 3,568 CPU on 2 launchpads', () => {
    const planetWith = (cpu: number): PlannerPlanetType => ({
      typeId: 2063,
      name: 'Plasma',
      commandCenter: { cpu, pg: 1_000_000 },
      launchpad: { typeId: 2547, cpu: 100, pg: 1, capacity: 10_000 },
      facilities: { basic: null, advanced: { typeId: 2493, cpu: 1_000, pg: 1 }, highTech: null },
    })
    const factory = { cpu: 1_000, pg: 1 }

    expect(bestLayout(planetWith(3_568), factory, LEVEL_FIVE_LINK_AT_TEN_KM, 6_000, 1)).toEqual({ launchpads: 2, factories: 3, dailyVolume: 6_000, capacity: 20_000, days: 1 })
    expect(bestLayout(planetWith(3_567), factory, LEVEL_FIVE_LINK_AT_TEN_KM, 6_000, 1)).toEqual({ launchpads: 2, factories: 2, dailyVolume: 6_000, capacity: 20_000, days: 1 })
  })
})

describe('chain on one planet with the loads of the links', () => {
  it('fits the 11 installations and 4 launchpads of Broadcast Node 24 a day at exactly 21,788 CPU: 6,100 of installations, 14,400 of launchpads and 14 links of 92', () => {
    const catalog = withPlanetTypes(PLANNER_CATALOG, [planetTypeWithCpu(BARREN, CPU_OF_ONE_PLANET_FOR_BROADCAST_24)])

    const row = chainRow(chainPlan(BROADCAST_24, catalog))

    expect([row.status, row.planets, row.layout?.launchpads]).toEqual(['ok', 1, 4])
  })

  it('does not fit the same planet with 1 CPU less', () => {
    const catalog = withPlanetTypes(PLANNER_CATALOG, [planetTypeWithCpu(BARREN, CPU_OF_ONE_PLANET_FOR_BROADCAST_24 - 1)])

    const row = chainRow(chainPlan(BROADCAST_24, catalog))

    expect([row.status, row.planets, row.layout]).toEqual(['doesNotFit', null, null])
  })

  it('leaves the chain unhosted when no planet type holds the links of the chain next to its launchpads', () => {
    const catalog = withPlanetTypes(PLANNER_CATALOG, [planetTypeWithCpu(BARREN, 20_500), planetTypeWithCpu(TEMPERATE, 20_500)])

    const result = chainPlan(BROADCAST_24, catalog)

    expect([chainRow(result).status, result.incomplete]).toEqual(['doesNotFit', true])
  })
})

describe('chain ratios anchored on the highest tier', () => {
  it('does not replicate the chain of a single high-tech installation over several planets: no layout when one planet cannot host it', () => {
    const catalog = withPlanetTypes(PLANNER_CATALOG, [planetTypeWithCpu(BARREN, 8_000), planetTypeWithCpu(TEMPERATE, 8_000)])

    const row = chainRow(chainPlan(BROADCAST_24, catalog))

    expect([row.status, row.planets]).toEqual(['doesNotFit', null])
  })
})
