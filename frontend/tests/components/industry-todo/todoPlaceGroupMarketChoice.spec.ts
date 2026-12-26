import { enableAutoUnmount, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { JITA_PLACE, placedAction, unknownPlace } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

const NOT_CHOSEN = unknownPlace('market_not_chosen')

function buy(id: string, typeId: number, place = NOT_CHOSEN) {
  return placedAction({ id, code: 'source_material', place, typeId, typeName: `Type ${typeId}`, quantity: 10 })
}

function groupOf(place: PlaceGroup['place'], typeIds: number[]): PlaceGroup {
  return { key: 'group', place, here: null, actions: typeIds.map((typeId, index) => buy(`a${index}`, typeId, place)) }
}

function mountGroup(group: PlaceGroup, props: Record<string, unknown> = {}, locale: 'en' | 'fr' = 'en'): VueWrapper {
  return mount(TodoPlaceGroup, {
    props: { group, projectScoped: true, canChooseMarket: true, ...props },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })], stubs: { RouterLink: RouterLinkStub } },
  })
}

describe('TodoPlaceGroup bulk market choice', () => {
  it('offers Jita and the capital market on the market not chosen group', () => {
    const wrapper = mountGroup(groupOf(NOT_CHOSEN, [34, 35]))

    expect(wrapper.get('[data-testid="todo-choose-market-jita"]').text()).toBe('Jita + import')
    expect(wrapper.get('[data-testid="todo-choose-market-structure"]').text()).toBe('Capital market')
    expect(wrapper.get('[data-testid="todo-choose-market"]').text()).toContain('Buy everything at')
  })

  it('words the offer in French', () => {
    const wrapper = mountGroup(groupOf(NOT_CHOSEN, [34]), {}, 'fr')

    expect(wrapper.get('[data-testid="todo-choose-market"]').text()).toContain('Tout acheter à')
    expect(wrapper.get('[data-testid="todo-choose-market-structure"]').text()).toBe('Marché de la capitale')
  })

  it('tells the market and the types of the group when a button is clicked', async () => {
    const wrapper = mountGroup(groupOf(NOT_CHOSEN, [35, 34, 35]))

    await wrapper.get('[data-testid="todo-choose-market-jita"]').trigger('click')
    await wrapper.get('[data-testid="todo-choose-market-structure"]').trigger('click')

    expect(wrapper.emitted('choose-market')).toEqual([
      [{ market: 'jita', typeIds: [35, 34] }],
      [{ market: 'structure', typeIds: [35, 34] }],
    ])
  })

  it('offers nothing when the reader may not choose', () => {
    const wrapper = mountGroup(groupOf(NOT_CHOSEN, [34]), { canChooseMarket: false })

    expect(wrapper.find('[data-testid="todo-choose-market"]').exists()).toBe(false)
  })

  it('offers nothing outside a project page', () => {
    const wrapper = mountGroup(groupOf(NOT_CHOSEN, [34]), { projectScoped: false })

    expect(wrapper.find('[data-testid="todo-choose-market"]').exists()).toBe(false)
  })

  it.each([
    ['a market structure not set', unknownPlace('market_structure_unset')],
    ['a station not resolved', unknownPlace('station_unresolved')],
    ['a known market', JITA_PLACE],
  ])('offers nothing on %s', (_label, place) => {
    const wrapper = mountGroup(groupOf(place, [34]))

    expect(wrapper.find('[data-testid="todo-choose-market"]').exists()).toBe(false)
  })

  it('disables both buttons while the choice is being written', () => {
    const wrapper = mountGroup(groupOf(NOT_CHOSEN, [34]), { marketChoiceSaving: true })

    expect(wrapper.get('[data-testid="todo-choose-market-jita"]').attributes('disabled')).toBeDefined()
    expect(wrapper.get('[data-testid="todo-choose-market-structure"]').attributes('disabled')).toBeDefined()
  })

  it('shows the error of the write', () => {
    const wrapper = mountGroup(groupOf(NOT_CHOSEN, [34]), { marketChoiceError: 'Forbidden' })

    expect(wrapper.get('[data-testid="todo-choose-market-error"]').text()).toContain('Forbidden')
  })
})
