import { actionRouteOf } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../todoPlaceFixtures'

describe('actionRouteOf', () => {
  it.each([
    ['launch_job', { card: 'action:a1' }],
    ['source_material', { card: 'action:a1' }],
    ['review_contributions', { tab: 'contributions' }],
    ['review_join_requests', { tab: 'members' }],
  ] as const)('sends a %s action to its project with the matching query', (code, query) => {
    const route = actionRouteOf(placedAction({ id: 'a1', code, place: AZBEL_PLACE, projectId: 'p1' }))

    expect(route).toEqual({ name: 'industry-project', params: { id: 'p1' }, query })
  })
})
