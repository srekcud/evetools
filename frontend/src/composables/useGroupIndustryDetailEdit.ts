import { computed, ref, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import type { GroupProject } from '@/stores/group-industry/types'
import { useAnnouncer } from '@/composables/useAnnouncer'
import { containerNamesFromText, containerNamesToText } from '@/utils/containerNames'

export interface ProjectEditForm {
  name: string
  containerNames: string
  brokerFeePercent: number | null
  salesTaxPercent: number | null
  private: boolean
  sellStructureId: number | null
  producerCharacterIds: number[] | null
  maxJobDurationDays: number | null
  rawMaterialSafetyMarginPercent: number | null
  fixedRuns: boolean
}

function feeOrNull(percent: number | string | null): number | null {
  return typeof percent === 'number' ? percent : null
}

export function useGroupIndustryDetailEdit(projectId: Readonly<Ref<string>>, project: Readonly<Ref<GroupProject | null>>, onPlanSettingSaved: () => void = () => {}) {
  const { t } = useI18n()
  const projectStore = useGroupProjectStore()
  const { announce } = useAnnouncer()

  // Edit modal state
  const showEditModal = ref(false)
  const editForm = ref<ProjectEditForm>({
    name: '',
    containerNames: '',
    brokerFeePercent: null,
    salesTaxPercent: null,
    private: true,
    sellStructureId: null,
    producerCharacterIds: null,
    maxJobDurationDays: null,
    rawMaterialSafetyMarginPercent: null,
    fixedRuns: false,
  })
  const isEditSaving = ref(false)
  const editError = ref<string | null>(null)

  const editFeesUnknown = computed(() => feeOrNull(editForm.value.brokerFeePercent) === null || feeOrNull(editForm.value.salesTaxPercent) === null)

  const sellStructureChanged = computed(() => editForm.value.sellStructureId !== null && editForm.value.sellStructureId !== project.value?.sellStructureId)

  const producerCharactersChanged = computed(() => {
    const chosen = editForm.value.producerCharacterIds
    if (chosen === null) return false
    const stored = project.value?.producerCharacterIds ?? null
    return stored === null || chosen.length !== stored.length || chosen.some(eveCharacterId => !stored.includes(eveCharacterId))
  })

  const currentSellStructure = computed(() => {
    const current = project.value
    if (!current || current.sellStructureId === null) return null
    return { id: current.sellStructureId, name: current.sellStructureName ?? `Structure ${current.sellStructureId}` }
  })

  function openEditModal(): void {
    if (!project.value) return
    editForm.value = {
      name: project.value.name ?? '',
      containerNames: containerNamesToText(project.value.containerNames),
      brokerFeePercent: project.value.brokerFeePercent,
      salesTaxPercent: project.value.salesTaxPercent,
      private: project.value.private,
      sellStructureId: project.value.sellStructureId,
      producerCharacterIds: project.value.producerCharacterIds ?? null,
      maxJobDurationDays: project.value.maxJobDurationDays ?? null,
      rawMaterialSafetyMarginPercent: project.value.rawMaterialSafetyMarginPercent ?? null,
      fixedRuns: project.value.fixedRuns,
    }
    editError.value = null
    isEditSaving.value = false
    showEditModal.value = true
  }

  async function handleEditSave(): Promise<void> {
    const durationChanged = editForm.value.maxJobDurationDays !== (project.value?.maxJobDurationDays ?? null)
    const fixedRunsChanged = editForm.value.fixedRuns !== project.value?.fixedRuns
    const safetyMarginChanged = editForm.value.rawMaterialSafetyMarginPercent !== (project.value?.rawMaterialSafetyMarginPercent ?? null)
    isEditSaving.value = true
    editError.value = null
    try {
      await projectStore.updateProject(projectId.value, {
        name: editForm.value.name || null,
        containerNames: containerNamesFromText(editForm.value.containerNames),
        brokerFeePercent: feeOrNull(editForm.value.brokerFeePercent),
        salesTaxPercent: feeOrNull(editForm.value.salesTaxPercent),
        private: editForm.value.private,
        ...(sellStructureChanged.value ? { sellStructureId: editForm.value.sellStructureId } : {}),
        ...(producerCharactersChanged.value ? { producerCharacterIds: editForm.value.producerCharacterIds } : {}),
        ...(durationChanged ? { maxJobDurationDays: editForm.value.maxJobDurationDays } : {}),
        ...(fixedRunsChanged ? { fixedRuns: editForm.value.fixedRuns } : {}),
        ...(safetyMarginChanged ? { rawMaterialSafetyMarginPercent: editForm.value.rawMaterialSafetyMarginPercent } : {}),
      } as Partial<GroupProject>)
      if (durationChanged || fixedRunsChanged || safetyMarginChanged) onPlanSettingSaved()
      showEditModal.value = false
      announce(t('groupIndustry.toasts.projectSaved'))
    } catch (e) {
      editError.value = e instanceof Error ? e.message : t('groupIndustry.detail.editError')
      announce(editError.value, 'assertive')
      isEditSaving.value = false
    }
  }

  return { showEditModal, editForm, isEditSaving, editError, editFeesUnknown, currentSellStructure, openEditModal, handleEditSave }
}
