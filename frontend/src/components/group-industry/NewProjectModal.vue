<script setup lang="ts">
import { ref, computed, watch, useId, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { DEFAULT_MINIMUM_OUTSIDE_SAVING } from '@/stores/industry/projects'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupProjectReferencesStore } from '@/stores/group-industry/projectReferences'
import { useNewProjectItemSearch } from '@/composables/useNewProjectItemSearch'
import { useNewProjectBulkPaste } from '@/composables/useNewProjectBulkPaste'
import { useNewProjectLineRental } from '@/composables/useNewProjectLineRental'
import { useNewProjectBlacklistDefaults } from '@/composables/useNewProjectBlacklistDefaults'
import type { ProjectPrefill, ProjectPrefillItem } from '@/stores/industry/types'
import type { CreateGroupProjectInput, GroupProject, ProjectTemplate } from '@/stores/group-industry/types'
import BaseModal from '@/components/common/BaseModal.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import ProjectTemplatesPanel from '@/components/group-industry/ProjectTemplatesPanel.vue'
import MaxJobDurationField from '@/components/group-industry/MaxJobDurationField.vue'
import SafetyMarginField from '@/components/group-industry/SafetyMarginField.vue'
import ProjectFixedRunsField from '@/components/group-industry/ProjectFixedRunsField.vue'
import ProducerCharactersSelect from '@/components/group-industry/ProducerCharactersSelect.vue'
import SellStructureSelect from '@/components/group-industry/SellStructureSelect.vue'
import NewProjectAddItemForm from '@/components/group-industry/new-project/NewProjectAddItemForm.vue'
import NewProjectBasicFields from '@/components/group-industry/new-project/NewProjectBasicFields.vue'
import NewProjectBulkPaste from '@/components/group-industry/new-project/NewProjectBulkPaste.vue'
import NewProjectItemsTable from '@/components/group-industry/new-project/NewProjectItemsTable.vue'
import NewProjectLineRentalOverride from '@/components/group-industry/new-project/NewProjectLineRentalOverride.vue'
import type { ProjectItem } from '@/components/group-industry/new-project/newProjectItem'
import { containerNamesFromText } from '@/utils/containerNames'

const DEFAULT_PREFILL_LEVEL = 0
const DEFAULT_PREFILL_RUNS = 1
const INVENTED_BLUEPRINT_TIME_EFFICIENCY = 4

const { t } = useI18n()
const containerNameFieldId = useId()
const groupProjectStore = useGroupProjectStore()
const referencesStore = useGroupProjectReferencesStore()

const props = defineProps<{
  show: boolean
  prefill?: ProjectPrefill | null
  prefillItems?: ProjectPrefillItem[] | null
}>()

const emit = defineEmits<{
  close: []
  created: [project: GroupProject]
}>()

type AddMode = 'add-item' | 'bulk-paste' | 'from-template'
const addMode = ref<AddMode>('add-item')

const items = ref<ProjectItem[]>([])
const blacklistTypeIds = ref<number[]>([])
const blacklistGroupIds = ref<number[]>([])

const projectName = ref('')
const containerNames = ref('')
const containerNamesInForm = computed(() => containerNamesFromText(containerNames.value))
const isPrivate = ref(true)
const isPersonalUse = ref(false)
const usedTemplateId = ref<string | null>(null)
const sellStructureId = ref<number | null>(null)
const selectableSellStructureIds = ref<number[]>([])
const producerCharacterIds = ref<number[] | null>(null)
const maxJobDurationDays = ref<number | null>(null)
const rawMaterialSafetyMarginPercent = ref<number | null>(null)
const fixedRuns = ref(false)
const acceptsOutsideFavoriteSystem = ref(false)
const excludesInvention = ref(false)
const excludesInventionChosen = ref(false)
const minimumOutsideSaving = ref(DEFAULT_MINIMUM_OUTSIDE_SAVING)

const isCreating = ref(false)
const errorMsg = ref<string | null>(null)

