<script setup lang="ts">
import { onMounted, ref, watch, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore } from '@/stores/industry'
import type { StructureConfig, CorporationStructure, StructureSearchResult } from '@/stores/industry'
import FavoriteSystemsConfig from './FavoriteSystemsConfig.vue'
import StructureListTransfer from './StructureListTransfer.vue'
import CorpStructureEditModal from './structure-config/CorpStructureEditModal.vue'
import DeleteStructureModal from './structure-config/DeleteStructureModal.vue'
import StructureBonusPreview from './structure-config/StructureBonusPreview.vue'
import StructureCard from './structure-config/StructureCard.vue'
import StructureFacilityTaxField from './structure-config/StructureFacilityTaxField.vue'
import StructureRigPicker from './structure-config/StructureRigPicker.vue'
import StructureSourcePicker from './structure-config/StructureSourcePicker.vue'
import { ApiError } from '@/services/api'
import { securityLabels } from '@/composables/structureTypes'
import { editableFacilityTaxRate, useStructureFacilityTax } from '@/composables/useStructureFacilityTax'
import { useStructureBonusPreview } from '@/composables/useStructureBonusPreview'
import { useStructureDeletion } from '@/composables/useStructureDeletion'
import { useAvailableRigs } from '@/composables/useStructureRigPicker'

const { t } = useI18n()
const uid = useId()
const store = useIndustryStore()

const showAddForm = ref(false)
const editingStructure = ref<StructureConfig | null>(null)

// Form state
const formName = ref('')
const formLocationId = ref<number | null>(null)
// Fallback when the server has not cached the structure yet: it prefers its own cached system
const formSolarSystemId = ref<number | null>(null)
const formSecurityType = ref<'highsec' | 'lowsec' | 'nullsec'>('nullsec')
const formStructureType = ref<string>('raitaru')
const formRigs = ref<string[]>([])
const formFacilityTaxRate = ref<number | ''>('')

const { isNpcStation, enteredFacilityTaxRate, isFacilityTaxRateOutOfRange, facilityTaxRateToUpdate } =
  useStructureFacilityTax(formFacilityTaxRate, formStructureType)

const rigPicker = ref<InstanceType<typeof StructureRigPicker> | null>(null)

const corporationStructuresLoaded = ref(false)

const HTTP_CONFLICT = 409
const saveError = ref<string | null>(null)
const loadFailed = ref(false)

onMounted(async () => {
  store.fetchStructures().catch(() => {
    loadFailed.value = true
  })
  await store.fetchCorporationStructures()
  corporationStructuresLoaded.value = true
})

function reloadStructures() {
  store.fetchStructures().catch(() => {
    loadFailed.value = true
  })
}

const isKnownCorpStructure = ref(false)

function onCorpStructureSelected(struct: CorporationStructure) {
  formName.value = struct.locationName
  formLocationId.value = struct.locationId
  formSolarSystemId.value = struct.solarSystemId

  isKnownCorpStructure.value = struct.isCorporationOwned === true

  // If there's a shared config from another corp member, use it
  if (struct.sharedConfig) {
    formSecurityType.value = struct.sharedConfig.securityType
    formStructureType.value = struct.sharedConfig.structureType
    formRigs.value = [...struct.sharedConfig.rigs]
    formFacilityTaxRate.value = struct.sharedConfig.facilityTaxRate ?? ''
  } else {
    // Use the structure type from ESI data if available
    if (struct.structureType) {
      formStructureType.value = struct.structureType
    }
  }
}

function clearCorpStructure() {
  formLocationId.value = null
  formSolarSystemId.value = null
  isKnownCorpStructure.value = false
}

function onSearchResultSelected(result: StructureSearchResult) {
  formName.value = result.locationName
  formLocationId.value = result.locationId
  formSolarSystemId.value = result.solarSystemId
  if (result.structureType) {
    formStructureType.value = result.structureType
  }
  isKnownCorpStructure.value = result.isCorporationOwned === true
}

const availableRigs = useAvailableRigs(formStructureType)

watch(formStructureType, () => {
  // Remove rigs that are no longer available for this structure type
  const availableNames = new Set(availableRigs.value.map((r) => r.name))
  formRigs.value = formRigs.value.filter((name) => availableNames.has(name))
})

function resetForm() {
  formName.value = ''
  formLocationId.value = null
  formSolarSystemId.value = null
  formSecurityType.value = 'nullsec'
  formStructureType.value = 'raitaru'
  formRigs.value = []
  formFacilityTaxRate.value = ''
  isKnownCorpStructure.value = false
  editingStructure.value = null
  rigPicker.value?.resetRigSearch()
  saveError.value = null
}

function openAddForm() {
  resetForm()
  showAddForm.value = true
}

function openEditForm(structure: StructureConfig) {
  formName.value = structure.name
  formLocationId.value = structure.locationId
  formSecurityType.value = structure.securityType
  formStructureType.value = structure.structureType
  formRigs.value = [...structure.rigs]
  formFacilityTaxRate.value = editableFacilityTaxRate(structure) ?? ''
  isKnownCorpStructure.value = structure.isCorporationStructure
  editingStructure.value = structure
  rigPicker.value?.resetRigSearch()
  showAddForm.value = true
}

