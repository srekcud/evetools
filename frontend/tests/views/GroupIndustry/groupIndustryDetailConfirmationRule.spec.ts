import { enableAutoUnmount, flushPromises, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import type { GroupProject, GroupProjectStatus } from '@/stores/group-industry/types'
import { messageOf, TEST_LOCALES, type TestLocale } from '../../localeTexts'
import {
  bomLine,
  cockpitOf,
  mountCockpitDetail,
  nextAction,
  nyxProject,
  route,
  sentPatchBodies,
  textOf,
} from './projectCockpitFixtures'

vi.mock(import('vue-router'), async importOriginal => ({
  ...(await importOriginal()),
  useRoute: (() => route) as never,
  useRouter: (() => ({ push: vi.fn(), replace: vi.fn() })) as never,
}))

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const DIALOG = '[role="alertdialog"]'
const HEADER = '[data-testid="project-header"]'
const PROJECT_NAME = 'Nyx batch'
const DELETE_MESSAGES: Record<TestLocale, string> = {
  en: `Delete “${PROJECT_NAME}”? Contributions, sales and distributions of this project will be lost.`,
  fr: `Supprimer « ${PROJECT_NAME} » ? Les contributions, ventes et distributions de ce projet seront perdues.`,
}
const LEGACY_FRENCH_WORDS = ['Etes-vous', 'irreversible', 'donnees']
const LONG_LINE_NAMES = ['Tritanium', 'Isogen']

const LINES = [
  bomLine({ id: 'tritanium', typeId: 34, typeName: 'Tritanium', remainingQuantity: 400 }),
  bomLine({ id: 'isogen', typeId: 37, typeName: 'Isogen', remainingQuantity: 75 }),
  bomLine({ id: 'hull', typeId: 23_913, typeName: 'Nyx hull', isJob: true, remainingQuantity: 2 }),
]

function mountAs(status: GroupProjectStatus, code: 'start_project' | 'start_selling' | 'complete_project', target: GroupProjectStatus, locale: TestLocale = 'en', overrides: Partial<GroupProject> = {}): Promise<VueWrapper> {
  return mountCockpitDetail({
    project: nyxProject(status, 'owner', overrides),
    bom: LINES,
    cockpit: cockpitOf(status, nextAction({ code, targetStatus: target })),
  }, locale)
}

function headerButtonLabelled(wrapper: VueWrapper, label: string) {
  return wrapper.get(HEADER).findAll('button').find(button => button.text() === label)
}

function confirmButtonOf(wrapper: VueWrapper) {
  return wrapper.get(DIALOG).findAll('button').filter(button => !button.classes().includes('btn-secondary')).pop()
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  setActivePinia(createPinia())
  route.query = {}
  vi.mocked(apiRequest).mockReset()
})

describe('group project detail confirmations follow the one confirmation rule', () => {
  it('deletes through a red alertdialog that names the project, in both languages with accents in French', async () => {
    for (const locale of TEST_LOCALES) {
      const wrapper = await mountAs('draft', 'start_project', 'in_progress', locale)

      await wrapper.get(`button[title="${messageOf(locale, 'groupIndustry.detail.delete')}"]`).trigger('click')
      await flushPromises()

      const dialog = textOf(wrapper, DIALOG)
      expect(dialog, locale).toContain(DELETE_MESSAGES[locale])
      expect(dialog, locale).toContain(messageOf(locale, 'groupIndustry.detail.deleteConfirm.title'))
      for (const legacy of LEGACY_FRENCH_WORDS) expect(dialog, legacy).not.toContain(legacy)
      expect(confirmButtonOf(wrapper)?.classes(), locale).toContain('btn-danger')
      wrapper.unmount()
      setActivePinia(createPinia())
    }
  })

  it('moves to selling through an emerald alertdialog and sends nothing before the answer', async () => {
    const wrapper = await mountAs('in_progress', 'start_selling', 'selling')

    await headerButtonLabelled(wrapper, messageOf('en', 'groupIndustry.detail.statusActions.selling'))?.trigger('click')
    await flushPromises()

    expect(wrapper.find(DIALOG).exists()).toBe(true)
    expect(confirmButtonOf(wrapper)?.classes()).toContain('btn-success')
    expect(sentPatchBodies()).toEqual([])
  })

  it('closes through an emerald alertdialog and sends nothing before the answer', async () => {
    const wrapper = await mountAs('selling', 'complete_project', 'completed')

    await headerButtonLabelled(wrapper, messageOf('en', 'groupIndustry.detail.statusActions.completed'))?.trigger('click')
    await flushPromises()

    expect(wrapper.find(DIALOG).exists()).toBe(true)
    expect(confirmButtonOf(wrapper)?.classes()).toContain('btn-success')
    expect(sentPatchBodies()).toEqual([])
  })

  it('starts through a cyan alertdialog and sends nothing before the answer', async () => {
    const wrapper = await mountAs('draft', 'start_project', 'in_progress')

    await headerButtonLabelled(wrapper, messageOf('en', 'groupIndustry.detail.statusActions.in_progress'))?.trigger('click')
    await flushPromises()

    expect(wrapper.find(DIALOG).exists()).toBe(true)
    expect(confirmButtonOf(wrapper)?.classes()).toContain('btn-primary')
    expect(sentPatchBodies()).toEqual([])
  })

  it('gives every blocking line of the selling confirmation its full name as a tooltip', async () => {
    const wrapper = await mountAs('in_progress', 'start_selling', 'selling')

    await headerButtonLabelled(wrapper, messageOf('en', 'groupIndustry.detail.statusActions.selling'))?.trigger('click')
    await flushPromises()

    const titles = wrapper.findAll('[data-testid="selling-confirm-uncovered"] li span.truncate, [data-testid="selling-confirm-undelivered"] li span.truncate')
      .map(name => [name.text(), name.attributes('title')])
    expect(titles).toEqual([...LONG_LINE_NAMES, 'Nyx hull'].map(name => [name, name]))
  })
})
