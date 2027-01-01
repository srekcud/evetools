import { flushPromises } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useSyncStore, type SyncStatus } from '@/stores/sync'
import { useCorporationStructures } from '@/composables/useCorporationStructures'
import {
  CORPORATION_BETA,
  DEEP_CORE,
  FUEL_DEPOT,
  ROCK_HOLLOW,
  STRUCTURES_PATH,
  structuresOf,
  structuresResponse,
} from '../components/mining-module/corporationStructuresFixtures'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

function requestedEndpoints(): string[] {
  return vi.mocked(apiRequest).mock.calls.map(([endpoint, options]) => `${options?.method?.toUpperCase() ?? 'GET'} ${endpoint}`)
}

function reportExtractionsSync(status: SyncStatus): void {
  useSyncStore().syncStatus['corporation-mining-extractions'] = {
    syncType: 'corporation-mining-extractions',
    status,
    progress: status === 'completed' ? 100 : 40,
    message: null,
    data: null,
    timestamp: '2027-01-01T12:00:05+00:00',
  }
}

const ALPHA_WITH_STRUCTURES = structuresOf({ structures: [ROCK_HOLLOW, FUEL_DEPOT] })
const BETA_DENIED = structuresOf({ corporationId: CORPORATION_BETA, access: 'denied', structures: [] })

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('useCorporationStructures loading', () => {
  it('loads one entry per corporation of the user in the order of the API', async () => {
    vi.mocked(apiRequest).mockResolvedValue(structuresResponse(ALPHA_WITH_STRUCTURES, BETA_DENIED))
    const { corporations, hasError, isLoading, load } = useCorporationStructures()

    await load()

    expect(requestedEndpoints()).toEqual([`GET ${STRUCTURES_PATH}`])
    expect(corporations.value).toEqual([ALPHA_WITH_STRUCTURES, BETA_DENIED])
    expect([hasError.value, isLoading.value]).toEqual([false, false])
  })

  it('reports an error and keeps the previous corporations when the load fails', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(structuresResponse(ALPHA_WITH_STRUCTURES)).mockRejectedValueOnce(new Error('HTTP 500'))
    vi.spyOn(console, 'error').mockImplementation(() => {})
    const { corporations, hasError, load } = useCorporationStructures()

    await load()
    await load()

    expect(hasError.value).toBe(true)
    expect(corporations.value).toEqual([ALPHA_WITH_STRUCTURES])
  })
})

describe('useCorporationStructures reload after the extractions sync', () => {
  it('reloads once the extractions sync completes and not while it is running or failed', async () => {
    const refueled = structuresOf({ structures: [{ ...ROCK_HOLLOW, health: 'ok', fuelDays: 20, stage: null }, DEEP_CORE] })
    vi.mocked(apiRequest).mockResolvedValueOnce(structuresResponse(ALPHA_WITH_STRUCTURES)).mockResolvedValueOnce(structuresResponse(refueled))
    const { corporations, load } = useCorporationStructures()
    await load()

    reportExtractionsSync('in_progress')
    await flushPromises()
    reportExtractionsSync('error')
    await flushPromises()
    const requestsBeforeCompletion = requestedEndpoints()
    reportExtractionsSync('completed')
    await flushPromises()

    expect(requestsBeforeCompletion).toEqual([`GET ${STRUCTURES_PATH}`])
    expect(requestedEndpoints()).toEqual([`GET ${STRUCTURES_PATH}`, `GET ${STRUCTURES_PATH}`])
    expect(corporations.value).toEqual([refueled])
  })
})
