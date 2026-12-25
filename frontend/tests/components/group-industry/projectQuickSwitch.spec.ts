import { enableAutoUnmount, mount, type VueWrapper } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import ProjectQuickSwitch from '@/components/group-industry/ProjectQuickSwitch.vue'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'

enableAutoUnmount(afterEach)

const TOGGLE = '[data-testid="project-quick-switch-toggle"]'
const CHOICE = '[data-testid="project-quick-switch-choice"]'
const CURRENT_ID = 'project-ishtar'
const OTHER_ID = 'project-hammerhead'
const LONG_NAME = 'Hammerhead II and Ogre II and Valkyrie II batch for the whole alliance fleet'

const PROJECTS = [
  { id: CURRENT_ID, name: 'Ishtar batch' },
  { id: OTHER_ID, name: 'Hammerhead batch' },
]

function mountSwitch(options: { projects?: { id: string; name: string }[]; locale?: 'en' | 'fr' } = {}): VueWrapper {
  return mount(ProjectQuickSwitch, {
    props: { projects: options.projects ?? PROJECTS, currentProjectId: CURRENT_ID },
    attachTo: document.body,
    global: { plugins: [createI18n({ legacy: false, locale: options.locale ?? 'en', messages: { en, fr } })] },
  })
}

describe('ProjectQuickSwitch', () => {
  it('stays absent when the shown project is the only ongoing one', () => {
    const wrapper = mountSwitch({ projects: [{ id: CURRENT_ID, name: 'Ishtar batch' }] })

    expect(wrapper.find(TOGGLE).exists()).toBe(false)
  })

  it('stays absent when no project was loaded', () => {
    const wrapper = mountSwitch({ projects: [] })

    expect(wrapper.find(TOGGLE).exists()).toBe(false)
  })

  it('keeps the list closed until the toggle is pressed', async () => {
    const wrapper = mountSwitch()

    expect(wrapper.find(TOGGLE).attributes('aria-expanded')).toBe('false')
    expect(wrapper.findAll(CHOICE)).toHaveLength(0)

    await wrapper.get(TOGGLE).trigger('click')

    expect(wrapper.find(TOGGLE).attributes('aria-expanded')).toBe('true')
    expect(wrapper.findAll(CHOICE).map(choice => choice.text())).toEqual(['Ishtar batch', 'Hammerhead batch'])
  })

  it('marks the shown project as current and does not let it be picked', async () => {
    const wrapper = mountSwitch()
    await wrapper.get(TOGGLE).trigger('click')

    const [current, other] = wrapper.findAll(CHOICE)

    expect(current.attributes('aria-current')).toBe('true')
    expect(current.attributes('disabled')).toBeDefined()
    expect(other.attributes('aria-current')).toBeUndefined()
    expect(other.attributes('disabled')).toBeUndefined()
  })

  it('emits the picked project and closes the list', async () => {
    const wrapper = mountSwitch()
    await wrapper.get(TOGGLE).trigger('click')

    await wrapper.findAll(CHOICE)[1].trigger('click')

    expect(wrapper.emitted('select')).toEqual([[OTHER_ID]])
    expect(wrapper.findAll(CHOICE)).toHaveLength(0)
  })

  it('closes the list on Escape', async () => {
    const wrapper = mountSwitch()
    await wrapper.get(TOGGLE).trigger('click')

    await wrapper.get('[data-testid="project-quick-switch"]').trigger('keydown', { key: 'Escape' })

    expect(wrapper.findAll(CHOICE)).toHaveLength(0)
    expect(wrapper.emitted('select')).toBeUndefined()
  })

  it('closes the list on a click outside of it', async () => {
    const wrapper = mountSwitch()
    await wrapper.get(TOGGLE).trigger('click')

    document.body.dispatchEvent(new MouseEvent('click', { bubbles: true }))
    await wrapper.vm.$nextTick()

    expect(wrapper.findAll(CHOICE)).toHaveLength(0)
  })

  it('labels the toggle in the active language', () => {
    expect(mountSwitch({ locale: 'en' }).get(TOGGLE).attributes('aria-label')).toBe('Switch project')
    expect(mountSwitch({ locale: 'fr' }).get(TOGGLE).attributes('aria-label')).toBe('Changer de projet')
  })

  it('truncates a long name and keeps it whole in the title', async () => {
    const wrapper = mountSwitch({ projects: [...PROJECTS, { id: 'project-long', name: LONG_NAME }] })
    await wrapper.get(TOGGLE).trigger('click')

    const longChoice = wrapper.findAll(CHOICE)[2]

    expect(longChoice.attributes('title')).toBe(LONG_NAME)
    expect(longChoice.classes()).toContain('truncate')
  })
})
