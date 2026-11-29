import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import NewProjectModal from '@/components/group-industry/NewProjectModal.vue'
import { apiRequest } from '@/services/api'
import type { ProjectPrefillItem } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const TACTICAL_DESTROYER: ProjectPrefillItem = { typeId: 34828, typeName: 'Tactical Destroyer', meLevel: 2, teLevel: 4, runs: 20 }
const DRAKE: ProjectPrefillItem = { typeId: 24698, typeName: 'Drake', meLevel: 10, teLevel: 20, runs: 1 }
const INTACT_RELIC_TYPE_ID = 30746
const MALFUNCTIONING_RELIC_TYPE_ID = 30747
const CREATE_PROJECT_LABEL = 'Create Project'

const RELICS = [
  { typeId: INTACT_RELIC_TYPE_ID, name: 'Intact Hull Section', baseProbability: 0.26, runs: 20 },
  { typeId: MALFUNCTIONING_RELIC_TYPE_ID, name: 'Malfunctioning Hull Section', baseProbability: 0.21, runs: 10 },
]

async function mountModal(prefillItems: ProjectPrefillItem[]) {
  setActivePinia(createPinia())
  const wrapper = mount(NewProjectModal, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })], stubs: { teleport: true } },
    props: { show: false, prefillItems },
  })
  await wrapper.setProps({ show: true })
  await flushPromises()
  return wrapper
}

async function createdItems(wrapper: Awaited<ReturnType<typeof mountModal>>): Promise<Record<string, unknown>[]> {
  const button = wrapper.findAll('button').find(candidate => candidate.text() === CREATE_PROJECT_LABEL)
  if (!button) throw new Error(`No button named ${CREATE_PROJECT_LABEL}`)
  await button.trigger('click')
  await flushPromises()
  const call = vi.mocked(apiRequest).mock.calls.find(([endpoint]) => endpoint === '/industry/projects')
  if (!call) throw new Error('No project creation request')
  return (JSON.parse(String(call[1]?.body)) as { items: Record<string, unknown>[] }).items
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === `/industry/products/${TACTICAL_DESTROYER.typeId}/relics`) return Promise.resolve({ typeId: TACTICAL_DESTROYER.typeId, relics: RELICS })
    if (endpoint.startsWith('/industry/products/')) return Promise.resolve({ typeId: DRAKE.typeId, relics: [] })
    return Promise.resolve(endpoint === '/industry/project-references' ? { rows: [] } : { id: 'project-1490', status: 'draft' })
  })
})

describe('NewProjectModal relic choice of an invention (issue 1490)', () => {
  it('offers the relics only on the line of a product invented from a relic', async () => {
    const wrapper = await mountModal([TACTICAL_DESTROYER, DRAKE])

    const select = wrapper.find(`[data-testid="item-relic-select-${TACTICAL_DESTROYER.typeId}"]`)
    expect(select.exists()).toBe(true)
    expect(select.findAll('option').map(option => option.attributes('value'))).toEqual([String(INTACT_RELIC_TYPE_ID), String(MALFUNCTIONING_RELIC_TYPE_ID)])
    expect(select.findAll('option')[1].text()).toContain('Malfunctioning Hull Section')
    expect(wrapper.find(`[data-testid="item-relic-select-${DRAKE.typeId}"]`).exists()).toBe(false)
  })

  it('sends the relic chosen on the line and nothing for the other lines', async () => {
    const wrapper = await mountModal([TACTICAL_DESTROYER, DRAKE])

    await wrapper.find(`[data-testid="item-relic-select-${TACTICAL_DESTROYER.typeId}"]`).setValue(String(MALFUNCTIONING_RELIC_TYPE_ID))

    expect(await createdItems(wrapper)).toEqual([
      { ...TACTICAL_DESTROYER, inventionSourceTypeId: MALFUNCTIONING_RELIC_TYPE_ID },
      DRAKE,
    ])
  })

  it('sends no relic when the default one is kept', async () => {
    const wrapper = await mountModal([TACTICAL_DESTROYER])

    expect(await createdItems(wrapper)).toEqual([TACTICAL_DESTROYER])
  })
})
