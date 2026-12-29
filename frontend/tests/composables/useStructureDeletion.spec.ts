import { flushPromises } from '@vue/test-utils'
import { useStructuresStore } from '@/stores/industry/structures'
import type { StructureConfig } from '@/stores/industry'
import { useStructureDeletion } from '@/composables/useStructureDeletion'
import { apiRequest } from '@/services/api'
import { mountComposable } from './mountComposable'

vi.mock('@/services/api', async importOriginal => ({
  ...(await importOriginal<typeof import('@/services/api')>()),
  apiRequest: vi.fn(),
}))

const KADOR = { id: 'struct-1', name: 'Kador Fortress' } as StructureConfig
const OTHER = { id: 'struct-2', name: 'Other' } as StructureConfig

function mountDeletion() {
  const { result } = mountComposable(useStructureDeletion)
  useStructuresStore().structures = [KADOR, OTHER]
  return result
}

describe('useStructureDeletion', () => {
  beforeEach(() => {
    vi.mocked(apiRequest).mockReset()
  })

  it('opens the confirmation with the name of the structure', () => {
    const deletion = mountDeletion()

    deletion.openDeleteModal(KADOR)

    expect({ shown: deletion.showDeleteModal.value, name: deletion.deleteStructureName.value }).toEqual({ shown: true, name: 'Kador Fortress' })
  })

  it('deletes the structure and closes the confirmation', async () => {
    vi.mocked(apiRequest).mockResolvedValue({})
    const deletion = mountDeletion()
    deletion.openDeleteModal(KADOR)

    await deletion.confirmDelete()

    expect({
      calls: vi.mocked(apiRequest).mock.calls,
      shown: deletion.showDeleteModal.value,
      name: deletion.deleteStructureName.value,
      failed: deletion.deleteFailed.value,
      remaining: useStructuresStore().structures,
    }).toEqual({
      calls: [['/industry/structures/struct-1', { method: 'DELETE' }]],
      shown: false,
      name: '',
      failed: false,
      remaining: [OTHER],
    })
  })

  it('keeps the confirmation open and flags the failure when the deletion fails', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('boom'))
    const deletion = mountDeletion()
    deletion.openDeleteModal(KADOR)

    await deletion.confirmDelete()
    await flushPromises()

    expect({ shown: deletion.showDeleteModal.value, failed: deletion.deleteFailed.value, remaining: useStructuresStore().structures })
      .toEqual({ shown: true, failed: true, remaining: [KADOR, OTHER] })
  })

  it('cancels and forgets the failure', async () => {
    vi.mocked(apiRequest).mockRejectedValue(new Error('boom'))
    const deletion = mountDeletion()
    deletion.openDeleteModal(KADOR)
    await deletion.confirmDelete()

    deletion.cancelDelete()

    expect({ shown: deletion.showDeleteModal.value, failed: deletion.deleteFailed.value, name: deletion.deleteStructureName.value })
      .toEqual({ shown: false, failed: false, name: '' })
  })
})
