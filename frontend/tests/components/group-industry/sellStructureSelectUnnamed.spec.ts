import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import SellStructureSelect from '@/components/group-industry/SellStructureSelect.vue'
import { apiRequest } from '@/services/api'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

enableAutoUnmount(afterEach)

const LOST_NAME_STRUCTURE_ID = 1_042_000_000_017
const KEEPSTAR = { id: 1_042_000_000_001, name: 'Keepstar A' }

async function mountSelect(preferredName: string | null, locale: 'en' | 'fr' = 'en') {
  vi.mocked(apiRequest).mockResolvedValue({
    preferredMarketStructureId: LOST_NAME_STRUCTURE_ID,
    preferredMarketStructureName: preferredName,
    marketStructures: [KEEPSTAR],
  })
  const wrapper = mount(SellStructureSelect, {
    props: { modelValue: LOST_NAME_STRUCTURE_ID },
    global: { plugins: [createI18n({ legacy: false, locale, messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

describe('SellStructureSelect with a structure whose name is lost', () => {
  it('lists the preferred structure under the unnamed structure text, never as Structure followed by its id', async () => {
    const wrapper = await mountSelect(null)
    const labels = wrapper.findAll('option').map(option => option.text())

    expect(labels).toEqual([en.groupIndustry.sellStructure.unnamed, KEEPSTAR.name])
    expect(labels.some(label => label.includes(String(LOST_NAME_STRUCTURE_ID)))).toBe(false)
  })

  it('has the unnamed structure text in French', async () => {
    const wrapper = await mountSelect(null, 'fr')

    expect(wrapper.findAll('option')[0].text()).toBe(fr.groupIndustry.sellStructure.unnamed)
    expect(fr.groupIndustry.sellStructure.unnamed).not.toBe(en.groupIndustry.sellStructure.unnamed)
  })

  it('keeps a known name as it is', async () => {
    const wrapper = await mountSelect('Jita 4-4')

    expect(wrapper.findAll('option').map(option => option.text())).toEqual(['Jita 4-4', KEEPSTAR.name])
  })
})
