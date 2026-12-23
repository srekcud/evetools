import { enableAutoUnmount, mount, RouterLinkStub } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

describe('TodoPlaceGroup links', () => {
  it('links every action row to the card or the tab of its project, not to the bare project', () => {
    const group: PlaceGroup = {
      key: 'station:1',
      place: AZBEL_PLACE,
      here: null,
      actions: [
        placedAction({ id: 'a1', code: 'launch_job', place: AZBEL_PLACE, projectId: 'p1', typeId: 11478, typeName: 'R.A.M.', quantity: 2 }),
        placedAction({ id: 'a2', code: 'source_material', place: AZBEL_PLACE, projectId: 'p2', typeId: 34, typeName: 'Tritanium', quantity: 100 }),
        placedAction({ id: 'a3', code: 'review_contributions', place: AZBEL_PLACE, projectId: 'p3', quantity: 1 }),
        placedAction({ id: 'a4', code: 'review_join_requests', place: AZBEL_PLACE, projectId: 'p4', quantity: 1 }),
      ],
    }
    const wrapper = mount(TodoPlaceGroup, {
      props: { group },
      global: {
        plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
        stubs: { RouterLink: RouterLinkStub },
      },
    })

    const targets = wrapper.findAllComponents(RouterLinkStub).filter(link => link.attributes('data-testid') === 'todo-action').map(link => link.props('to'))
    expect(targets).toEqual([
      { name: 'industry-project', params: { id: 'p1' }, query: { card: 'action:a1' } },
      { name: 'industry-project', params: { id: 'p2' }, query: { card: 'action:a2' } },
      { name: 'industry-project', params: { id: 'p3' }, query: { tab: 'contributions' } },
      { name: 'industry-project', params: { id: 'p4' }, query: { tab: 'members' } },
    ])
  })
})
