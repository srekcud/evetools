import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent, h, ref, toRef } from 'vue'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import SourcingToActBlock from '@/components/group-industry/SourcingToActBlock.vue'
import { useContainerStationsFeed } from '@/composables/useContainerStationsFeed'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupStationQuantitiesStore } from '@/stores/group-industry/stationQuantities'
import type { ProjectContainerStation } from '@/stores/group-industry/containerStations'
import type { ContainerVerification, StationQuantity, TypeStationQuantities } from '@/stores/group-industry/types'
import { BOM_LINE_DEFAULTS } from '../../bomLineDefaults'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const PROJECT_ID = 'project-nomad'
const STATIONS_PATH = `/industry/projects/${PROJECT_ID}/container-stations`
const PLACE_PATH = `/industry/projects/${PROJECT_ID}/containers`
const A4B_LOCATION_ID = 1_042_000_000_001
const D_BAMJ_LOCATION_ID = 1_042_000_000_002
const HOME_LOCATION_ID = 60_003_760
const JITA_LOCATION_ID = 60_003_761

const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })

function station(overrides: Partial<ProjectContainerStation>): ProjectContainerStation {
  return {
    structureId: 'structure-a4b',
    structureName: 'A4B-V5',
    locationId: A4B_LOCATION_ID,
    solarSystemId: 30_000_001,
    container: null,
    proposedNames: ['1_Srek A4B-V5'],
    awaitsContainer: true,
    ...overrides,
  }
}

const AWAITING_A4B = station({})
const AWAITING_D_BAMJ = station({ structureId: 'structure-d-bamj', structureName: 'D-BAMJ', locationId: D_BAMJ_LOCATION_ID, proposedNames: ['1_Srek D-BAMJ'] })
const COVERED_HOME = station({ structureId: 'structure-home', structureName: 'Home', locationId: HOME_LOCATION_ID, container: { id: 'container-home', name: '1_Srek' }, proposedNames: [], awaitsContainer: false })
const NOTHING_TO_BRING = station({ structureId: 'structure-idle', structureName: 'Idle', locationId: 1, awaitsContainer: false })

let served: ProjectContainerStation[] = []

const Host = defineComponent({
  props: { projectId: { type: String, required: true }, containerNames: { type: Array<string>, required: true }, canPlace: Boolean },
  emits: ['showMaterials', 'showContainers'],
  setup(props, { emit }) {
    useContainerStationsFeed(toRef(props, 'projectId'), toRef(props, 'containerNames'), ref(true))
    return () => h(SourcingToActBlock, {
      projectId: props.projectId,
      canPlace: props.canPlace,
      onShowMaterials: () => emit('showMaterials'),
      onShowContainers: () => emit('showContainers'),
    })
  },
})

async function mountBlock(canPlace = true, containerNames: string[] = []): Promise<VueWrapper> {
  setActivePinia(createPinia())
  vi.spyOn(useGroupProjectStore(), 'fetchProjectDetail').mockResolvedValue(undefined)
  const wrapper = mount(Host, { props: { projectId: PROJECT_ID, containerNames, canPlace }, global: { plugins: [i18n] } })
  await flushPromises()
  return wrapper
}

function shown(wrapper: VueWrapper, testId: string): string {
  const found = wrapper.find(`[data-testid="${testId}"]`)
  return found.exists() ? found.text().replace(/\s+/g, ' ') : 'absent'
}

function verification(bomItemId: string, overrides: Partial<ContainerVerification>): ContainerVerification {
  return {
    bomItemId,
    typeId: 34,
    typeName: 'Tritanium',
    requiredQuantity: 100,
    containerQuantity: 100,
    consumedQuantity: 0,
    status: 'verified',
    unknownReason: null,
    assetsSyncedAt: null,
    missingContainerNames: [],
    unknownLineNames: [],
    stockStations: [],
    ...overrides,
  }
}

function needAtHome(): TypeStationQuantities {
  const stations: StationQuantity[] = [{ locationId: HOME_LOCATION_ID, stationName: 'Home', needed: 100, consumed: 0, inProduction: 0, onSite: 0, out: 0, toBring: 100, inTransit: 0, unknownReason: null }]
  return { typeId: 34, typeName: 'Tritanium', lineIds: [], unknownReason: null, stations }
}

enableAutoUnmount(afterEach)

beforeEach(() => {
  served = [AWAITING_A4B, AWAITING_D_BAMJ, COVERED_HOME, NOTHING_TO_BRING]
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (path: string, options?: RequestInit) => {
    if (path === PLACE_PATH) {
      served = served.map(entry => (entry.locationId === JSON.parse(String(options?.body)).locationId ? { ...entry, awaitsContainer: false } : entry))
      return undefined
    }
    return path === STATIONS_PATH ? served : undefined
  })
})