const itemSearch = useNewProjectItemSearch(items)
const {
  searchQuery,
  selectedItem,
  showDropdown,
  itemMe,
  itemTe,
  itemRuns,
  onSearchInput,
  selectSearchResult,
  onItemLevelInput,
  addSelectedItem,
} = itemSearch
const bulkPaste = useNewProjectBulkPaste(items, errorMsg)
const { bulkText, isParsingBulk, bulkResults, parseBulkText, acceptSuggestion, correctBulkLine } = bulkPaste
const lineRental = useNewProjectLineRental()
const {
  showLineRentalOverride,
  lineRentalEdited,
  lineRentalLoading,
  lineRentalUnavailable,
  lineRentalRates,
  hasInvalidLineRentalRate,
  toggleLineRentalOverride,
} = lineRental
const blacklistDefaults = useNewProjectBlacklistDefaults(excludesInvention, excludesInventionChosen)
const { blacklistCategories, blacklistDefaultsUnavailable, applyBlacklistDefaults } = blacklistDefaults

watch(() => props.show, (newVal) => {
  if (newVal) {
    resetForm()
    applyPrefill()
    void referencesStore.fetchReferences()
    void applyBlacklistDefaults()
  }
})

onMounted(() => {
  if (props.show) void applyBlacklistDefaults()
})

function applyPrefill() {
  if (props.prefillItems && props.prefillItems.length > 0) {
    items.value = props.prefillItems.map(item => ({ ...item }))
    return
  }
  if (!props.prefill) return
  items.value = [{
    typeId: props.prefill.typeId,
    typeName: props.prefill.typeName,
    meLevel: props.prefill.me ?? DEFAULT_PREFILL_LEVEL,
    teLevel: props.prefill.te ?? (props.prefill.isT2 ? INVENTED_BLUEPRINT_TIME_EFFICIENCY : DEFAULT_PREFILL_LEVEL),
    runs: props.prefill.runs ?? DEFAULT_PREFILL_RUNS,
    ...(props.prefill.decryptorTypeId == null
      ? {}
      : { inventionDecryptorTypeId: props.prefill.decryptorTypeId, inventionDecryptorName: props.prefill.decryptorName }),
  }]
  blacklistTypeIds.value = props.prefill.excludedTypeIds ?? []
}


function resetForm() {
  addMode.value = 'add-item'
  usedTemplateId.value = null
  sellStructureId.value = null
  itemSearch.reset()
  bulkPaste.reset()
  blacklistDefaults.reset()
  lineRental.reset()
  items.value = []
  blacklistTypeIds.value = []
  blacklistGroupIds.value = []
  projectName.value = ''
  containerNames.value = ''
  isPrivate.value = true
  isPersonalUse.value = false
  producerCharacterIds.value = null
  maxJobDurationDays.value = null
  rawMaterialSafetyMarginPercent.value = null
  fixedRuns.value = false
  acceptsOutsideFavoriteSystem.value = false
  excludesInvention.value = false
  excludesInventionChosen.value = false
  minimumOutsideSaving.value = DEFAULT_MINIMUM_OUTSIDE_SAVING
  isCreating.value = false
  errorMsg.value = null
}

function applyTemplate(template: ProjectTemplate) {
  usedTemplateId.value = template.id
  items.value = template.items.map(item => ({ ...item }))
  blacklistTypeIds.value = [...template.blacklistTypeIds]
  blacklistGroupIds.value = [...template.blacklistGroupIds]
  acceptsOutsideFavoriteSystem.value = template.acceptsOutsideFavoriteSystem
  excludesInvention.value = template.excludesInvention
  excludesInventionChosen.value = true
  minimumOutsideSaving.value = template.minimumOutsideSaving
  if (template.sellStructureId !== null && selectableSellStructureIds.value.includes(template.sellStructureId)) {
    sellStructureId.value = template.sellStructureId
  }
  addMode.value = 'add-item'
}

const canCreate = computed(() => items.value.length > 0 || selectedItem.value !== null)

const createBlockedReason = computed(() => {
  if (isCreating.value) return null
  if (!canCreate.value) return t('groupIndustry.modals.newProject.createBlockedNoProduct')
  if (hasInvalidLineRentalRate.value) return t('groupIndustry.modals.newProject.createBlockedRentalRate')
  return null
})

