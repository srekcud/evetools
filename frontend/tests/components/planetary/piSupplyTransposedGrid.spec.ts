import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import PiSupplyTab from '@/components/planetary/PiSupplyTab.vue'
import { apiRequest } from '@/services/api'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import { usePlanetaryStore } from '@/stores/planetary'
import type { Colony } from '@/stores/planetary'
import type { PlannerCatalog } from '@/utils/planetaryPlanner'
import type { SupplyHolders, SupplyLaunchpad } from '@/utils/planetarySupply'
import { PLANNER_CATALOG } from '../../planetaryPlannerFixtures'
import { pendingStockResponse } from '../../planetaryPendingStockFixtures'
import { holdersOf } from '../../planetarySupplyTransferFixtures'
import {
  COOLANT,
  FERTILIZER,
  MECHANICAL_PARTS,
  PLASMOIDS,
  feedOf,
  launchpadOf,
  supplyResponse,
} from '../../planetarySupplyFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PILOT_ONE = { characterId: 2_119_000_001, characterName: 'Pilot One' }
const PILOT_TWO = { characterId: 2_119_000_002, characterName: 'Pilot Two' }
const ALPHA_KEY = 'colony-alpha-1001'
const BETA_KEY = 'colony-beta-2002'
const GAMMA_KEY = 'colony-gamma-3003'
const LONG_CHARACTER_NAME = 'Pilot With A Very Long Name That Keeps Going On And On Forever Ok'
const SUPPLY_HOLDERS_ENDPOINT = '/planetary/supply-holders'

const writeText = vi.fn()

const CATALOG: PlannerCatalog = {
  ...PLANNER_CATALOG,
  types: [
    { typeId: FERTILIZER, name: 'Fertilizer', tier: 'P1', volume: 0.4 },
    { typeId: COOLANT, name: 'Coolant', tier: 'P2', volume: 1 },
    { typeId: MECHANICAL_PARTS, name: 'Mechanical Parts', tier: 'P2', volume: 0.5 },
  ],
}

function colonyOf(id: string, characterName: string): Colony {
  return { id, characterName } as Colony
}

const COLONIES = [
  colonyOf('colony-alpha', PILOT_ONE.characterName),
  colonyOf('colony-beta', PILOT_TWO.characterName),
  colonyOf('colony-gamma', PILOT_ONE.characterName),
]

function alphaLaunchpad(overrides: Partial<SupplyLaunchpad> = {}): SupplyLaunchpad {
  return launchpadOf({
    ...PILOT_ONE,
    colonyId: 'colony-alpha',
    planetName: 'Alpha',
    typeName: 'Launchpad',
    pinId: 1_001,
    capacityM3: 6_000,
    feeds: [
      feedOf(COOLANT, { dailyRate: 1_000, volumePerUnit: 1 }),
      feedOf(FERTILIZER, { dailyRate: 500, volumePerUnit: 0.4 }),
    ],
    ...overrides,
  })
}

function betaLaunchpad(overrides: Partial<SupplyLaunchpad> = {}): SupplyLaunchpad {
  return launchpadOf({
    ...PILOT_TWO,
    colonyId: 'colony-beta',
    planetName: 'Beta',
    typeName: 'Customs Launchpad',
    pinId: 2_002,
    capacityM3: 3_500,
    feeds: [
      feedOf(MECHANICAL_PARTS, { dailyRate: 600, volumePerUnit: 0.5 }),
      feedOf(COOLANT, { dailyRate: 300, volumePerUnit: 1, projectedStock: 100 }),
      feedOf(PLASMOIDS, { dailyRate: 200, volumePerUnit: 0.7 }),
    ],
    ...overrides,
  })
}

function gammaLaunchpad(overrides: Partial<SupplyLaunchpad> = {}): SupplyLaunchpad {
  return launchpadOf({
    ...PILOT_ONE,
    colonyId: 'colony-gamma',
    planetName: 'Gamma',
    typeName: 'Command Launchpad',
    pinId: 3_003,
    capacityM3: null,
    feeds: [feedOf(COOLANT, { dailyRate: 700, volumePerUnit: 1 })],
    ...overrides,
  })
}

function referenceLaunchpads(): SupplyLaunchpad[] {
  return [alphaLaunchpad(), betaLaunchpad(), gammaLaunchpad()]
}

let served: SupplyLaunchpad[] = []

