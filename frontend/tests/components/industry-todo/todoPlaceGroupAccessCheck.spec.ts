import { enableAutoUnmount, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { ActionPlace, PlacedAction } from '@/stores/group-industry/types'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { ANYWHERE_PLACE, AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

const BUTTON = '[data-testid="todo-access-check"]'

function launch(id: string, access: PlacedAction['access'], place: ActionPlace = AZBEL_PLACE): PlacedAction {
  return placedAction({ id, code: 'launch_job', place, typeId: 11_176, typeName: 'Nomad', quantity: 1, access })
}

function mountGroup(actions: PlacedAction[], props: Record<string, unknown> = {}, locale: 'en' | 'fr' = 'en'): VueWrapper {
  const group: PlaceGroup = { key: 'station:1', place: actions[0]?.place ?? AZBEL_PLACE, here: null, actions }
  return mount(TodoPlaceGroup, {
    props: { group, projectScoped: true, canCheckAccess: true, accessCheck: 'idle', accessCheckFailure: null, ...props },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })], stubs: { RouterLink: RouterLinkStub } },
  })
}

describe('TodoPlaceGroup access check button', () => {
  it('offers the check on a station of a project page where an access is unknown', () => {
    const wrapper = mountGroup([launch('a', 'unknown')])

    expect(wrapper.get(BUTTON).text()).toBe('Check access')
    expect(wrapper.get(BUTTON).attributes('disabled')).toBeUndefined()
  })

  it('asks for the check when clicked', async () => {
    const wrapper = mountGroup([launch('a', 'unknown')])

    await wrapper.get(BUTTON).trigger('click')

    expect(wrapper.emitted('check-access')).toHaveLength(1)
  })

  it.each([
    ['every access is granted', [launch('a', 'granted')], {}],
    ['no access is known to be asked', [launch('a', null)], {}],
    ['the reader cannot manage the project', [launch('a', 'unknown')], { canCheckAccess: false }],
    ['the list is not scoped to one project', [launch('a', 'unknown')], { projectScoped: false }],
    ['the place is not a station', [launch('a', 'unknown', ANYWHERE_PLACE)], {}],
  ])('offers no check when %s', (_label, actions, props) => {
    expect(mountGroup(actions, props).find(BUTTON).exists()).toBe(false)
  })

  it('stays out of the way of a group without the project props', () => {
    const group: PlaceGroup = { key: 'station:1', place: AZBEL_PLACE, here: null, actions: [launch('a', 'unknown')] }
    const wrapper = mount(TodoPlaceGroup, {
      props: { group },
      global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })], stubs: { RouterLink: RouterLinkStub } },
    })

    expect(wrapper.find(BUTTON).exists()).toBe(false)
  })

  it.each([
    ['sending', 'Checking…'],
    ['queued', 'Check pending'],
  ])('disables the button and says so while the check is %s', (state, label) => {
    const wrapper = mountGroup([launch('a', 'unknown')], { accessCheck: state })

    expect(wrapper.get(BUTTON).text()).toBe(label)
    expect(wrapper.get(BUTTON).attributes('disabled')).toBeDefined()
  })

  it.each([
    ['cooldown', 'Already requested less than 5 minutes ago'],
    ['failed', 'The check could not be started'],
  ])('tells why a check failed with %s and lets the reader try again', (failure, text) => {
    const wrapper = mountGroup([launch('a', 'unknown')], { accessCheck: 'failed', accessCheckFailure: failure })

    expect(wrapper.get('[data-testid="todo-access-check-error"]').text()).toBe(text)
    expect(wrapper.get(BUTTON).attributes('disabled')).toBeUndefined()
  })

  it('words the button in French', () => {
    expect(mountGroup([launch('a', 'unknown')], {}, 'fr').get(BUTTON).text()).toBe("Vérifier l'accès")
  })
})