function cancelForm() {
  showAddForm.value = false
  resetForm()
}

// Corporation structure edit confirmation modal
const showCorpEditModal = ref(false)
const pendingSave = ref(false)

function hasCorpStructureChanges(): boolean {
  if (!editingStructure.value || !editingStructure.value.isCorporationStructure) {
    return false
  }
  // Check if rigs changed
  const originalRigs = [...editingStructure.value.rigs].sort()
  const newRigs = [...formRigs.value].sort()
  if (JSON.stringify(originalRigs) !== JSON.stringify(newRigs)) {
    return true
  }
  // Check if structure type changed
  if (editingStructure.value.structureType !== formStructureType.value) {
    return true
  }
  // Check if security type changed
  if (editingStructure.value.securityType !== formSecurityType.value) {
    return true
  }
  if (facilityTaxRateToUpdate(editingStructure.value) != null) {
    return true
  }
  return false
}

async function saveStructure() {
  if (isFacilityTaxRateOutOfRange.value) return

  // If editing a corp structure with changes, ask for confirmation
  if (editingStructure.value && hasCorpStructureChanges() && !pendingSave.value) {
    showCorpEditModal.value = true
    return
  }

  saveError.value = null
  try {
    if (editingStructure.value) {
      const facilityTaxRate = facilityTaxRateToUpdate(editingStructure.value)
      await store.updateStructure(editingStructure.value.id, {
        name: formName.value,
        securityType: formSecurityType.value,
        structureType: formStructureType.value as StructureConfig['structureType'],
        rigs: formRigs.value,
        ...(facilityTaxRate != null ? { facilityTaxRate } : {}),
      })
    } else {
      await store.createStructure({
        name: formName.value,
        locationId: formLocationId.value,
        solarSystemId: formSolarSystemId.value,
        securityType: formSecurityType.value,
        structureType: formStructureType.value,
        rigs: formRigs.value,
        facilityTaxRate: isNpcStation.value ? null : enteredFacilityTaxRate.value,
      })
      // The new structure changes the shared corp configs and the "already imported" marks
      await store.fetchCorporationStructures()
    }
    showAddForm.value = false
    resetForm()
    pendingSave.value = false
  } catch (e) {
    pendingSave.value = false
    if (e instanceof ApiError && e.status === HTTP_CONFLICT) {
      const existing = store.structures.find(s => s.locationId === formLocationId.value)
      saveError.value = t('industry.structures.alreadyImported', { name: existing?.name ?? formName.value })
    } else {
      saveError.value = t('industry.structures.saveError')
    }
  }
}

async function confirmCorpEdit() {
  showCorpEditModal.value = false
  pendingSave.value = true
  await saveStructure()
}

function cancelCorpEdit() {
  showCorpEditModal.value = false
  pendingSave.value = false
}

const { bonusPreview, bonusPreviewFailed } = useStructureBonusPreview(showAddForm, formStructureType, formSecurityType, formRigs)

const { showDeleteModal, deleteStructureName, deleteFailed, openDeleteModal, confirmDelete, cancelDelete } = useStructureDeletion()
</script>

