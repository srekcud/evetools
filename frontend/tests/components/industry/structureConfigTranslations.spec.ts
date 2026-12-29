import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import StructureConfig from '@/components/industry/StructureConfig.vue'
import { apiRequest } from '@/services/api'
import type { StructureConfig as StructureConfigRecord } from '@/stores/industry/types'
import { expectNoneOf, messageOf } from '../../localeTexts'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const STRUCTURES_PATH = '/industry/structures'
const CORPORATION_STRUCTURES_PATH = '/industry/corporation-structures'

const PERIMETER_RAITARU: StructureConfigRecord = {
  id: 'struct-perimeter-raitaru',
  name: 'Perimeter Raitaru',
  locationId: 1_035_000_000_031,
  solarSystemId: 30_000_144,
  securityType: 'nullsec',
  structureType: 'raitaru',
  rigs: [],
  isDefault: false,
  isCorporationStructure: false,
  manufacturingMaterialBonus: 1,
  reactionMaterialBonus: 0,
  manufacturingTimeBonus: 15,
  reactionTimeBonus: 0,
  hullToSpecify: false,
  unrecognisedRigs: [],
  facilityTaxRate: 1.5,
  createdAt: '2026-09-02T09:00:00+00:00',
}

const STRUCTURE_TYPES = ['raitaru', 'azbel', 'sotiyo', 'athanor', 'tatara'] as const

async function openFrenchStructureForm(): Promise<VueWrapper> {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    if (endpoint.split('?')[0] === STRUCTURES_PATH) return { structures: [PERIMETER_RAITARU], rigOptions: { manufacturing: [], reaction: [] } }
    if (endpoint === CORPORATION_STRUCTURES_PATH) return { structures: [] }
    return {}
  })
  const wrapper = mount(StructureConfig, {
    global: {
      plugins: [createI18n({ legacy: false, locale: 'fr', messages: { en, fr } })],
      stubs: { teleport: true, FavoriteSystemsConfig: true },
    },
  })
  await flushPromises()
  return wrapper
}

function structureTypeOptions(wrapper: VueWrapper): Record<string, string> {
  const select = wrapper.findAll('select').find(candidate => candidate.find('option[value="raitaru"]').exists())
  if (select === undefined) throw new Error('No structure type select')
  return Object.fromEntries(STRUCTURE_TYPES.map(type => [type, select.get(`option[value="${type}"]`).text()]))
}

enableAutoUnmount(afterEach)

describe('StructureConfig in french', () => {
  it('translates the size and the bonuses of each structure type option and of the card, keeping the game name', async () => {
    const wrapper = await openFrenchStructureForm()
    const cardText = wrapper.text()
    const addButton = wrapper.findAll('button').find(candidate => candidate.text() === messageOf('fr', 'common.actions.add'))
    if (addButton === undefined) throw new Error('No add button')
    await addButton.trigger('click')
    await flushPromises()

    const options = structureTypeOptions(wrapper)

    expect(options.raitaru).toMatch(/^Raitaru \(moyenne\) - 1\s%\sME, 15\s%\sTE$/)
    expect(options.azbel).toMatch(/^Azbel \(.+\) - 1\s%\sME, 20\s%\sTE$/)
    expect(options.sotiyo).toMatch(/^Sotiyo \(.+\) - 1\s%\sME, 30\s%\sTE$/)
    expect(options.athanor).toMatch(/^Athanor \(.+\) - 25\s%\sTE/)
    expect(options.tatara).toMatch(/^Tatara \(.+\) - 25\s%\sTE/)
    expectNoneOf(Object.values(options).join(' | '), ['Medium', 'Large', 'TE reactions'])
    expectNoneOf(cardText, ['EC Medium'])
  })
})