async function handleCreate() {
  if (selectedItem.value !== null) addSelectedItem()
  if (items.value.length === 0) return
  isCreating.value = true
  errorMsg.value = null

  const input: CreateGroupProjectInput = {
    name: projectName.value.trim() || undefined,
    private: isPrivate.value,
    personalUse: isPersonalUse.value,
    items: items.value.map(i => ({
      typeId: i.typeId,
      typeName: i.typeName,
      meLevel: i.meLevel,
      teLevel: i.teLevel,
      runs: i.runs,
      inventionSourceTypeId: i.inventionSourceTypeId,
      inventionDecryptorTypeId: excludesInvention.value ? undefined : i.inventionDecryptorTypeId,
    })),
    containerNames: containerNamesInForm.value.length > 0 ? containerNamesInForm.value : undefined,
    blacklistCategoryKeys: blacklistCategories.value
      .filter(cat => cat.checked)
      .map(cat => cat.id),
    blacklistGroupIds: blacklistGroupIds.value.length > 0 ? blacklistGroupIds.value : undefined,
    blacklistTypeIds: blacklistTypeIds.value.length > 0 ? blacklistTypeIds.value : undefined,
    lineRentalRatesOverride: lineRentalEdited.value
      ? Object.fromEntries(lineRentalRates.value.map(r => [r.key, r.value]))
      : undefined,
    acceptsOutsideFavoriteSystem: acceptsOutsideFavoriteSystem.value,
    excludesInvention: excludesInvention.value,
    minimumOutsideSaving: minimumOutsideSaving.value,
    producerCharacterIds: producerCharacterIds.value ?? undefined,
    maxJobDurationDays: maxJobDurationDays.value ?? undefined,
    rawMaterialSafetyMarginPercent: rawMaterialSafetyMarginPercent.value ?? undefined,
    fixedRuns: fixedRuns.value,
    templateId: usedTemplateId.value ?? undefined,
    sellStructureId: sellStructureId.value ?? undefined,
  }

  try {
    const project = await groupProjectStore.createProject(input)
    emit('created', project)
  } catch (e) {
    errorMsg.value = e instanceof Error ? e.message : t('groupIndustry.modals.newProject.createError')
    isCreating.value = false
  }
}

function handleClose() {
  emit('close')
}
</script>

