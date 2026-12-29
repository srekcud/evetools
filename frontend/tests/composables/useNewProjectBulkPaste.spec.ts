import { flushPromises } from '@vue/test-utils'
import { ref } from 'vue'
import { useNewProjectBulkPaste } from '@/composables/useNewProjectBulkPaste'
import type { ProjectItem } from '@/components/group-industry/new-project/newProjectItem'
import { apiRequest } from '@/services/api'
import { mountComposable } from './mountComposable'

vi.mock(import('@/services/api'), async importOriginal => ({
  ...(await importOriginal()),
  apiRequest: vi.fn(),
}))

const CATALOG = [
  { typeId: 16227, typeName: 'Ferox', isT2: false },
  { typeId: 22456, typeName: 'Sabre', isT2: false },
]

function mockCatalog() {
  vi.mocked(apiRequest).mockImplementation(async (endpoint: string) => {
    const query = decodeURIComponent(endpoint.split('q=')[1]).toLowerCase()
    return { results: CATALOG.filter(product => product.typeName.toLowerCase().startsWith(query)) }
  })
}

function mountBulkPaste() {
  const items = ref<ProjectItem[]>([])
  const errorMsg = ref<string | null>(null)
  const { result } = mountComposable(() => useNewProjectBulkPaste(items, errorMsg))
  return { items, errorMsg, bulkPaste: result }
}

beforeEach(() => {
  vi.mocked(apiRequest).mockReset()
  mockCatalog()
})

describe('useNewProjectBulkPaste', () => {
  it('adds the recognized lines one item per copy and keeps the other lines in the text', async () => {
    const { items, bulkPaste } = mountBulkPaste()
    bulkPaste.bulkText.value = 'Ferox 2 4 x100 *2\nUnknownShip 2 4 x10'

    await bulkPaste.parseBulkText()

    expect(items.value).toHaveLength(2)
    expect(items.value[0]).toMatchObject({ typeId: 16227, meLevel: 2, teLevel: 4, runs: 100 })
    expect(bulkPaste.bulkResults.value.map(result => result.status)).toEqual(['recognized', 'unknown'])
    expect(bulkPaste.bulkText.value).toBe('UnknownShip 2 4 x10')
  })

  it('reports a lookup failure and adds nothing', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('offline'))
    const { items, errorMsg, bulkPaste } = mountBulkPaste()
    bulkPaste.bulkText.value = 'Ferox 2 4 x100'

    await bulkPaste.parseBulkText()

    expect(errorMsg.value).not.toBeNull()
    expect(items.value).toEqual([])
    expect(bulkPaste.isParsingBulk.value).toBe(false)
  })

  it('accepts the suggestion of an unknown line', async () => {
    const { items, bulkPaste } = mountBulkPaste()
    bulkPaste.bulkText.value = 'Fer 2 4 x100'
    await bulkPaste.parseBulkText()

    bulkPaste.acceptSuggestion(0)

    expect(items.value).toMatchObject([{ typeId: 16227, runs: 100 }])
    expect(bulkPaste.bulkResults.value[0].status).toBe('recognized')
    expect(bulkPaste.bulkText.value).toBe('')
  })

  it('corrects a line written with the copies syntax error', async () => {
    const { items, bulkPaste } = mountBulkPaste()
    bulkPaste.bulkText.value = 'Ferox 2 4 100 [3]'
    await bulkPaste.parseBulkText()
    expect(bulkPaste.bulkResults.value[0]).toMatchObject({ status: 'invalid', rejection: 'copiesSyntax' })

    await bulkPaste.correctBulkLine(0)
    await flushPromises()

    expect(items.value).toHaveLength(3)
    expect(bulkPaste.bulkResults.value[0].status).toBe('recognized')
  })

  it('resets the text and the results', async () => {
    const { bulkPaste } = mountBulkPaste()
    bulkPaste.bulkText.value = 'Ferox 2 4 x100'
    await bulkPaste.parseBulkText()

    bulkPaste.reset()

    expect(bulkPaste.bulkResults.value).toEqual([])
    expect(bulkPaste.bulkText.value).toBe('')
  })
})