describe('SourcingToActBlock', () => {
  it('lists each station of the plan that awaits a container with the container to create', async () => {
    const wrapper = await mountBlock()

    expect(apiRequest).toHaveBeenCalledWith(STATIONS_PATH)
    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toContain('Stations of the plan without a project container: A4B-V5: create the container "1_Srek A4B-V5"')
    expect(shown(wrapper, `missing-container-station-${D_BAMJ_LOCATION_ID}`)).toContain('D-BAMJ: create the container "1_Srek D-BAMJ"')
  })

  it('lists every container name of the project without offering to create one', async () => {
    served = [station({ proposedNames: ['1_Srek', '1_Srek_bis'] })]

    const wrapper = await mountBlock()

    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toContain('A4B-V5: create the container "1_Srek, 1_Srek_bis"')
    expect(wrapper.find('[data-testid="missing-container-place"]').exists()).toBe(false)
  })

  it('does not list a station that has its container or has nothing left to bring', async () => {
    const wrapper = await mountBlock()

    expect(shown(wrapper, `missing-container-station-${HOME_LOCATION_ID}`)).toBe('absent')
    expect(shown(wrapper, 'missing-container-station-1')).toBe('absent')
  })

  it('disappears when nothing needs an action', async () => {
    served = [COVERED_HOME, NOTHING_TO_BRING]

    const wrapper = await mountBlock()

    expect(shown(wrapper, 'sourcing-to-act')).toBe('absent')
  })

  it('creates the container of a station through the placing action then drops the station from the block', async () => {
    const wrapper = await mountBlock()

    await wrapper.find(`[data-testid="missing-container-station-${A4B_LOCATION_ID}"] [data-testid="missing-container-place"]`).trigger('click')
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(PLACE_PATH, { method: 'POST', body: JSON.stringify({ locationId: A4B_LOCATION_ID }) })
    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toBe('absent')
    expect(shown(wrapper, `missing-container-station-${D_BAMJ_LOCATION_ID}`)).toContain('D-BAMJ')
    expect(useGroupProjectStore().fetchProjectDetail).toHaveBeenCalledWith(PROJECT_ID)
  })

  it('offers no placing action to a member who cannot manage the containers', async () => {
    const wrapper = await mountBlock(false)

    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toContain('A4B-V5')
    expect(wrapper.find('[data-testid="missing-container-place"]').exists()).toBe(false)
  })

  it('shows the refusal and keeps the station when the container cannot be created', async () => {
    const wrapper = await mountBlock()
    vi.mocked(apiRequest).mockImplementation(async (path: string) => {
      if (path === PLACE_PATH) throw new Error('A personal stock container has this name')
      return path === STATIONS_PATH ? served : undefined
    })

    await wrapper.find(`[data-testid="missing-container-station-${A4B_LOCATION_ID}"] [data-testid="missing-container-place"]`).trigger('click')
    await flushPromises()

    expect(shown(wrapper, 'missing-container-error')).toBe('A personal stock container has this name')
    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toContain('A4B-V5')
  })

  it('reads the stations again when the container names of the project change', async () => {
    const wrapper = await mountBlock(true, ['1_Srek'])
    vi.mocked(apiRequest).mockClear()

    await wrapper.setProps({ containerNames: ['1_Srek', '2_Srek'] })
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(STATIONS_PATH)
  })

  it('shows an error instead of crashing when the answer is not a list of stations', async () => {
    vi.mocked(apiRequest).mockImplementation(async () => undefined)

    const wrapper = await mountBlock()

    expect(shown(wrapper, 'missing-container-error')).toBe('Unexpected answer for the container stations')
  })

  it('shows the read failure instead of an empty block', async () => {
    vi.mocked(apiRequest).mockImplementation(async () => {
      throw new Error('Server error')
    })

    const wrapper = await mountBlock()

    expect(shown(wrapper, 'missing-container-error')).toBe('Server error')
  })

  it('lists the containers not found and sends the owner to the containers block', async () => {
    served = []
    const wrapper = await mountBlock()
    useGroupProjectStore().containerVerification = [verification('line-1', { status: 'container_not_found', missingContainerNames: ['1_Srek'] })]
    await flushPromises()

    expect(shown(wrapper, 'sourcing-to-act-container-missing')).toContain('Container not found: "1_Srek"')

    await wrapper.find('[data-testid="sourcing-to-act-container-missing"] button').trigger('click')
    expect(wrapper.emitted('showContainers')).toHaveLength(1)
  })

  it('counts the materials that are not where the job runs in one line that shows them', async () => {
    served = []
    const wrapper = await mountBlock()
    const projectStore = useGroupProjectStore()
    projectStore.bomItems = [{ ...BOM_LINE_DEFAULTS, id: 'line-1', typeId: 34, typeName: 'Tritanium', remainingQuantity: 0 } as never]
    projectStore.containerVerification = [verification('line-1', { stockStations: [{ locationId: JITA_LOCATION_ID, stationName: 'Jita IV', quantity: 100 }] })]
    useGroupStationQuantitiesStore().quantities = [needAtHome()]
    await flushPromises()

    expect(shown(wrapper, 'sourcing-to-act-not-at-job')).toContain('1 material is not where the job runs')

    await wrapper.find('[data-testid="sourcing-to-act-show-materials"]').trigger('click')
    expect(wrapper.emitted('showMaterials')).toHaveLength(1)
  })
})
