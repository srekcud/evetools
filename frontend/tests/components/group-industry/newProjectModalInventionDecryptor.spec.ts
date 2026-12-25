import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import NewProjectModal from '@/components/group-industry/NewProjectModal.vue'
import { apiRequest } from '@/services/api'
import type { ProjectPrefill } from '@/stores/industry/types'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const HAIL_L_TYPE_ID = 12779
const ATTAINMENT_TYPE_ID = 34202
const CREATE_PROJECT_LABEL = 'Create Project'

const HAIL_L_WITH_ATTAINMENT: ProjectPrefill = {
  typeId: HAIL_L_TYPE_ID,
  typeName: 'Hail L',
  runs: 200,
  me: 1,
  te: 8,
  isT2: true,
  decryptorTypeId: ATTAINMENT_TYPE_ID,
  decryptorName: 'Attainment Decryptor',
}

async function mountModal(prefill: ProjectPrefill) {
  setActivePinia(createPinia())
  const wrapper = mount(NewProjectModal, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })], stubs: { teleport: true } },
    props: { show: false, prefill },
  })
  await wrapper.setProps({ show: true })
  await flushPromises()
  return wrapper
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint.startsWith('/industry/products/')) return Promise.resolve({ typeId: HAIL_L_TYPE_ID, relics: [] })
    return Promise.resolve(endpoint === '/industry/project-references' ? { rows: [] } : { id: 'project-1705', status: 'draft' })
  })
})

describe('NewProjectModal decryptor of an invention (issue 1705)', () => {
  it('sends the pre-filled decryptor with the line of the product it was chosen for', async () => {
    const wrapper = await mountModal(HAIL_L_WITH_ATTAINMENT)

    const button = wrapper.findAll('button').find(candidate => candidate.text() === CREATE_PROJECT_LABEL)
    if (!button) throw new Error(`No button named ${CREATE_PROJECT_LABEL}`)
    await button.trigger('click')
    await flushPromises()

    const call = vi.mocked(apiRequest).mock.calls.find(([endpoint]) => endpoint === '/industry/projects')
    if (!call) throw new Error('No project creation request')
    expect((JSON.parse(String(call[1]?.body)) as { items: Record<string, unknown>[] }).items).toEqual([
      { typeId: HAIL_L_TYPE_ID, typeName: 'Hail L', meLevel: 1, teLevel: 8, runs: 200, inventionDecryptorTypeId: ATTAINMENT_TYPE_ID },
    ])
  })

  it('shows the name of the decryptor on the line of the product', async () => {
    const wrapper = await mountModal(HAIL_L_WITH_ATTAINMENT)

    const decryptor = wrapper.find(`[data-testid="item-decryptor-${HAIL_L_TYPE_ID}"]`)

    expect(decryptor.exists()).toBe(true)
    expect(decryptor.text()).toContain('Attainment Decryptor')
  })
})
