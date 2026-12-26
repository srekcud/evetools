import { marketChoiceTypeIdsOf } from '@/utils/bulkMarketChoice'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, JITA_PLACE, placedAction, unknownPlace } from '../todoPlaceFixtures'

function buy(id: string, typeId: number | null, place = unknownPlace('market_not_chosen')) {
  return placedAction({ id, code: 'source_material', place, typeId, typeName: typeId === null ? null : `Type ${typeId}`, quantity: 10 })
}

function groupOf(place: PlaceGroup['place'], actions: PlaceGroup['actions']): PlaceGroup {
  return { key: 'group', place, here: null, actions }
}

describe('marketChoiceTypeIdsOf', () => {
  it('lists the types bought in the market not chosen group, once each, in order of appearance', () => {
    const group = groupOf(unknownPlace('market_not_chosen'), [buy('a', 35), buy('b', 34), buy('c', 35)])

    expect(marketChoiceTypeIdsOf(group)).toEqual([35, 34])
  })

  it('ignores an action without a type', () => {
    const group = groupOf(unknownPlace('market_not_chosen'), [buy('a', null), buy('b', 34)])

    expect(marketChoiceTypeIdsOf(group)).toEqual([34])
  })

  it('ignores the actions that are not a purchase', () => {
    const launch = placedAction({ id: 'l', code: 'launch_job', place: unknownPlace('market_not_chosen'), typeId: 11478, quantity: 2 })

    expect(marketChoiceTypeIdsOf(groupOf(unknownPlace('market_not_chosen'), [launch, buy('b', 34)]))).toEqual([34])
  })

  it.each([
    ['a market structure not set', unknownPlace('market_structure_unset')],
    ['a station not resolved', unknownPlace('station_unresolved')],
    ['a known market', JITA_PLACE],
    ['a station', AZBEL_PLACE],
  ])('gives nothing for %s', (_label, place) => {
    expect(marketChoiceTypeIdsOf(groupOf(place, [buy('a', 34, place)]))).toEqual([])
  })
})