async function mountTab(
  launchpads: SupplyLaunchpad[] = referenceLaunchpads(),
  catalog: PlannerCatalog | null = CATALOG,
  colonies: Colony[] = COLONIES,
  holders: SupplyHolders = holdersOf([]),
) {
  setActivePinia(createPinia())
  usePlanetaryStore().colonies = colonies
  usePlanetaryPlannerStore().catalog = catalog
  served = launchpads
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation((endpoint: string) => {
    if (endpoint === '/planetary/input-needs') return Promise.resolve(supplyResponse(served))
    if (endpoint === '/planetary/pending-stock') return Promise.resolve(pendingStockResponse([]))
    if (endpoint === SUPPLY_HOLDERS_ENDPOINT) return Promise.resolve(holders)
    return new Promise(() => {})
  })
  const wrapper = mount(PiSupplyTab, {
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en, fr } })] },
  })
  await flushPromises()
  return wrapper
}

type Wrapper = Awaited<ReturnType<typeof mountTab>>

function numbersOf(text: string): string {
  return text.replace(/[^\d.]/g, '')
}

function columnKeys(wrapper: Wrapper): (string | undefined)[] {
  return wrapper.findAll('[data-testid="pi-supply-launchpad"]').map(column => column.attributes('data-launchpad-key'))
}

function layout(wrapper: Wrapper): string[] {
  return wrapper
    .findAll('[data-testid="pi-supply-tier-group"], [data-testid="pi-supply-product-row"]')
    .map(element => (element.attributes('data-testid') === 'pi-supply-tier-group'
      ? `tier:${element.attributes('data-tier')}`
      : `type:${element.attributes('data-type-id')}`))
}

function groupTiers(wrapper: Wrapper): (string | undefined)[] {
  return wrapper.findAll('[data-testid="pi-supply-tier-group"]').map(group => group.attributes('data-tier'))
}

function cellOf(wrapper: Wrapper, typeId: number, launchpadKey: string) {
  return wrapper.get(`[data-testid="pi-supply-cell"][data-type-id="${typeId}"][data-launchpad-key="${launchpadKey}"]`)
}

function totalOf(wrapper: Wrapper, typeId: number) {
  return wrapper.get(`[data-testid="pi-supply-total-cell"][data-type-id="${typeId}"]`)
}

function bringOf(wrapper: Wrapper, launchpadKey: string) {
  return wrapper.get(`[data-testid="pi-supply-bring"][data-launchpad-key="${launchpadKey}"]`)
}

function characterChip(wrapper: Wrapper, characterId: number | 'all') {
  return wrapper.get(`[data-testid="pi-supply-character-filter"] [data-character-id="${characterId}"]`)
}

async function pickCharacter(wrapper: Wrapper, characterId: number | 'all') {
  await characterChip(wrapper, characterId).trigger('click')
}

async function pickTier(wrapper: Wrapper, tier: string) {
  await wrapper.get(`[data-testid="supply-tier-filter"] [data-tier="${tier}"]`).trigger('click')
}

async function setDays(wrapper: Wrapper, days: string) {
  await wrapper.get('[data-testid="pi-supply-days"]').setValue(days)
  await flushPromises()
}

function recipients(wrapper: Wrapper): string[] {
  return wrapper.findAll('[data-testid="pi-transfer-character"]').map(character => character.text())
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  writeText.mockReset()
  writeText.mockResolvedValue(undefined)
  Object.defineProperty(navigator, 'clipboard', { value: { writeText }, configurable: true })
})