<template>
  <BaseModal
    :show="show"
    :title="t('groupIndustry.modals.newProject.title')"
    panel-class="border-slate-700 max-w-2xl max-h-[90vh] overflow-y-auto"
    @close="handleClose"
  >

    <!-- Modal Header -->
    <template #title="{ titleId }">
      <div class="px-6 py-5 border-b border-slate-800 flex items-center justify-between">
        <div>
          <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ t('groupIndustry.modals.newProject.title') }}</h2>
          <p class="text-sm text-slate-500 mt-0.5">{{ t('groupIndustry.modals.newProject.subtitle') }}</p>
        </div>
        <button
          class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 flex items-center justify-center text-slate-400 hover:text-slate-200 transition-colors"
          @click="handleClose"
          :aria-label="t('common.actions.close')"
        >
          <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
          </svg>
        </button>
      </div>
    </template>

    <!-- Modal Body -->
    <div class="px-6 py-5 space-y-5">

      <!-- Add Items Section -->
      <div>
        <p class="text-sm font-medium text-slate-300 mb-3 block">{{ t('groupIndustry.modals.newProject.itemsLabel') }}</p>

        <!-- Mode Toggle Tabs -->
        <div class="flex gap-1 mb-3 bg-slate-800/50 rounded-lg p-0.5 w-fit">
          <button
            class="px-3 py-1.5 rounded-md text-xs font-medium transition-colors"
            :class="addMode === 'add-item' ? 'bg-cyan-500/15 text-cyan-400' : 'text-slate-500 hover:text-slate-300'"
            @click="addMode = 'add-item'"
          >
            {{ t('groupIndustry.modals.newProject.addItem') }}
          </button>
          <button
            class="px-3 py-1.5 rounded-md text-xs font-medium transition-colors"
            :class="addMode === 'bulk-paste' ? 'bg-cyan-500/15 text-cyan-400' : 'text-slate-500 hover:text-slate-300'"
            @click="addMode = 'bulk-paste'"
          >
            {{ t('groupIndustry.modals.newProject.bulkPaste') }}
          </button>
          <button
            data-testid="new-project-template-tab"
            class="px-3 py-1.5 rounded-md text-xs font-medium transition-colors"
            :class="addMode === 'from-template' ? 'bg-cyan-500/15 text-cyan-400' : 'text-slate-500 hover:text-slate-300'"
            @click="addMode = 'from-template'"
          >
            {{ t('groupIndustry.modals.newProject.fromTemplate') }}
          </button>
        </div>


        <NewProjectAddItemForm
          v-if="addMode === 'add-item'"
          v-model:search-query="searchQuery"
          v-model:show-dropdown="showDropdown"
          v-model:item-me="itemMe"
          v-model:item-te="itemTe"
          v-model:item-runs="itemRuns"
          :selected-item="selectedItem"
          @search-input="onSearchInput"
          @select="selectSearchResult"
          @level-input="onItemLevelInput"
          @add="addSelectedItem"
        />

        <!-- Mode C: From a template -->
        <ProjectTemplatesPanel v-else-if="addMode === 'from-template'" @use="applyTemplate" />

        <!-- Mode B: Bulk Paste -->
        <NewProjectBulkPaste
          v-else
          v-model:bulk-text="bulkText"
          :results="bulkResults"
          :is-parsing="isParsingBulk"
          @parse="parseBulkText"
          @accept-suggestion="acceptSuggestion"
          @correct="correctBulkLine"
        />
      </div>

      <NewProjectItemsTable v-model:items="items" />

      <NewProjectBasicFields
        v-model:project-name="projectName"
        v-model:is-private="isPrivate"
        v-model:is-personal-use="isPersonalUse"
      />

      <SellStructureSelect
        v-model="sellStructureId"
        @loaded="selectableSellStructureIds = $event"
      />

      <ProducerCharactersSelect v-model="producerCharacterIds" />

      <MaxJobDurationField v-model="maxJobDurationDays" />
      <SafetyMarginField v-model="rawMaterialSafetyMarginPercent" />

      <ProjectFixedRunsField v-model="fixedRuns" />

      <p data-testid="new-project-advanced-hint" class="text-xs text-slate-500">{{ t('groupIndustry.modals.newProject.advancedSettingsHint') }}</p>
      <p v-if="blacklistDefaultsUnavailable" role="alert" class="text-xs text-amber-400">
        {{ t('groupIndustry.modals.newProject.blacklistDefaultsUnavailable') }}
      </p>

      <!-- Corp Container (Optional) -->
      <div>
        <label :for="containerNameFieldId" class="text-sm font-medium text-slate-300 mb-1.5 block">
          {{ t('groupIndustry.modals.newProject.containerLabel') }}
          <span class="text-slate-500 font-normal">({{ t('groupIndustry.modals.newProject.optional') }})</span>
        </label>
        <textarea
          :id="containerNameFieldId"
          v-model="containerNames"
          rows="2"
          :placeholder="t('groupIndustry.modals.newProject.containerPlaceholder')"
          class="form-input w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm text-slate-200 placeholder-slate-500"
        />
        <p class="text-xs text-slate-500 mt-1.5">{{ t('groupIndustry.modals.newProject.containerHint') }}</p>
      </div>

      <NewProjectLineRentalOverride
        v-model:rates="lineRentalRates"
        :expanded="showLineRentalOverride"
        :edited="lineRentalEdited"
        :loading="lineRentalLoading"
        :unavailable="lineRentalUnavailable"
        @toggle="toggleLineRentalOverride"
        @edit="lineRentalEdited = true"
      />

    </div>

    <!-- Modal Footer -->
    <div class="px-6 py-4 border-t border-slate-800">
      <p v-if="errorMsg" class="text-sm text-red-400 mb-3">{{ errorMsg }}</p>
      <p class="text-xs text-slate-500 mb-3">{{ t('groupIndustry.modals.newProject.bomNote') }}</p>
      <p v-if="createBlockedReason" role="status" data-testid="create-blocked-reason" class="text-xs text-amber-400 mb-3">{{ createBlockedReason }}</p>
      <div class="flex items-center justify-end gap-3">
        <button
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
          @click="handleClose"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          class="btn-action px-6 py-2.5 btn-primary text-sm flex items-center gap-2 disabled:opacity-50 disabled:cursor-not-allowed"
          :disabled="!canCreate || isCreating || hasInvalidLineRentalRate"
          @click="handleCreate"
        >
          <LoadingSpinner v-if="isCreating" size="sm" />
          <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
          </svg>
          {{ t('groupIndustry.modals.newProject.createButton') }}
        </button>
      </div>
    </div>

  </BaseModal>
</template>

<style scoped>
:deep(.form-input) {
  transition: border-color 0.15s ease;
}
:deep(.form-input:focus) {
  border-color: var(--color-brand);
  outline: none;
  box-shadow: 0 0 0 2px rgba(14, 165, 233, 0.1);
}

:deep(.btn-action) {
  transition: all 0.15s ease;
}
:deep(.btn-action:hover:not(:disabled)) {
  transform: translateY(-1px);
  box-shadow: 0 4px 12px rgba(0, 0, 0, 0.3);
}
:deep(.btn-action:active:not(:disabled)) {
  transform: translateY(0);
}
</style>
