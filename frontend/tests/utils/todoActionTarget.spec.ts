import { actionTargetOf } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../todoPlaceFixtures'

describe('actionTargetOf', () => {
  it.each([
    ['launch_job', { kind: 'card', key: 'action:a1' }],
    ['source_material', { kind: 'card', key: 'action:a1' }],
    ['review_contributions', { kind: 'tab', tab: 'contributions' }],
    ['review_join_requests', { kind: 'tab', tab: 'members' }],
  ] as const)('sends a %s action to the card or the section of its project', (code, target) => {
    expect(actionTargetOf(placedAction({ id: 'a1', code, place: AZBEL_PLACE, projectId: 'p1' }))).toEqual(target)
  })
})
