import { identicalActionRows } from '@/utils/identicalActions'
import { AZBEL_PLACE, JITA_PLACE, placedAction } from '../todoPlaceFixtures'

function launch(id: string, fields: Parameters<typeof placedAction>[0] extends infer P ? Partial<P> : never = {}) {
  return placedAction({ id, code: 'launch_job', place: AZBEL_PLACE, typeId: 11_176, typeName: 'Nomad', quantity: 1, ...fields })
}

describe('identicalActionRows', () => {
  it('gathers identical launches in one row led by the first', () => {
    const rows = identicalActionRows([launch('a'), launch('b'), launch('c')])

    expect(rows).toHaveLength(1)
    expect(rows[0].action.id).toBe('a')
    expect(rows[0].count).toBe(3)
    expect(rows[0].members.map(member => member.id)).toEqual(['a', 'b', 'c'])
  })

  it.each([
    ['runs', { quantity: 2 }],
    ['product', { typeId: 11_177, typeName: 'Other' }],
    ['station', { place: JITA_PLACE }],
    ['project', { projectId: 'other-project' }],
    ['jobs', { jobs: [{ characterName: 'Alpha', runs: 1, count: 1 }] }],
    ['access', { access: 'unknown' as const }],
    ['here', { here: true }],
    ['reservations', { reservedByOthers: [{ characterName: 'Alpha', quantity: 1 }] }],
  ])('keeps launches apart when the %s differs', (_label, fields) => {
    const rows = identicalActionRows([launch('a'), launch('b', fields)])

    expect(rows.map(row => row.count)).toEqual([1, 1])
  })

  it('never gathers the actions that are not a launch', () => {
    const buy = (id: string) => placedAction({ id, code: 'source_material', place: AZBEL_PLACE, typeId: 34, typeName: 'Tritanium', quantity: 10 })

    expect(identicalActionRows([buy('a'), buy('b')]).map(row => row.count)).toEqual([1, 1])
  })

  it('keeps the order of the first appearance of each row', () => {
    const rows = identicalActionRows([launch('a'), launch('b', { quantity: 2 }), launch('c')])

    expect(rows.map(row => [row.action.id, row.count])).toEqual([['a', 2], ['b', 1]])
  })
})
