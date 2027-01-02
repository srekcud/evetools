import { mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { defineComponent } from 'vue'
import { useIntelCompanionView } from '@/composables/useIntelCompanionView'
import { apiRequest } from '@/services/api'
import { MAX_RANGE, useIntelMapStore } from '@/stores/intelMap'
import { useIntelCompanionStore } from '@/stores/intelCompanion'
import { useIntelReportsStore } from '@/stores/intelReports'
import type { OwnCharacter } from '@/types/intel'
import { K7_MDS } from '../intel/chatLogFixtures'
import { MINUTE_MS, NOW_MS, reportOf } from '../intel/intelFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const SELECTED_SYSTEM_ID = 30010
const ALT_SYSTEM_ID = 30011

function characterAt(eveCharacterId: number, name: string, solarSystemId: number, isMain: boolean): OwnCharacter {
  return { eveCharacterId, name, isMain, solarSystemId, solarSystemName: `S${solarSystemId}`, online: true }
}

function mapFrom(originSolarSystemId: number, jumpsToThreat: number) {
  const system = (solarSystemId: number, jumps: number) => ({ solarSystemId, solarSystemName: `S${solarSystemId}`, jumps, regionId: 1, regionName: 'Region', security: 0.5, x: null, x2d: null, y2d: null, z: null })
  return { id: 'map', links: [], systems: [system(originSolarSystemId, 0), system(K7_MDS.id, jumpsToThreat)] }
}

function mountedView() {
  let view!: ReturnType<typeof useIntelCompanionView>
  mount(defineComponent({ setup() { view = useIntelCompanionView(); return () => null } }))
  return view
}

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['Date'] })
  vi.setSystemTime(NOW_MS)
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
  vi.mocked(apiRequest).mockImplementation(async (url: string) => {
    const origin = Number(new URL(url, 'http://test').searchParams.get('originSolarSystemId'))
    return mapFrom(origin, origin === SELECTED_SYSTEM_ID ? 4 : 1)
  })
})

afterEach(() => {
  vi.useRealTimers()
})

describe('intel companion view threat origin', () => {
  it('counts the threat jumps from the nearest own character whichever character is selected', async () => {
    const intelStore = useIntelMapStore()
    intelStore.ownCharacters = [characterAt(1, 'Kael Morrow', SELECTED_SYSTEM_ID, true), characterAt(2, 'Kael Morrow II', ALT_SYSTEM_ID, false)]
    useIntelReportsStore().reports = [{ ...reportOf(K7_MDS, 1 * MINUTE_MS), source: 'local' }]
    useIntelCompanionStore().selectedCharacterId = 1
    await Promise.all([intelStore.loadMap(SELECTED_SYSTEM_ID, MAX_RANGE), intelStore.loadMap(ALT_SYSTEM_ID, MAX_RANGE)])

    const view = mountedView()
    await vi.waitFor(() => expect(view.threat.value).toMatchObject({ jumps: 1, characterName: 'Kael Morrow II' }))

    useIntelCompanionStore().selectedCharacterId = 2
    expect(view.threat.value).toMatchObject({ jumps: 1, characterName: 'Kael Morrow II' })
    expect(view.activeCharacter.value?.eveCharacterId).toBe(2)
  })

  it('loads the wide map of every located character so the banner can count from any of them', async () => {
    const intelStore = useIntelMapStore()
    intelStore.ownCharacters = [characterAt(1, 'Kael Morrow', SELECTED_SYSTEM_ID, true), characterAt(2, 'Kael Morrow II', ALT_SYSTEM_ID, false)]
    useIntelCompanionStore().selectedCharacterId = 1

    mountedView()

    await vi.waitFor(() => {
      expect(intelStore.mapOf(ALT_SYSTEM_ID, MAX_RANGE)).not.toBeNull()
      expect(intelStore.mapOf(SELECTED_SYSTEM_ID, MAX_RANGE)).not.toBeNull()
    })
  })
})
