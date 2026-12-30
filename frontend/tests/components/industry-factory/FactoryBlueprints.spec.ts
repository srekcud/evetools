import { enableAutoUnmount } from '@vue/test-utils'
import FactoryBlueprints from '@/components/industry-factory/FactoryBlueprints.vue'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import type { BlueprintLibrary, BlueprintLibraryEntry } from '@/stores/industry/types'
import { libraryOf } from '../../blueprintLibraryFixture'
import { mountFactory } from './mountFactory'

enableAutoUnmount(afterEach)

const BLUEPRINTS_URL = '/api/industry/blueprints?usedByRunningJob=1'
const ROWS = '[data-testid="factory-blueprint-row"]'
const SEARCH = '[data-testid="factory-blueprint-search"]'
const SEE_ALL = '[data-testid="factory-blueprints-see-all"]'
const EMPTY = '[data-testid="factory-blueprint-empty"]'

function blueprint(overrides: Partial<BlueprintLibraryEntry>): BlueprintLibraryEntry {
  return {
    typeId: 1000,
    name: 'Ishtar Blueprint',
    kind: 'bpo',
    me: 10,
    te: 20,
    runs: null,
    scope: 'personal',
    ownerName: 'Mira',
    locationId: 60_003_760,
    divisionNumber: null,
    divisionName: null,
    count: 1,
    usedByRunningJob: true,
    productTypeId: 12_005,
    productName: 'Ishtar',
    ...overrides,
  }
}

const ALL_BLUEPRINTS: BlueprintLibraryEntry[] = [
  blueprint({}),
  blueprint({ typeId: 1001, name: 'Vexor Blueprint', kind: 'bpc', me: 2, te: 4, runs: 20, count: 5, usedByRunningJob: false, productName: 'Vexor' }),
]

function inUseOf(blueprints: BlueprintLibraryEntry[], overrides: Partial<BlueprintLibrary> = {}): BlueprintLibrary {
  return libraryOf(blueprints.filter(entry => entry.usedByRunningJob), overrides)
}

async function mountBlueprints(library: BlueprintLibrary = inUseOf(ALL_BLUEPRINTS)) {
  return mountFactory(FactoryBlueprints, {
    answers: { [`GET ${BLUEPRINTS_URL}`]: library },
    seed: () => {
      useBlueprintsStore().inUse = library
    },
  })
}

describe('FactoryBlueprints', () => {
  it('lists only the blueprints in a running job, with their kind, ME and TE, and no search field', async () => {
    const { wrapper } = await mountBlueprints()

    const rows = wrapper.findAll(ROWS)
    expect(rows).toHaveLength(1)
    expect(rows[0].text()).toContain('Ishtar Blueprint')
    expect(rows[0].text()).toContain('ME 10')
    expect(rows[0].attributes('data-in-job')).toBe('true')
    expect(wrapper.text()).not.toContain('Vexor Blueprint')
    expect(wrapper.find(SEARCH).exists()).toBe(false)
  })

  it('links to the full blueprint library of the Production page', async () => {
    const { wrapper } = await mountBlueprints()

    expect(wrapper.get(SEE_ALL).attributes('href')).toBe('/industry/production?tab=blueprints')
  })

  it('says no blueprint is in a running job when none is', async () => {
    const { wrapper } = await mountBlueprints(inUseOf([ALL_BLUEPRINTS[1]]))

    expect(wrapper.findAll(ROWS)).toHaveLength(0)
    expect(wrapper.find(EMPTY).exists()).toBe(true)
    expect(wrapper.find(SEE_ALL).exists()).toBe(true)
  })

  it('says the corporation blueprints are not readable when the corporation state is not known', async () => {
    const { wrapper } = await mountBlueprints(inUseOf(ALL_BLUEPRINTS, { corporationState: 'no_director' }))

    expect(wrapper.get('[data-testid="factory-blueprint-corporation-state"]').attributes('data-state')).toBe('no_director')
  })
})