describe('PiSupplyTab transposed grid layout', () => {
  it('shows one column per launchpad in the order of the grid with its planet, launchpad type and character', async () => {
    const wrapper = await mountTab()

    expect(columnKeys(wrapper)).toEqual([ALPHA_KEY, BETA_KEY, GAMMA_KEY])
    const columns = wrapper.findAll('[data-testid="pi-supply-launchpad"]')
    expect(columns.map(column => column.text())).toEqual([
      'AlphaLaunchpadGU-111Pilot One',
      'BetaCustoms LaunchpadVP-211Pilot Two',
      'GammaCommand LaunchpadCL-311Pilot One',
    ])
    expect(columns.map(column => column.get('[data-testid="pi-supply-row-character"]').text())).toEqual(['Pilot One', 'Pilot Two', 'Pilot One'])
  })

  it('groups the product rows by tier P1, P2 then unknown and sorts them by name inside a tier', async () => {
    const wrapper = await mountTab()

    expect(layout(wrapper)).toEqual([
      'tier:P1',
      `type:${FERTILIZER}`,
      'tier:P2',
      `type:${COOLANT}`,
      `type:${MECHANICAL_PARTS}`,
      'tier:unknown',
      `type:${PLASMOIDS}`,
    ])
  })

  it('titles each group with its tier label and the last one Tier unknown', async () => {
    const wrapper = await mountTab()

    expect(wrapper.findAll('[data-testid="pi-supply-tier-group"]').map(group => group.text())).toEqual([
      en.pi.tiers.P1,
      en.pi.tiers.P2,
      'Tier unknown',
    ])
  })

  it('shows the quantity of a launchpad, an empty cell when it does not consume the product and unknown for an excluded launchpad', async () => {
    const wrapper = await mountTab()

    expect(numbersOf(cellOf(wrapper, COOLANT, ALPHA_KEY).text())).toBe('4000')
    expect(numbersOf(cellOf(wrapper, COOLANT, BETA_KEY).text())).toBe('1100')
    expect(cellOf(wrapper, FERTILIZER, BETA_KEY).text()).toBe('')
    expect(cellOf(wrapper, COOLANT, GAMMA_KEY).text()).toBe(en.pi.supply.unknown)
  })

  it('totals each product over the known launchpads and leaves the excluded one out', async () => {
    const wrapper = await mountTab()

    expect(numbersOf(totalOf(wrapper, COOLANT).text())).toBe('5100')
    expect(numbersOf(totalOf(wrapper, FERTILIZER).text())).toBe('2000')
    expect(numbersOf(totalOf(wrapper, PLASMOIDS).text())).toBe('800')
  })

  it('shows the m3 to bring per launchpad with unknown for the excluded one and the sum of the known ones in the total', async () => {
    const wrapper = await mountTab()

    expect(numbersOf(bringOf(wrapper, ALPHA_KEY).text())).toBe('4800')
    expect(numbersOf(bringOf(wrapper, BETA_KEY).text())).toBe('2860')
    expect(bringOf(wrapper, GAMMA_KEY).text()).toBe(en.pi.supply.unknown)
    expect(numbersOf(wrapper.get('[data-testid="pi-supply-total-bring"]').text())).toBe('7660')
  })
})

describe('PiSupplyTab transposed grid unknown tiers', () => {
  it('puts every product in a single Tier unknown group sorted by name when the catalog is not loaded', async () => {
    const wrapper = await mountTab(referenceLaunchpads(), null)

    expect(layout(wrapper)).toEqual([
      'tier:unknown',
      `type:${COOLANT}`,
      `type:${FERTILIZER}`,
      `type:${MECHANICAL_PARTS}`,
      `type:${PLASMOIDS}`,
    ])
    expect(wrapper.get('[data-testid="pi-supply-tier-group"]').text()).toBe('Tier unknown')
    expect(wrapper.findAll('[data-testid="tier-badge"]')).toHaveLength(0)
  })

  it('sorts a product without name by its type id label', async () => {
    const wrapper = await mountTab(
      [alphaLaunchpad({ feeds: [feedOf(COOLANT, { dailyRate: 1_000, volumePerUnit: 1 }), feedOf(FERTILIZER, { typeName: null, dailyRate: 500, volumePerUnit: 0.4 })] })],
      null,
    )

    expect(layout(wrapper)).toEqual(['tier:unknown', `type:${FERTILIZER}`, `type:${COOLANT}`])
    expect(wrapper.get(`[data-testid="pi-supply-product-row"][data-type-id="${FERTILIZER}"]`).text()).toContain(`#${FERTILIZER}`)
  })
})

describe('PiSupplyTab transposed grid tier filter', () => {
  it('keeps only the P2 group header and its two rows when P2 is picked', async () => {
    const wrapper = await mountTab()

    await pickTier(wrapper, 'P2')

    expect(layout(wrapper)).toEqual(['tier:P2', `type:${COOLANT}`, `type:${MECHANICAL_PARTS}`])
  })

  it('drops the header of a group left without row', async () => {
    const wrapper = await mountTab()

    await pickTier(wrapper, 'P1')

    expect(groupTiers(wrapper)).toEqual(['P1'])
  })
})

