import { createPinia, setActivePinia } from 'pinia'
import { apiRequest } from '@/services/api'
import { useDoctrinesStore } from '@/stores/industry/doctrines'
import {
  FIT_A_ID,
  MERLIN_WING,
  MERLIN_WING_SUMMARY,
  RIFTER_WING,
  RIFTER_WING_ID,
  RIFTER_WING_SUMMARY,
} from '../doctrineFixtures'
import { present } from '../present'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const DOCTRINES_PATH = '/industry/doctrines'
const PASTE = '[Rifter, Fit A]\n200mm AutoCannon I, EMP S\nWarrior I x5'

beforeEach(() => {
  setActivePinia(createPinia())
  vi.mocked(apiRequest).mockReset()
})

describe('doctrines store', () => {
  it('reads the doctrines of the user in the order of the server', async () => {
    vi.mocked(apiRequest).mockResolvedValue([RIFTER_WING_SUMMARY, MERLIN_WING_SUMMARY])
    const store = useDoctrinesStore()

    await store.fetchDoctrines()

    expect(apiRequest).toHaveBeenCalledExactlyOnceWith(DOCTRINES_PATH)
    expect({ loading: store.loading, error: store.error, doctrines: store.doctrines }).toEqual({
      loading: false,
      error: null,
      doctrines: [RIFTER_WING_SUMMARY, MERLIN_WING_SUMMARY],
    })
  })

  it('exposes the API error instead of a silently empty list when the doctrines cannot be read', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('Doctrines unavailable'))
    const store = useDoctrinesStore()

    await store.fetchDoctrines()

    expect({ loading: store.loading, error: store.error, doctrines: store.doctrines }).toEqual({
      loading: false,
      error: 'Doctrines unavailable',
      doctrines: [],
    })
  })

  it('posts the name and the pasted fits and keeps the created doctrine as the selected one', async () => {
    vi.mocked(apiRequest).mockResolvedValue(RIFTER_WING)
    const store = useDoctrinesStore()

    const created = await store.createDoctrine({ name: 'Rifter wing', eft: PASTE })

    expect(created).toEqual(RIFTER_WING)
    const [endpoint, options] = present(vi.mocked(apiRequest).mock.calls[0])
    expect(endpoint).toBe(DOCTRINES_PATH)
    expect(present(options).method).toBe('POST')
    expect(JSON.parse(String(present(options).body))).toEqual({ name: 'Rifter wing', eft: PASTE })
    expect(store.selected).toEqual(RIFTER_WING)
  })

  it('posts a paste to the fits of a doctrine and replaces the selected doctrine by the answer', async () => {
    vi.mocked(apiRequest).mockResolvedValueOnce(MERLIN_WING)
    const store = useDoctrinesStore()
    await store.fetchDoctrine(MERLIN_WING.id)
    vi.mocked(apiRequest).mockResolvedValueOnce(RIFTER_WING)

    await store.addFits(RIFTER_WING_ID, PASTE)

    const [endpoint, options] = present(vi.mocked(apiRequest).mock.calls[1])
    expect(endpoint).toBe(`${DOCTRINES_PATH}/${RIFTER_WING_ID}/fits`)
    expect(present(options).method).toBe('POST')
    expect(JSON.parse(String(present(options).body))).toEqual({ eft: PASTE })
    expect(store.selected).toEqual(RIFTER_WING)
  })

  it('deletes a fit and a doctrine by their identifiers and drops the deleted doctrine from the list', async () => {
    let servedSummaries = [RIFTER_WING_SUMMARY, MERLIN_WING_SUMMARY]
    vi.mocked(apiRequest).mockImplementation((async (endpoint: string, options?: RequestInit) => {
      if (options?.method === 'DELETE') {
        servedSummaries = servedSummaries.filter(summary => endpoint !== `${DOCTRINES_PATH}/${summary.id}`)
        return undefined
      }
      return endpoint === DOCTRINES_PATH ? servedSummaries : RIFTER_WING
    }) as never)
    const store = useDoctrinesStore()
    await store.fetchDoctrines()

    await store.deleteFit(RIFTER_WING_ID, FIT_A_ID)
    await store.deleteDoctrine(RIFTER_WING_ID)

    const deletions = vi.mocked(apiRequest).mock.calls.filter(([, options]) => options?.method === 'DELETE').map(([endpoint]) => endpoint)
    expect(deletions).toEqual([`${DOCTRINES_PATH}/${RIFTER_WING_ID}/fits/${FIT_A_ID}`, `${DOCTRINES_PATH}/${RIFTER_WING_ID}`])
    expect(store.doctrines).toEqual([MERLIN_WING_SUMMARY])
  })
})
