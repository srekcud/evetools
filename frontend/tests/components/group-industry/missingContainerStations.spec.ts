import { enableAutoUnmount, flushPromises, mount, type VueWrapper } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { createI18n } from 'vue-i18n'
import en from '@/i18n/locales/en.json'
import fr from '@/i18n/locales/fr.json'
import MissingContainerStations from '@/components/group-industry/MissingContainerStations.vue'
import { apiRequest } from '@/services/api'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { ProjectContainerStation } from '@/stores/group-industry/containerStations'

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

const i18n = createI18n({ legacy: false, locale: 'en', messages: { en, fr } })

function station(overrides: Partial<ProjectContainerStation>): ProjectContainerStation {
  return {
    structureId: 'structure-a4b',
    structureName: 'A4B-V5',
    locationId: A4B_LOCATION_ID,
    solarSystemId: 30_000_001,
    container: null,
    proposedName: '1_Srek A4B-V5',
    awaitsContainer: true,
    ...overrides,
  }
}

const AWAITING_A4B = station({})
const AWAITING_D_BAMJ = station({ structureId: 'structure-d-bamj', structureName: 'D-BAMJ', locationId: D_BAMJ_LOCATION_ID, proposedName: '1_Srek D-BAMJ' })
const COVERED_HOME = station({ structureId: 'structure-home', structureName: 'Home', locationId: HOME_LOCATION_ID, container: { id: 'container-home', name: '1_Srek' }, proposedName: null, awaitsContainer: false })
const NOTHING_TO_BRING = station({ structureId: 'structure-idle', structureName: 'Idle', locationId: 1, awaitsContainer: false })

let served: ProjectContainerStation[] = []

async function mountWarning(canPlace = true, containerNames: string[] = []): Promise<VueWrapper> {
  setActivePinia(createPinia())
  vi.spyOn(useGroupProjectStore(), 'fetchProjectDetail').mockResolvedValue(undefined)
  const wrapper = mount(MissingContainerStations, { props: { projectId: PROJECT_ID, containerNames, canPlace }, global: { plugins: [i18n] } })
  await flushPromises()
  return wrapper
}

function shown(wrapper: VueWrapper, testId: string): string {
  const found = wrapper.find(`[data-testid="${testId}"]`)
  return found.exists() ? found.text().replace(/\s+/g, ' ') : 'absent'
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

describe('MissingContainerStations', () => {
  it('lists each station of the plan that awaits a container with the container to create', async () => {
    const wrapper = await mountWarning()

    expect(apiRequest).toHaveBeenCalledWith(STATIONS_PATH)
    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toContain('A4B-V5: create the container "1_Srek A4B-V5"')
    expect(shown(wrapper, `missing-container-station-${D_BAMJ_LOCATION_ID}`)).toContain('D-BAMJ: create the container "1_Srek D-BAMJ"')
  })

  it('does not list a station that has its container or has nothing left to bring', async () => {
    const wrapper = await mountWarning()

    expect(shown(wrapper, `missing-container-station-${HOME_LOCATION_ID}`)).toBe('absent')
    expect(shown(wrapper, 'missing-container-station-1')).toBe('absent')
  })

  it('shows nothing when no station awaits a container', async () => {
    served = [COVERED_HOME, NOTHING_TO_BRING]

    const wrapper = await mountWarning()

    expect(shown(wrapper, 'missing-container-stations')).toBe('absent')
  })

  it('creates the container of a station through the placing action then drops the station from the warning', async () => {
    const wrapper = await mountWarning()

    await wrapper.find(`[data-testid="missing-container-station-${A4B_LOCATION_ID}"] [data-testid="missing-container-place"]`).trigger('click')
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(PLACE_PATH, { method: 'POST', body: JSON.stringify({ locationId: A4B_LOCATION_ID }) })
    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toBe('absent')
    expect(shown(wrapper, `missing-container-station-${D_BAMJ_LOCATION_ID}`)).toContain('D-BAMJ')
    expect(useGroupProjectStore().fetchProjectDetail).toHaveBeenCalledWith(PROJECT_ID)
  })

  it('offers no placing action to a member who cannot manage the containers', async () => {
    const wrapper = await mountWarning(false)

    expect(shown(wrapper, `missing-container-station-${A4B_LOCATION_ID}`)).toContain('A4B-V5')
    expect(wrapper.find('[data-testid="missing-container-place"]').exists()).toBe(false)
  })

  it('shows the refusal and keeps the station when the container cannot be created', async () => {
    const wrapper = await mountWarning()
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
    const wrapper = await mountWarning(true, ['1_Srek'])
    vi.mocked(apiRequest).mockClear()

    await wrapper.setProps({ containerNames: ['1_Srek', '2_Srek'] })
    await flushPromises()

    expect(apiRequest).toHaveBeenCalledWith(STATIONS_PATH)
  })

  it('shows an error instead of crashing when the answer is not a list of stations', async () => {
    vi.mocked(apiRequest).mockImplementation(async () => undefined)

    const wrapper = await mountWarning()

    expect(shown(wrapper, 'missing-container-error')).toBe('Unexpected answer for the container stations')
  })

  it('shows the read failure instead of an empty warning', async () => {
    vi.mocked(apiRequest).mockImplementation(async () => {
      throw new Error('Server error')
    })

    const wrapper = await mountWarning()

    expect(shown(wrapper, 'missing-container-error')).toBe('Server error')
  })
})
