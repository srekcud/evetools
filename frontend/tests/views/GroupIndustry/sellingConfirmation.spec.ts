import { bomLine } from './projectCockpitFixtures'
import { unfinishedLinesOf } from '@/views/GroupIndustry/sellingConfirmation'

describe('unfinishedLinesOf', () => {
  it('splits the lines still open into uncovered materials and undelivered jobs', () => {
    const lines = [
      bomLine({ id: 'tritanium', typeId: 34, typeName: 'Tritanium', remainingQuantity: 400 }),
      bomLine({ id: 'pyerite', typeId: 35, typeName: 'Pyerite', remainingQuantity: 0, isFulfilled: true }),
      bomLine({ id: 'hull', typeId: 23_913, typeName: 'Nyx hull', isJob: true, remainingQuantity: 2 }),
      bomLine({ id: 'plating', typeId: 11_000, typeName: 'Plating', isJob: true, remainingQuantity: 0, isFulfilled: true }),
    ]

    const unfinished = unfinishedLinesOf(lines)

    expect({
      uncoveredMaterials: unfinished.uncoveredMaterials.map(line => line.id),
      undeliveredJobs: unfinished.undeliveredJobs.map(line => line.id),
    }).toEqual({ uncoveredMaterials: ['tritanium'], undeliveredJobs: ['hull'] })
  })

  it('finds nothing open when every line is fulfilled or there is no line', () => {
    const fulfilled = [
      bomLine({ id: 'pyerite', typeId: 35, typeName: 'Pyerite', isFulfilled: true }),
      bomLine({ id: 'plating', typeId: 11_000, typeName: 'Plating', isJob: true, isFulfilled: true }),
    ]

    expect([unfinishedLinesOf(fulfilled), unfinishedLinesOf([])]).toEqual([
      { uncoveredMaterials: [], undeliveredJobs: [] },
      { uncoveredMaterials: [], undeliveredJobs: [] },
    ])
  })

  it('does not list a job line whose runs are all delivered, even when its quantity is not fulfilled', () => {
    const lines = [
      bomLine({ id: 'delivered-eos', typeId: 22_442, typeName: 'Eos', isJob: true, jobGroup: 'final', runs: 1, deliveredRuns: 1, remainingQuantity: 1 }),
      bomLine({ id: 'over-delivered', typeId: 22_443, typeName: 'Eos copy', isJob: true, jobGroup: 'final', runs: 2, deliveredRuns: 3, remainingQuantity: 1 }),
    ]

    expect(unfinishedLinesOf(lines).undeliveredJobs).toEqual([])
  })

  it('lists a job line with runs left to deliver, or whose runs are unknown', () => {
    const lines = [
      bomLine({ id: 'finishing-eos', typeId: 22_442, typeName: 'Eos', isJob: true, jobGroup: 'final', runs: 2, deliveredRuns: 1, remainingQuantity: 1 }),
      bomLine({ id: 'not-started', typeId: 16_670, typeName: 'Crystalline Carbonide', isJob: true, jobGroup: 'component', runs: 1, deliveredRuns: 0, remainingQuantity: 2 }),
      bomLine({ id: 'unknown-runs', typeId: 11_000, typeName: 'Plating', isJob: true, runs: null, deliveredRuns: 0, remainingQuantity: 1 }),
    ]

    expect(unfinishedLinesOf(lines).undeliveredJobs.map(line => line.id)).toEqual(['finishing-eos', 'not-started', 'unknown-runs'])
  })

  it('keeps an uncovered material listed whatever its delivered runs', () => {
    const lines = [bomLine({ id: 'tritanium', typeId: 34, typeName: 'Tritanium', remainingQuantity: 400, deliveredRuns: 0 })]

    expect(unfinishedLinesOf(lines).uncoveredMaterials.map(line => line.id)).toEqual(['tritanium'])
  })
})
