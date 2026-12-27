import { enableAutoUnmount, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlacedAction } from '@/stores/group-industry/types'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

function launch(id: string, quantity = 1): PlacedAction {
  return placedAction({ id, code: 'launch_job', place: AZBEL_PLACE, typeId: 11_176, typeName: 'Nomad', quantity })
}

function mountGroup(actions: PlacedAction[], projectScoped = false, locale: 'en' | 'fr' = 'en'): VueWrapper {
  const group: PlaceGroup = { key: 'station:1', place: AZBEL_PLACE, here: null, actions }
  return mount(TodoPlaceGroup, {
    props: { group, projectScoped },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })], stubs: { RouterLink: RouterLinkStub } },
  })
}

describe('TodoPlaceGroup identical launches', () => {
  it('lists three identical launches as one row with their number', () => {
    const wrapper = mountGroup([launch('a'), launch('b'), launch('c')])

    const rows = wrapper.findAll('[data-testid="todo-action"]')
    expect(rows).toHaveLength(1)
    expect(rows[0].text()).toContain('3 × 1 run to launch')
  })

  it('keeps the number of a row whose runs are still unknown', () => {
    const unknownRuns = (id: string): PlacedAction => ({ ...launch(id), quantity: null })
    const wrapper = mountGroup([unknownRuns('a'), unknownRuns('b'), unknownRuns('c')])

    expect(wrapper.get('[data-testid="todo-action"]').text()).toContain('3 × runs to define')
  })

  it('keeps launches of different runs on their own rows, without a toggle', () => {
    const wrapper = mountGroup([launch('a', 1), launch('b', 2)])

    expect(wrapper.findAll('[data-testid="todo-action"]')).toHaveLength(2)
    expect(wrapper.find('[data-testid="todo-action-expand"]').exists()).toBe(false)
  })

  it('leads the row to the first action', () => {
    const wrapper = mountGroup([launch('a'), launch('b')])

    expect(wrapper.getComponent(RouterLinkStub).props('to')).toMatchObject({ query: { card: 'action:a' } })
  })

  it('tells the first action when the row is a button of a project page', async () => {
    const actions = [launch('a'), launch('b')]
    const wrapper = mountGroup(actions, true)

    await wrapper.get('[data-testid="todo-action"]').trigger('click')

    expect(wrapper.emitted('select-action')).toEqual([[actions[0]]])
  })

  it('unfolds the individual lines and folds them again', async () => {
    const wrapper = mountGroup([launch('a'), launch('b'), launch('c')])
    const toggle = wrapper.get('[data-testid="todo-action-expand"]')

    expect(toggle.attributes('aria-expanded')).toBe('false')
    expect(toggle.text()).toBe('Show the 3 lines')
    expect(wrapper.findAll('[data-testid="todo-action-member"]')).toHaveLength(0)

    await toggle.trigger('click')

    expect(wrapper.get('[data-testid="todo-action-expand"]').attributes('aria-expanded')).toBe('true')
    expect(wrapper.get('[data-testid="todo-action-expand"]').text()).toBe('Hide the 3 lines')
    expect(wrapper.findAll('[data-testid="todo-action-member"]')).toHaveLength(3)
    expect(wrapper.findAll('[data-testid="todo-action"]')).toHaveLength(1)

    await wrapper.get('[data-testid="todo-action-expand"]').trigger('click')

    expect(wrapper.findAll('[data-testid="todo-action-member"]')).toHaveLength(0)
  })

  it('words the toggle in French', () => {
    const wrapper = mountGroup([launch('a'), launch('b')], false, 'fr')

    expect(wrapper.get('[data-testid="todo-action-expand"]').text()).toBe('Voir les 2 lignes')
  })
})
