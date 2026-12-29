import { enableAutoUnmount, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlacedAction } from '@/stores/group-industry/types'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

function launch(id: string, activityType: string | null, quantity: number | null): PlacedAction {
  return placedAction({ id, code: 'launch_job', place: AZBEL_PLACE, typeId: 11_176, typeName: 'Nomad', quantity, activityType })
}

function detailsOf(actions: PlacedAction[], locale: 'en' | 'fr' = 'en'): string[] {
  const group: PlaceGroup = { key: 'station:1', place: AZBEL_PLACE, here: null, actions }
  const wrapper: VueWrapper = mount(TodoPlaceGroup, {
    props: { group, projectScoped: false },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })], stubs: { RouterLink: RouterLinkStub } },
  })
  return wrapper.findAll('[data-testid="todo-action"] small').map(detail => detail.text())
}

describe('TodoPlaceGroup invention lines', () => {
  it('words the detail of an invention launch in attempts', () => {
    expect(detailsOf([launch('a', 'invention', 16)])).toEqual(['invention · 16 attempts'])
  })

  it('uses the singular for one attempt', () => {
    expect(detailsOf([launch('a', 'invention', 1)])).toEqual(['invention · 1 attempt'])
  })

  it('says the attempts are to define when the number is unknown', () => {
    expect(detailsOf([launch('a', 'invention', null)])).toEqual(['invention · attempts to define'])
  })

  it('keeps the number of identical invention launches in front of the attempts', () => {
    expect(detailsOf([launch('a', 'invention', 16), launch('b', 'invention', 16)])).toEqual(['2 × invention · 16 attempts'])
  })

  it('keeps the number of identical invention launches with unknown attempts', () => {
    expect(detailsOf([launch('a', 'invention', null), launch('b', 'invention', null)])).toEqual(['2 × invention · attempts to define'])
  })

  it('words the detail in French', () => {
    expect(detailsOf([launch('a', 'invention', 16)], 'fr')).toEqual(['invention · 16 tentatives'])
    expect(detailsOf([launch('a', 'invention', 1)], 'fr')).toEqual(['invention · 1 tentative'])
    expect(detailsOf([launch('a', 'invention', null)], 'fr')).toEqual(['invention · tentatives à définir'])
  })

  it('leaves manufacturing, copy and reaction launches on their runs', () => {
    expect(detailsOf([launch('a', 'manufacturing', 16)])).toEqual(['16 runs to launch'])
    expect(detailsOf([launch('b', 'copy', 16)])).toEqual(['16 runs to launch'])
    expect(detailsOf([launch('c', 'reaction', 16)])).toEqual(['16 runs to launch'])
    expect(detailsOf([launch('d', null, 16)])).toEqual(['16 runs to launch'])
  })

  it('does not merge an invention launch with a manufacturing launch of the same type and number', () => {
    expect(detailsOf([launch('a', 'invention', 16), launch('b', 'manufacturing', 16)])).toEqual(['invention · 16 attempts', '16 runs to launch'])
  })
})
