import { buildFlowGrid, cardHasKey, type FlowCard, type FlowGrid } from '@/components/group-industry/projectFlow'
import type { PlacedAction } from '@/stores/group-industry/types'
import { projectOf } from './projectFlowFixtures'
import { AZBEL_PLACE, JITA_PLACE, placedAction } from '../../todoPlaceFixtures'

function launch(id: string, fields: Partial<PlacedAction> = {}): PlacedAction {
  return placedAction({ id, code: 'launch_job', place: AZBEL_PLACE, typeId: 11_176, typeName: 'Nomad', quantity: 1, ...fields })
}

function gridOf(actions: PlacedAction[]): FlowGrid {
  return buildFlowGrid({ quantities: [], actions, sales: [], project: projectOf(), bomItems: [], now: Date.parse('2026-11-22T12:00:00Z') })
}

function productionCards(grid: FlowGrid): FlowCard[] {
  return grid.rows.flatMap(row => row.cells.inProduction)
}

describe('flow grid identical launches', () => {
  it('merges three identical launches of a station into one card with their number', () => {
    const [card, ...others] = productionCards(gridOf([launch('a'), launch('b'), launch('c')]))

    expect(others).toEqual([])
    expect(card.key).toBe('action:a')
    expect(card.count).toBe(3)
    expect(card.memberKeys).toEqual(['action:a', 'action:b', 'action:c'])
    expect(card.quantity).toBe(1)
  })

  it('merges identical invention copy lines into one card like any other launch', () => {
    const copies = Array.from({ length: 15 }, (_, index) => launch(`copy-${index}`, { typeId: 33_816, typeName: 'Fenrir' }))
    const [card, ...others] = productionCards(gridOf(copies))

    expect(others).toEqual([])
    expect(card.count).toBe(15)
    expect(card.memberKeys).toHaveLength(15)
  })

  it('keeps launches of different runs apart', () => {
    const cards = productionCards(gridOf([launch('a'), launch('b', { quantity: 2 })]))

    expect(cards.map(card => card.quantity)).toEqual([1, 2])
  })

  it('keeps one card per station', () => {
    const grid = gridOf([launch('a'), launch('b'), launch('c', { place: JITA_PLACE })])

    expect(grid.rows.map(row => productionCards({ ...grid, rows: [row] }).map(card => card.count))).toEqual([[2], [undefined]])
  })

  it('leaves a lone launch without a count', () => {
    const [card] = productionCards(gridOf([launch('a')]))

    expect(card.count).toBeUndefined()
    expect(card.memberKeys).toBeUndefined()
  })

  it('finds the merged card by the key of any of its launches', () => {
    const [card] = productionCards(gridOf([launch('a'), launch('b')]))

    expect(cardHasKey(card, 'action:a')).toBe(true)
    expect(cardHasKey(card, 'action:b')).toBe(true)
    expect(cardHasKey(card, 'action:c')).toBe(false)
  })

  it('keeps an invention launch apart from a manufacturing launch of the same type and runs', () => {
    const cards = productionCards(gridOf([
      launch('a', { activityType: 'invention', quantity: 16 }),
      launch('b', { activityType: 'manufacturing', quantity: 16 }),
    ]))

    expect(cards.map(card => [card.activity, card.count])).toEqual([['invention', undefined], ['manufacturing', undefined]])
  })

  it('merges identical invention launches into one invention card', () => {
    const [card, ...others] = productionCards(gridOf([
      launch('a', { activityType: 'invention', quantity: 16 }),
      launch('b', { activityType: 'invention', quantity: 16 }),
    ]))

    expect(others).toEqual([])
    expect(card).toMatchObject({ activity: 'invention', count: 2, quantity: 16 })
  })
})