<template>
  <div class="bg-slate-900 rounded-xl border border-slate-800 p-6 space-y-4">
    <!-- Favorite systems -->
    <FavoriteSystemsConfig />

    <div class="flex items-center justify-between">
      <h3 class="text-lg font-semibold text-slate-200">{{ t('industry.structures.title') }}</h3>
      <button
        v-if="!showAddForm"
        @click="openAddForm"
        class="px-3 py-1.5 btn-primary text-sm flex items-center gap-2"
      >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        {{ t('common.actions.add') }}
      </button>
    </div>

    <p class="text-sm text-slate-400">
      {{ t('industry.structures.description') }}
    </p>

    <StructureListTransfer @imported="reloadStructures" />

    <!-- Add/Edit Form -->
    <div v-if="showAddForm" class="bg-slate-800/50 rounded-lg p-4 border border-slate-700">
      <h4 class="text-sm font-medium text-slate-300 mb-4">
        {{ editingStructure ? t('industry.structures.editStructure') : t('industry.structures.newStructure') }}
      </h4>

      <div class="space-y-4">
        <!-- Corporation structures dropdown -->
        <StructureSourcePicker
          v-if="!editingStructure"
          :corporation-structures-loaded="corporationStructuresLoaded"
          @corporation-structure-selected="onCorpStructureSelected"
          @search-result-selected="onSearchResultSelected"
        />

        <!-- Selected structure info: corporation sharing only applies to structures owned by the user's corporation -->
        <div v-if="formLocationId" class="bg-cyan-900/20 border border-cyan-700/50 rounded-lg p-3">
          <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
              <svg class="w-4 h-4 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
              </svg>
              <span class="text-sm text-cyan-300">{{ isKnownCorpStructure ? t('industry.structures.corpStructure') : t('industry.structures.linkedStructure') }}</span>
            </div>
            <button
              @click="clearCorpStructure"
              class="text-table-cell text-slate-400 hover:text-slate-200"
            >
              {{ t('industry.structures.switchToCustom') }}
            </button>
          </div>
          <p v-if="isKnownCorpStructure" class="text-body text-slate-400 mt-1">
            {{ t('industry.structures.rigsSharedWithCorp') }}
          </p>
        </div>

        <!-- Name -->
        <div>
          <label :for="`${uid}-name`" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.name') }}</label>
          <input
            v-model="formName"
            :id="`${uid}-name`"
            type="text"
            :placeholder="t('industry.structures.namePlaceholder')"
            class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500"
          />
        </div>

        <!-- Structure Type -->
        <div>
          <label :for="`${uid}-structure-type`" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.structureType') }}</label>
          <select
            v-model="formStructureType"
            :id="`${uid}-structure-type`"
            class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500"
          >
            <optgroup :label="t('industry.structures.typeGroup.npc')">
              <option value="station">{{ t('industry.structures.npcStationOption') }}</option>
            </optgroup>
            <optgroup :label="t('industry.structures.typeGroup.engineeringComplex')">
              <option value="raitaru">{{ t('industry.structures.typeOption.raitaru') }}</option>
              <option value="azbel">{{ t('industry.structures.typeOption.azbel') }}</option>
              <option value="sotiyo">{{ t('industry.structures.typeOption.sotiyo') }}</option>
            </optgroup>
            <optgroup :label="t('industry.structures.typeGroup.refinery')">
              <option value="athanor">{{ t('industry.structures.typeOption.athanor') }}</option>
              <option value="tatara">{{ t('industry.structures.typeOption.tatara') }}</option>
            </optgroup>
          </select>
        </div>

        <!-- Security Type -->
        <div>
          <span :id="`${uid}-security`" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.security') }}</span>
          <div class="flex gap-3" role="group" :aria-labelledby="`${uid}-security`">
            <label
              v-for="(label, key) in securityLabels"
              :key="key"
              class="flex items-center gap-2 cursor-pointer"
            >
              <input
                type="radio"
                :value="key"
                v-model="formSecurityType"
                class="text-cyan-500 focus:ring-cyan-500"
              />
              <span class="text-sm text-slate-300">{{ label }}</span>
            </label>
          </div>
        </div>

        <StructureFacilityTaxField
          v-model="formFacilityTaxRate"
          :is-npc-station="isNpcStation"
          :is-out-of-range="isFacilityTaxRateOutOfRange"
        />

        <!-- Rigs Search -->
        <StructureRigPicker ref="rigPicker" v-model:rigs="formRigs" :structure-type="formStructureType" />

        <!-- Preview Bonus -->
        <StructureBonusPreview :preview="bonusPreview" :failed="bonusPreviewFailed" :structure-type="formStructureType" />

        <p v-if="saveError" role="alert" data-testid="structure-save-error" class="text-sm text-amber-400">{{ saveError }}</p>

        <!-- Actions -->
        <div class="flex gap-3 pt-2">
          <button
            @click="saveStructure"
            :disabled="!formName.trim() || isFacilityTaxRateOutOfRange"
            class="px-4 py-2 btn-primary disabled:bg-slate-600 disabled:cursor-not-allowed text-sm"
          >
            {{ editingStructure ? t('common.actions.save') : t('common.actions.add') }}
          </button>
          <button
            @click="cancelForm"
            class="px-4 py-2 bg-slate-700 hover:bg-slate-600 rounded-lg text-slate-300 text-sm"
          >
            {{ t('common.actions.cancel') }}
          </button>
        </div>
      </div>
    </div>

    <p v-if="loadFailed" role="alert" data-testid="structures-load-error" class="text-sm text-red-400">
      {{ t('industry.structures.loadError') }}
    </p>

    <!-- Structures List -->
    <div v-if="store.structures.length > 0" class="space-y-2">
      <StructureCard
        v-for="structure in store.structures"
        :key="structure.id"
        :structure="structure"
        @edit="openEditForm(structure)"
        @delete="openDeleteModal(structure)"
      />
    </div>

    <!-- Empty State -->
    <div
      v-else-if="!showAddForm && !loadFailed"
      class="text-center py-8 text-slate-500"
    >
      <p>{{ t('industry.structures.noStructures') }}</p>
      <p class="text-sm mt-1">{{ t('industry.structures.noStructuresHint') }}</p>
    </div>

    <!-- Delete Confirmation Modal -->
    <DeleteStructureModal
      :show="showDeleteModal"
      :structure-name="deleteStructureName"
      :failed="deleteFailed"
      @cancel="cancelDelete"
      @confirm="confirmDelete"
    />

    <!-- Corporation Structure Edit Confirmation Modal -->
    <CorpStructureEditModal
      :show="showCorpEditModal"
      @cancel="cancelCorpEdit"
      @confirm="confirmCorpEdit"
    />
  </div>
</template>
