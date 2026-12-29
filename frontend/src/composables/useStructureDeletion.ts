import { ref } from 'vue'
import { useIndustryStore } from '@/stores/industry'
import type { StructureConfig } from '@/stores/industry'

export function useStructureDeletion() {
  const store = useIndustryStore()

  const showDeleteModal = ref(false)
  const deleteStructureId = ref<string | null>(null)
  const deleteStructureName = ref('')
  const deleteFailed = ref(false)

  function openDeleteModal(structure: StructureConfig) {
    deleteStructureId.value = structure.id
    deleteStructureName.value = structure.name
    showDeleteModal.value = true
  }

  async function confirmDelete() {
    deleteFailed.value = false
    try {
      if (deleteStructureId.value) {
        await store.deleteStructure(deleteStructureId.value)
      }
    } catch {
      deleteFailed.value = true
      return
    }
    showDeleteModal.value = false
    deleteStructureId.value = null
    deleteStructureName.value = ''
  }

  function cancelDelete() {
    deleteFailed.value = false
    showDeleteModal.value = false
    deleteStructureId.value = null
    deleteStructureName.value = ''
  }

  return { showDeleteModal, deleteStructureName, deleteFailed, openDeleteModal, confirmDelete, cancelDelete }
}
