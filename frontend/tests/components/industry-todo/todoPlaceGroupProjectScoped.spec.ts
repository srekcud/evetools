import { enableAutoUnmount, flushPromises, mount, RouterLinkStub, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import TodoPlaceGroup from '@/components/industry-todo/TodoPlaceGroup.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import type { PlaceGroup } from '@/utils/todoPlaces'
import { AZBEL_PLACE, placedAction } from '../../todoPlaceFixtures'

enableAutoUnmount(afterEach)

const LAUNCH = placedAction({ id: 'a1', code: 'launch_job', place: AZBEL_PLACE, projectId: 'p1', projectName: 'Ishtar batch', typeId: 11478, typeName: 'R.A.M.', quantity: 2 })
const BUY_TRITANIUM = placedAction({ id: 'a2', code: 'source_material', place: AZBEL_PLACE, projectId: 'p1', projectName: 'Ishtar batch', typeId: 34, typeName: 'Tritanium', quantity: 100 })
const BUY_PYERITE = placedAction({ id: 'a3', code: 'source_material', place: AZBEL_PLACE, projectId: 'p1', projectName: 'Ishtar batch', typeId: 35, typeName: 'Pyerite', quantity: 50 })

const GROUP: PlaceGroup = { key: 'station:1', place: AZBEL_PLACE, here: null, actions: [LAUNCH, BUY_TRITANIUM, BUY_PYERITE] }

function mountGroup(projectScoped: boolean, group: PlaceGroup = GROUP): VueWrapper {
  return mount(TodoPlaceGroup, {
    props: { group, projectScoped },
    global: {
      plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })],
      stubs: { RouterLink: RouterLinkStub },
    },
  })
}

describe('TodoPlaceGroup scoped to one project', () => {
  it('hides the project label of every row', () => {
    const text = mountGroup(true).text()

    expect(text).not.toContain('Ishtar batch')
    expect(text).toContain('R.A.M.')
    expect(text).toContain('Tritanium')
  })

  it('writes every row as a button and never as a link, and tells the action it stands for when it is clicked', async () => {
    const wrapper = mountGroup(true)

    const rows = wrapper.findAll('[data-testid="todo-action"]')
    expect(rows).toHaveLength(3)
    expect(rows.every(row => row.element.tagName === 'BUTTON')).toBe(true)
    expect(wrapper.findAllComponents(RouterLinkStub)).toHaveLength(0)

    await rows[1].trigger('click')

    expect(wrapper.emitted('select-action')).toEqual([[BUY_TRITANIUM]])
  })

  it('offers one multibuy button for the lines of the project, without a project count', () => {
    const wrapper = mountGroup(true)

    const buttons = wrapper.findAll('[data-testid="todo-multibuy"]')
    expect(buttons).toHaveLength(1)
    expect(buttons[0].text()).toBe('Multibuy · 2 lines')
    expect(wrapper.find('[data-testid="todo-multibuy-project"]').exists()).toBe(false)
  })

  it('copies the multibuy of the project lines', async () => {
    const writeText = vi.fn().mockResolvedValue(undefined)
    vi.stubGlobal('navigator', { clipboard: { writeText } })
    const wrapper = mountGroup(true)

    await wrapper.get('[data-testid="todo-multibuy"]').trigger('click')
    await flushPromises()

    expect(writeText).toHaveBeenCalledTimes(1)
    expect(writeText.mock.calls[0][0]).toContain('Tritanium')
    expect(writeText.mock.calls[0][0]).toContain('Pyerite')
    expect(writeText.mock.calls[0][0]).not.toContain('R.A.M.')
    expect(wrapper.find('[data-testid="todo-multibuy-feedback"]').exists()).toBe(true)
    vi.unstubAllGlobals()
  })

  it('offers no multibuy for a single purchase', () => {
    const wrapper = mountGroup(true, { ...GROUP, actions: [LAUNCH, BUY_TRITANIUM] })

    expect(wrapper.find('[data-testid="todo-multibuy"]').exists()).toBe(false)
  })

  it('writes a translated fallback name for a launch or a purchase without type name', () => {
    const nameless = placedAction({ id: 'a4', code: 'source_material', place: AZBEL_PLACE, projectId: 'p1', typeId: 36, typeName: null, quantity: null })
    const wrapper = mountGroup(true, { ...GROUP, actions: [nameless] })

    expect(wrapper.get('[data-testid="todo-action"]').text()).toContain('Unnamed type')
    expect(wrapper.get('[data-testid="todo-action"]').text()).not.toMatch(/\d/)
  })

  it('keeps the links, the project label and the per project buttons on the Todo page', () => {
    const otherProject = placedAction({ id: 'a5', code: 'source_material', place: AZBEL_PLACE, projectId: 'p2', projectName: 'Ibis run', typeId: 37, typeName: 'Isogen', quantity: 10 })
    const wrapper = mountGroup(false, { ...GROUP, actions: [LAUNCH, BUY_TRITANIUM, otherProject] })

    expect(wrapper.findAllComponents(RouterLinkStub).filter(link => link.attributes('data-testid') === 'todo-action')).toHaveLength(3)
    expect(wrapper.text()).toContain('Ishtar batch')
    expect(wrapper.findAll('[data-testid="todo-multibuy-project"]')).toHaveLength(2)
    expect(wrapper.get('[data-testid="todo-multibuy"]').text()).toContain('2 projects')
  })
})
