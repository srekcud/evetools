import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import ProjectInvention from '@/components/group-industry/ProjectInvention.vue'
import { apiRequest } from '@/services/api'
import type { ProjectInvention as ProjectInventionPayload, ProjectInventionProduct } from '@/stores/group-industry/types'
import { useAuthStore } from '@/stores/auth'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-nomad-batch'
const NOMAD_TYPE_ID = 12_034
const BLANK = /[\u00a0\u202f]/g

function productWith(ignoredEfficiency: ProjectInventionProduct['ignoredEfficiency']): ProjectInventionProduct {
  return {
    typeId: NOMAD_TYPE_ID,
    typeName: 'Nomad',
    runs: 3,
    me: 2,
    te: 4,
    selectedDecryptorTypeId: null,
    planningFallback: 'none',
    ignoredEfficiency,
    invention: {
      baseProbability: 0.34,
      unknownReason: null,
      datacores: [],
      datacoresCostPerAttempt: 74_000,
      inventor: null,
      options: [],
    },
  }
}

async function mountInvention(product: ProjectInventionProduct, locale: 'en' | 'fr') {
  const payload: ProjectInventionPayload = { id: PROJECT_ID, appliedInventor: null, products: [product] }
  vi.mocked(apiRequest).mockResolvedValue(payload)
  setActivePinia(createPinia())
  useAuthStore().user = { id: 'user-1', authStatus: 'authenticated', mainCharacter: null, characters: [], corporationId: 98_000_007, corporationName: 'Sabre Doctrine Corp' }
  const i18n = createI18n({ legacy: false, locale, messages: { en, fr } })
  const wrapper = mount(ProjectInvention, { props: { projectId: PROJECT_ID, canEdit: true }, global: { plugins: [i18n] } })
  await flushPromises()
  return wrapper
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
})

describe('ProjectInvention ignored efficiency', () => {
  it('tells in English that the typed ME and TE were ignored and which values manufacturing keeps', async () => {
    const wrapper = await mountInvention(productWith({ me: 5, te: 10, keptMe: 2, keptTe: 4 }), 'en')

    expect(wrapper.find('[data-testid="invention-ignored-efficiency"]').text().replace(BLANK, ' ')).toBe(
      'Typed ME 5 / TE 10 ignored: no decryptor gives them, manufacturing follows the invented BPC (ME 2 / TE 4).',
    )
  })

  it('tells it in French', async () => {
    const wrapper = await mountInvention(productWith({ me: 5, te: 10, keptMe: 2, keptTe: 4 }), 'fr')

    expect(wrapper.find('[data-testid="invention-ignored-efficiency"]').text().replace(BLANK, ' ')).toBe(
      'ME 5 / TE 10 saisis ignorés : aucun décrypteur ne les donne, la fabrication suit le BPC inventé (ME 2 / TE 4).',
    )
  })

  it('shows nothing when no efficiency was ignored', async () => {
    const wrapper = await mountInvention(productWith(null), 'en')

    expect(wrapper.find('[data-testid="invention-product-efficiency"]').exists()).toBe(true)
    expect(wrapper.find('[data-testid="invention-ignored-efficiency"]').exists()).toBe(false)
  })
})
