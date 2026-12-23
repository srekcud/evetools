import { flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import NewProjectModal from '@/components/group-industry/NewProjectModal.vue'
import { apiRequest } from '@/services/api'
import { present } from '../../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECTS_ENDPOINT = '/industry/projects'
const BLACKLIST_ENDPOINT = '/industry/blacklist'
const FEROX = { typeId: 16227, typeName: 'Ferox', isT2: false }

const SETTINGS_CATEGORIES = [
  { key: 'advanced_components', label: 'Advanced Components', groupIds: [334], blacklisted: false, partiallyBlacklisted: false },
  { key: 'fuel_blocks', label: 'Fuel Blocks', groupIds: [1136], blacklisted: true, partiallyBlacklisted: false },
  { key: 'complex_reactions', label: 'Composite Reactions', groupIds: [484], blacklisted: true, partiallyBlacklisted: false },
  { key: 'tools', label: 'Tools (R.A.M.)', groupIds: [332], blacklisted: false, partiallyBlacklisted: false },
]

const SETTINGS_ITEMS = [
  { typeId: 34, typeName: 'Tritanium' },
  { typeId: 35, typeName: 'Pyerite' },
  { typeId: 36, typeName: 'Mexallon' },
]

function mountModal(categories = SETTINGS_CATEGORIES, items: unknown[] = []) {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async endpoint => {
    if (endpoint === BLACKLIST_ENDPOINT) return { categories, items }
    if (endpoint.startsWith('/industry/search')) return { results: [FEROX] }
    return { id: 'group-project-created' }
  })
  const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
  return mount(NewProjectModal, {
    global: { plugins: [i18n], stubs: { teleport: true } },
    props: { show: true },
  })
}

async function createWithFerox(wrapper: VueWrapper): Promise<Record<string, unknown>> {
  const bulkButton = wrapper.findAll('button').find(candidate => candidate.text() === 'Bulk Paste')
  await present(bulkButton).trigger('click')
  await wrapper.get('textarea').setValue('Ferox 2 4 x100')
  await present(wrapper.findAll('button').find(candidate => candidate.text() === 'Parse & Add')).trigger('click')
  await flushPromises()
  await present(wrapper.findAll('button').find(candidate => candidate.text() === 'Create Project')).trigger('click')
  await flushPromises()
  const creationCall = vi.mocked(apiRequest).mock.calls.find(([endpoint]) => endpoint === PROJECTS_ENDPOINT)
  expect(creationCall, 'project creation request').toBeDefined()
  return JSON.parse(String(present(present(creationCall)[1]).body))
}

describe('NewProjectModal blacklist defaults from the industry settings', () => {
  it('does not send a category only partly blacklisted in the industry settings (issue 139)', async () => {
    const partiallyBlacklistedBiochemical = { key: 'biochem_reactions', label: 'Biochemical Reactions', groupIds: [661, 662], blacklisted: false, partiallyBlacklisted: true }
    const wrapper = mountModal([...SETTINGS_CATEGORIES, partiallyBlacklistedBiochemical])
    await flushPromises()

    const body = await createWithFerox(wrapper)

    expect(body.blacklistCategoryKeys).toEqual(['fuel_blocks', 'complex_reactions'])
  })

  it('creates the project with the categories blacklisted in the industry settings', async () => {
    const wrapper = mountModal()
    await flushPromises()

    const body = await createWithFerox(wrapper)

    expect(body.blacklistCategoryKeys).toEqual(['fuel_blocks', 'complex_reactions'])
  })

  it('shows no blacklist checkbox, lock label nor count of excluded items in the modal', async () => {
    const wrapper = mountModal(SETTINGS_CATEGORIES, SETTINGS_ITEMS)
    await flushPromises()

    expect(wrapper.findAll('label').map(label => label.text())).not.toContain('Fuel Blocks')
    expect(wrapper.findAll('span').filter(span => span.text() === 'from your settings')).toHaveLength(0)
    expect(wrapper.text()).not.toMatch(/items? excluded by your settings/)
  })

  it('warns when the blacklist defaults of the settings cannot be read', async () => {
    setActivePinia(createPinia())
    vi.mocked(apiRequest).mockReset()
    vi.mocked(apiRequest).mockImplementation(async endpoint => {
      if (endpoint === BLACKLIST_ENDPOINT) throw new Error('settings unavailable')
      return { id: 'group-project-created' }
    })
    const i18n = createI18n({ legacy: false, locale: 'en', messages: { en } })
    const wrapper = mount(NewProjectModal, {
      global: { plugins: [i18n], stubs: { teleport: true } },
      props: { show: true },
    })
    await flushPromises()

    expect(wrapper.find('[role="alert"]').text()).toContain(en.groupIndustry.modals.newProject.blacklistDefaultsUnavailable)
  })

  it('offers no broker fee nor sales tax field at creation', async () => {
    const wrapper = mountModal()
    await flushPromises()

    expect(wrapper.text()).not.toMatch(/broker fee|sales tax/i)
  })
})
