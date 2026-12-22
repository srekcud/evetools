import { createPinia, setActivePinia } from 'pinia'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import type { PlannerAccount } from '@/utils/planetaryPlanets'
import { BRAN_CHARACTER_ID, COOLANT, PLANNER_ACCOUNT, PLANNER_CATALOG, withMaxPlanets } from '../planetaryPlannerFixtures'

function storeWithCoolant(account: PlannerAccount | null, targetPerDay: number) {
  const store = usePlanetaryPlannerStore()
  store.catalog = PLANNER_CATALOG
  store.account = account
  store.setPlanetMode('perTier')
  store.addProduction(COOLANT, targetPerDay)
  return store
}

beforeEach(() => {
  setActivePinia(createPinia())
})

describe('planetaryPlanner store maximum production', () => {
  it('overwrites a typed target of 5000 per day with the 15600 per day that fills the 10 planets of the account', () => {
    const store = storeWithCoolant(PLANNER_ACCOUNT, 5_000)

    const result = store.applyMaximumProduction()

    expect(result).toEqual({ status: 'applied', targets: [15_600], totalPlanets: 10, budget: 10 })
    expect(store.productions.map(planned => planned.targetPerDay)).toEqual([15_600])
    expect(store.planetPlan?.totalPlanets).toBe(10)
  })

  it('returns the status and leaves the typed target untouched when the budget is unknown', () => {
    const store = storeWithCoolant(withMaxPlanets(PLANNER_ACCOUNT, { [BRAN_CHARACTER_ID]: null }), 5_000)

    const result = store.applyMaximumProduction()

    expect(result).toEqual({ status: 'unknownBudget' })
    expect(store.productions.map(planned => planned.targetPerDay)).toEqual([5_000])
  })
})