describe('PiSupplyTab character filter', () => {
  it('offers All and one chip per character sorted by name with All pressed by default and the full name in the title', async () => {
    const wrapper = await mountTab([alphaLaunchpad({ characterName: LONG_CHARACTER_NAME }), betaLaunchpad(), gammaLaunchpad({ characterName: LONG_CHARACTER_NAME })], CATALOG, [
      colonyOf('colony-alpha', LONG_CHARACTER_NAME),
      colonyOf('colony-beta', PILOT_TWO.characterName),
      colonyOf('colony-gamma', LONG_CHARACTER_NAME),
    ])

    const chips = wrapper.findAll('[data-testid="pi-supply-character-filter"] button')
    expect(chips.map(chip => chip.attributes('data-character-id'))).toEqual(['all', String(PILOT_TWO.characterId), String(PILOT_ONE.characterId)])
    expect(chips.map(chip => chip.attributes('aria-pressed'))).toEqual(['true', 'false', 'false'])
    expect(characterChip(wrapper, PILOT_ONE.characterId).attributes('title')).toBe(LONG_CHARACTER_NAME)
    expect(characterChip(wrapper, PILOT_ONE.characterId).classes()).toContain('truncate')
    const header = wrapper.get(`[data-testid="pi-supply-launchpad"][data-launchpad-key="${ALPHA_KEY}"] [data-testid="pi-supply-row-character"]`)
    expect(header.attributes('title')).toBe(LONG_CHARACTER_NAME)
    expect(header.classes()).toContain('truncate')
  })

  it('shows only the launchpads, products, total and m3 of the picked character', async () => {
    const wrapper = await mountTab()

    await pickCharacter(wrapper, PILOT_TWO.characterId)

    expect(characterChip(wrapper, PILOT_TWO.characterId).attributes('aria-pressed')).toBe('true')
    expect(columnKeys(wrapper)).toEqual([BETA_KEY])
    expect(layout(wrapper)).toEqual([
      'tier:P2',
      `type:${COOLANT}`,
      `type:${MECHANICAL_PARTS}`,
      'tier:unknown',
      `type:${PLASMOIDS}`,
    ])
    expect(numbersOf(totalOf(wrapper, COOLANT).text())).toBe('1100')
    expect(numbersOf(wrapper.get('[data-testid="pi-supply-total-bring"]').text())).toBe('2860')
  })

  it('warns only about the capacity of the visible launchpads', async () => {
    const wrapper = await mountTab()
    await setDays(wrapper, '7')
    expect(wrapper.findAll('[data-testid="pi-supply-capacity-warning"]')).toHaveLength(2)

    await pickCharacter(wrapper, PILOT_TWO.characterId)

    const warnings = wrapper.findAll('[data-testid="pi-supply-capacity-warning"]')
    expect(warnings).toHaveLength(1)
    expect(warnings[0].text()).toContain('Beta')
  })

  it('keeps the copy of the load, the excluded message and the stock to character block on every launchpad', async () => {
    const wrapper = await mountTab()
    const recipientsBefore = recipients(wrapper)
    expect(recipientsBefore).toEqual([PILOT_ONE.characterName, PILOT_TWO.characterName])

    await pickCharacter(wrapper, PILOT_TWO.characterId)
    await wrapper.get('[data-testid="pi-supply-copy"]').trigger('click')
    await flushPromises()

    expect(writeText).toHaveBeenCalledWith('Coolant\t5100\nMechanical Parts\t2400\nFertilizer\t2000\nPlasmoids\t800')
    expect(wrapper.get('[data-testid="pi-supply-excluded"]').text()).toContain('1')
    expect(recipients(wrapper)).toEqual(recipientsBefore)
  })

  it('falls back to All when the picked character has no fed launchpad after a refetch', async () => {
    const wrapper = await mountTab()
    await pickCharacter(wrapper, PILOT_TWO.characterId)
    expect(columnKeys(wrapper)).toEqual([BETA_KEY])

    served = [alphaLaunchpad(), gammaLaunchpad()]
    usePlanetaryStore().lastSyncAt = '2026-12-21T10:00:00.000Z'
    await flushPromises()

    expect(wrapper.findAll('[data-testid="pi-supply-character-filter"] button').map(chip => chip.attributes('data-character-id'))).toEqual(['all', String(PILOT_ONE.characterId)])
    expect(characterChip(wrapper, 'all').attributes('aria-pressed')).toBe('true')
    expect(columnKeys(wrapper)).toEqual([ALPHA_KEY, GAMMA_KEY])
  })

  it('still shows the character group with a single character', async () => {
    const wrapper = await mountTab([alphaLaunchpad()])

    expect(wrapper.findAll('[data-testid="pi-supply-character-filter"] button').map(chip => chip.attributes('data-character-id'))).toEqual(['all', String(PILOT_ONE.characterId)])
  })
})
