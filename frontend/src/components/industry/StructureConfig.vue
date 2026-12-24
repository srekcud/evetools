<script setup lang="ts">
import { computed, onMounted, ref, watch, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore } from '@/stores/industry'
import type { StructureConfig, RigOption, CorporationStructure, StructureSearchResult, StructureBonusPreview } from '@/stores/industry'
import FavoriteSystemsConfig from './FavoriteSystemsConfig.vue'
import RigBonusLabels from './RigBonusLabels.vue'
import StructureListTransfer from './StructureListTransfer.vue'
import BaseModal from '@/components/common/BaseModal.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import { ApiError } from '@/services/api'
import { useFormatters } from '@/composables/useFormatters'
import { useCombobox } from '@/composables/useCombobox'

const { t } = useI18n()
const uid = useId()
const store = useIndustryStore()
const { formatNumber } = useFormatters()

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

const NPC_STATION_FACILITY_TAX_RATE = 0.25
const MIN_FACILITY_TAX_RATE = 0
const MAX_FACILITY_TAX_RATE = 50

const isNpcStation = computed(() => formStructureType.value === 'station')
const enteredFacilityTaxRate = computed<number | null>(() =>
  formFacilityTaxRate.value === '' ? null : formFacilityTaxRate.value,
)
const isFacilityTaxRateOutOfRange = computed(() => {
  const rate = enteredFacilityTaxRate.value
  return !isNpcStation.value && rate != null && (rate < MIN_FACILITY_TAX_RATE || rate > MAX_FACILITY_TAX_RATE)
})

function formatFacilityTaxRate(rate: number): string {
  return t('industry.structures.facilityTaxValue', { rate: formatNumber(rate) })
}

// Rig search state
const rigSearchQuery = ref('')
const showRigDropdown = ref(false)

// ESI structure search
const esiSearchQuery = ref('')
const esiSearchResults = ref<StructureSearchResult[]>([])
const isSearchingEsi = ref(false)
const showEsiSearchDropdown = ref(false)

const corporationStructuresLoaded = ref(false)

const HTTP_CONFLICT = 409
const saveError = ref<string | null>(null)
const loadFailed = ref(false)

const importedLocationIds = computed(() => new Set(
  store.structures.flatMap(s => (s.locationId ? [s.locationId] : [])),
))

function isAlreadyImported(locationId: number): boolean {
  return importedLocationIds.value.has(locationId)
}

function corporationStructureOptionLabel(struct: CorporationStructure): string {
  const parts = [
    struct.locationName,
    `(${struct.solarSystemName || t('industry.structures.unknownSystem')})`,
  ]
  if (struct.sharedConfig) parts.push(`- ${t('industry.structures.rigsConfigured')}`)
  if (isAlreadyImported(struct.locationId)) parts.push(`- ${t('industry.structures.alreadyImportedTag')}`)
  return parts.join(' ')
}

function corporationOwnerSuffix(result: StructureSearchResult): string {
  return result.isCorporationOwned ? ` - ${t('industry.structures.corpStructure')}` : ''
}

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

// Corporation structure selection
const selectedCorpStructure = ref<CorporationStructure | null>(null)
const isKnownCorpStructure = ref(false)

function onCorpStructureSelected() {
  if (selectedCorpStructure.value) {
    const struct = selectedCorpStructure.value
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

    selectedCorpStructure.value = null
  }
}

function clearCorpStructure() {
  formLocationId.value = null
  formSolarSystemId.value = null
  isKnownCorpStructure.value = false
}

// ESI structure search functions
let searchTimeout: number | undefined
const esiSearchError = ref<string | null>(null)
const esiSearchIncomplete = ref(false)

function onEsiSearchInput() {
  clearTimeout(searchTimeout)
  esiSearchError.value = null
  esiSearchIncomplete.value = false
  if (esiSearchQuery.value.length < 3) {
    esiSearchResults.value = []
    showEsiSearchDropdown.value = false
    return
  }
  searchTimeout = window.setTimeout(async () => {
    isSearchingEsi.value = true
    const result = await store.searchStructures(esiSearchQuery.value)
    esiSearchResults.value = result.structures
    esiSearchError.value = result.error || null
    esiSearchIncomplete.value = result.incomplete === true
    showEsiSearchDropdown.value = result.structures.length > 0
    isSearchingEsi.value = false
  }, 500) // Increased debounce to reduce API calls
}

function selectEsiSearchResult(result: StructureSearchResult) {
  formName.value = result.locationName
  formLocationId.value = result.locationId
  formSolarSystemId.value = result.solarSystemId
  if (result.structureType) {
    formStructureType.value = result.structureType
  }
  isKnownCorpStructure.value = result.isCorporationOwned === true
  esiSearchQuery.value = ''
  esiSearchResults.value = []
  showEsiSearchDropdown.value = false
}

const {
  inputAttributes: esiInputAttributes,
  listboxAttributes: esiListboxAttributes,
  statusMessage: esiStatusMessage,
  optionAttributes: esiOptionAttributes,
  isActive: isEsiOptionActive,
  onKeydown: onEsiKeydown,
  onBlur: onEsiBlur,
} = useCombobox({
  items: esiSearchResults,
  isOpen: showEsiSearchDropdown,
  label: () => t('industry.structures.searchByNameEsi'),
  onSelect: selectEsiSearchResult,
})

// The security modifiers depend on the rig (manufacturing, reaction, Thukker): the backend applies them
const securityLabels = {
  highsec: 'High-Sec',
  lowsec: 'Low-Sec',
  nullsec: 'Null-Sec',
}

const structureTypeLabels = computed<Record<string, string>>(() => ({
  station: t('industry.structures.npcStationOption'),
  raitaru: t('industry.structures.typeLabel.raitaru'),
  azbel: t('industry.structures.typeLabel.azbel'),
  sotiyo: t('industry.structures.typeLabel.sotiyo'),
  athanor: t('industry.structures.typeLabel.athanor'),
  tatara: t('industry.structures.typeLabel.tatara'),
  // Legacy support
  engineering_complex: t('industry.structures.typeLabel.engineeringComplexLegacy'),
  refinery: t('industry.structures.typeLabel.refineryLegacy'),
}))

// Map structure type to rig size
const structureSizeMap: Record<string, string> = {
  raitaru: 'M',
  azbel: 'L',
  sotiyo: 'XL',
  athanor: 'M',
  tatara: 'L',
}

const availableRigs = computed(() => {
  if (!store.rigOptions) return []

  const structureSize = structureSizeMap[formStructureType.value]

  // Refineries use reaction rigs
  if (['athanor', 'tatara', 'refinery'].includes(formStructureType.value)) {
    const rigs = store.rigOptions.reaction
    // Filter by size if we know the structure size
    return structureSize ? rigs.filter(r => r.size === structureSize) : rigs
  }
  // Engineering complexes use manufacturing rigs
  if (['raitaru', 'azbel', 'sotiyo', 'engineering_complex'].includes(formStructureType.value)) {
    const rigs = store.rigOptions.manufacturing
    // Filter by size if we know the structure size
    return structureSize ? rigs.filter(r => r.size === structureSize) : rigs
  }
  // NPC stations have no rigs
  return []
})

// Filter rigs based on search query, excluding already selected rigs
const filteredRigs = computed(() => {
  const query = rigSearchQuery.value.toLowerCase().trim()
  if (query.length < 2) return []

  return availableRigs.value.filter((rig) => {
    // Exclude already selected rigs
    if (formRigs.value.includes(rig.name)) return false
    // Match on name
    return rig.name.toLowerCase().includes(query)
  }).slice(0, 10) // Limit to 10 results
})

// Get full rig info for selected rigs
const selectedRigsInfo = computed(() => {
  return formRigs.value.map((rigName) => {
    const rig = availableRigs.value.find((r) => r.name === rigName)
    return rig || { name: rigName, bonus: 0, category: '', size: 'M' as const, targetCategories: [] }
  })
})

// Clear rig search when structure type changes (different rig lists)
watch(formStructureType, () => {
  rigSearchQuery.value = ''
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
  rigSearchQuery.value = ''
  showRigDropdown.value = false
  selectedCorpStructure.value = null
  esiSearchQuery.value = ''
  esiSearchResults.value = []
  showEsiSearchDropdown.value = false
  saveError.value = null
}

const HULLS_OF_LEGACY_TYPE: Record<string, StructureConfig['structureType'][]> = {
  engineering_complex: ['raitaru', 'azbel', 'sotiyo'],
  refinery: ['athanor', 'tatara'],
}

const hullPicks = ref<Record<string, string>>({})
const hullErrors = ref<Record<string, string>>({})

function hullsOf(structure: StructureConfig): StructureConfig['structureType'][] {
  return HULLS_OF_LEGACY_TYPE[structure.structureType] ?? []
}

function isPositive(bonus: number | null): boolean {
  return bonus !== null && bonus > 0
}

function previewTimeBonus(key: 'manufacturingTimeBonus' | 'reactionTimeBonus'): string {
  const preview = bonusPreview.value
  if (!preview) return '…'
  const bonus = preview[key]
  return bonus === null ? t('industry.structures.hullToSpecify.previewValue') : `-${bonus}%`
}

async function applyHull(structure: StructureConfig) {
  const hull = hullPicks.value[structure.id]
  if (!hull) return
  const { [structure.id]: _cleared, ...otherErrors } = hullErrors.value
  hullErrors.value = otherErrors
  try {
    await store.updateStructure(structure.id, { structureType: hull as StructureConfig['structureType'] })
  } catch (e) {
    hullErrors.value = { ...hullErrors.value, [structure.id]: e instanceof ApiError ? e.message : t('industry.structures.saveError') }
  }
}

const isRefinery = computed(() => ['athanor', 'tatara', 'refinery'].includes(formStructureType.value))
const isEngineeringComplex = computed(() => ['raitaru', 'azbel', 'sotiyo', 'engineering_complex'].includes(formStructureType.value))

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
  rigSearchQuery.value = ''
  showRigDropdown.value = false
  showAddForm.value = true
}

function editableFacilityTaxRate(structure: StructureConfig): number | null {
  return structure.structureType === 'station' ? null : structure.facilityTaxRate
}

function facilityTaxRateToUpdate(original: StructureConfig): number | null {
  const rate = enteredFacilityTaxRate.value
  if (isNpcStation.value || rate == null || rate === editableFacilityTaxRate(original)) {
    return null
  }
  return rate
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

// Delete confirmation modal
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

const MAX_RIGS = 3

const canAddMoreRigs = computed(() => formRigs.value.length < MAX_RIGS)

function addRig(rig: RigOption) {
  if (!canAddMoreRigs.value) return
  if (!formRigs.value.includes(rig.name)) {
    formRigs.value.push(rig.name)
  }
  rigSearchQuery.value = ''
  showRigDropdown.value = false
}

function removeRig(rigName: string) {
  const idx = formRigs.value.indexOf(rigName)
  if (idx !== -1) {
    formRigs.value.splice(idx, 1)
  }
}

const showsNoRigFound = computed(() => showRigDropdown.value && rigSearchQuery.value.length >= 2 && filteredRigs.value.length === 0)

const {
  inputAttributes: rigInputAttributes,
  listboxAttributes: rigListboxAttributes,
  statusMessage: rigStatusMessage,
  optionAttributes: rigOptionAttributes,
  isActive: isRigOptionActive,
  onKeydown: onRigKeydown,
  onBlur: onRigBlur,
} = useCombobox({
  items: filteredRigs,
  isOpen: showRigDropdown,
  label: () => t('industry.structures.searchRig'),
  showsNoResults: showsNoRigFound,
  onSelect: addRig,
})

function formatRigName(name: string): string {
  // Remove common prefixes for display
  return name
    .replace('Standup M-Set ', '')
    .replace('Standup L-Set ', '')
    .replace('Standup XL-Set ', '')
}

const CATEGORY_LABEL_KEYS = [
  'basic_small_ship',
  'basic_medium_ship',
  'basic_large_ship',
  'advanced_small_ship',
  'advanced_medium_ship',
  'advanced_large_ship',
  'capital_ship',
  'basic_capital_component',
  'advanced_component',
  'structure_component',
  'equipment',
  'ammunition',
  'drone',
  'fighter',
  'structure',
  'composite_reaction',
  'biochemical_reaction',
  'hybrid_reaction',
  'research',
] as const

const categoryLabels = computed<Record<string, string>>(() => Object.fromEntries(
  CATEGORY_LABEL_KEYS.map(category => [category, t(`industry.structures.categories.${category}`)]),
))

function formatTargetCategories(categories: string[]): string {
  if (!categories || categories.length === 0) return ''
  return categories.map(c => categoryLabels.value[c] || c).join(', ')
}

function formatCategoryBonuses(categoryBonuses: Record<string, number>): string {
  return Object.entries(categoryBonuses)
    .map(([category, bonus]) => `${categoryLabels.value[category] || category}: -${bonus}%`)
    .join(', ')
}

// Bonuses of the configuration being edited, computed by the backend like those of a saved structure
const PREVIEW_DEBOUNCE_MS = 300
const bonusPreview = ref<StructureBonusPreview | null>(null)
const bonusPreviewFailed = ref(false)
let previewTimeout: number | undefined
let previewRequestId = 0

async function refreshBonusPreview() {
  const requestId = ++previewRequestId
  try {
    const preview = await store.previewStructureBonuses({
      securityType: formSecurityType.value,
      structureType: formStructureType.value,
      rigs: [...formRigs.value],
    })
    if (requestId !== previewRequestId) return
    bonusPreview.value = preview
    bonusPreviewFailed.value = false
  } catch (e) {
    if (requestId !== previewRequestId) return
    console.error('Failed to preview structure bonuses:', e)
    bonusPreview.value = null
    bonusPreviewFailed.value = true
  }
}

watch(
  [showAddForm, formStructureType, formSecurityType, formRigs],
  () => {
    clearTimeout(previewTimeout)
    // A response to an earlier configuration must not be shown for this one
    previewRequestId++
    bonusPreview.value = null
    bonusPreviewFailed.value = false
    if (!showAddForm.value) return
    previewTimeout = window.setTimeout(refreshBonusPreview, PREVIEW_DEBOUNCE_MS)
  },
  { deep: true },
)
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
        <div v-if="!editingStructure">
          <label :for="`${uid}-corp-structure`" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.corpStructures') }}</label>
          <div v-if="!corporationStructuresLoaded" class="text-xs text-slate-500">
            {{ t('common.status.loading') }}
          </div>
          <div v-else-if="store.corporationStructures.length === 0" class="text-xs text-slate-500 bg-slate-900/50 rounded-lg p-2 border border-slate-700">
            {{ t('industry.structures.noCorpStructures') }}
          </div>
          <template v-else>
            <select
              v-model="selectedCorpStructure"
              :id="`${uid}-corp-structure`"
              @change="onCorpStructureSelected"
              class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500"
            >
              <option :value="null">-- {{ t('industry.structures.selectStructure') }} --</option>
              <option
                v-for="struct in store.corporationStructures"
                :key="struct.locationId"
                :value="struct"
                :class="{ 'text-slate-500': isAlreadyImported(struct.locationId) }"
              >
                {{ corporationStructureOptionLabel(struct) }}
              </option>
            </select>
            <p class="text-xs text-slate-500 mt-1">
              {{ t('industry.structures.selectOrCustom') }}
            </p>
          </template>

          <!-- ESI Search -->
          <div class="mt-3 relative">
            <label :for="`${uid}-esi-search`" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.searchByNameEsi') }}</label>
            <input
              v-model="esiSearchQuery"
              v-bind="esiInputAttributes"
              :id="`${uid}-esi-search`"
              type="text"
              :placeholder="t('industry.structures.searchStructure')"
              @input="onEsiSearchInput"
              @focus="showEsiSearchDropdown = esiSearchResults.length > 0"
              @blur="onEsiBlur"
              @keydown="onEsiKeydown"
              class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500"
            />
            <div v-if="isSearchingEsi" class="absolute right-3 top-7">
              <LoadingSpinner size="sm" class="text-slate-400" />
            </div>

            <!-- ESI Search Dropdown -->
            <div
              v-if="showEsiSearchDropdown && esiSearchResults.length > 0"
              v-bind="esiListboxAttributes"
              class="absolute z-10 mt-1 w-full bg-slate-800 border border-slate-600 rounded-lg shadow-lg max-h-60 overflow-y-auto"
              @mousedown.prevent
            >
              <div
                v-for="(result, index) in esiSearchResults"
                :key="result.locationId"
                v-bind="esiOptionAttributes(index)"
                role="option"
                tabindex="-1"
                :aria-selected="isEsiOptionActive(index)"
                @keydown.enter.self.stop.prevent="selectEsiSearchResult(result)"
                class="w-full px-3 py-2 hover:bg-slate-700 text-left cursor-pointer"
                :class="{ 'opacity-50': isAlreadyImported(result.locationId), 'bg-slate-700': isEsiOptionActive(index) }"
                @click="selectEsiSearchResult(result)"
              >
                <div class="text-sm text-slate-200">
                  {{ result.isCorporationOwned ? `★ ${result.locationName}` : result.locationName }}
                  <span v-if="result.solarSystemName" class="text-slate-400">({{ result.solarSystemName }})</span>
                  <span v-if="isAlreadyImported(result.locationId)" class="text-table-cell text-slate-400">- {{ t('industry.structures.alreadyImportedTag') }}</span>
                </div>
                <div class="text-xs text-slate-500">
                  {{ result.structureType ? result.structureType.charAt(0).toUpperCase() + result.structureType.slice(1) : t('industry.structures.genericType') }}
                  {{ corporationOwnerSuffix(result) }}
                </div>
              </div>
            </div>
            <p role="status" class="sr-only">{{ esiStatusMessage }}</p>

            <!-- ESI Search Error -->
            <div v-if="esiSearchError" class="mt-1 text-body text-amber-400">
              {{ esiSearchError }}
            </div>
            <div v-else-if="esiSearchIncomplete" class="mt-1 text-body text-amber-400">
              {{ t('industry.structures.searchIncomplete') }}
            </div>
          </div>
        </div>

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

        <div>
          <label for="structure-facility-tax" class="block text-xs text-slate-400 mb-1">{{ t('industry.structures.facilityTaxLabel') }}</label>
          <p v-if="isNpcStation" class="text-sm text-slate-300">
            {{ t('industry.structures.facilityTaxNpcFixed', { rate: formatFacilityTaxRate(NPC_STATION_FACILITY_TAX_RATE) }) }}
          </p>
          <div v-else>
            <input
              id="structure-facility-tax"
              v-model="formFacilityTaxRate"
              type="number"
              :min="MIN_FACILITY_TAX_RATE"
              :max="MAX_FACILITY_TAX_RATE"
              step="0.01"
              inputmode="decimal"
              :placeholder="t('industry.structures.facilityTaxNotSet')"
              :aria-invalid="isFacilityTaxRateOutOfRange"
              class="w-full sm:w-48 px-3 py-2 bg-slate-900 border rounded-lg text-slate-200 text-sm focus:outline-hidden"
              :class="isFacilityTaxRateOutOfRange ? 'border-red-500 focus:border-red-400' : 'border-slate-600 focus:border-cyan-500'"
            />
            <p
              v-if="enteredFacilityTaxRate === null"
              data-testid="facility-tax-unknown-help"
              class="mt-1 text-body text-amber-400"
            >
              {{ t('industry.structures.facilityTaxUnknownHelp') }}
            </p>
            <p v-if="isFacilityTaxRateOutOfRange" class="mt-1 text-body text-red-400">
              {{ t('industry.structures.facilityTaxOutOfRange', { min: MIN_FACILITY_TAX_RATE, max: MAX_FACILITY_TAX_RATE }) }}
            </p>
          </div>
        </div>

        <!-- Rigs Search -->
        <div>
          <label :for="`${uid}-rig-search`" class="block text-xs text-slate-400 mb-2">
            {{ t('industry.structures.rigsLabel') }} - {{ formRigs.length }}/{{ MAX_RIGS }}
          </label>

          <!-- Search Input -->
          <div class="relative">
            <input
              v-model="rigSearchQuery"
              v-bind="rigInputAttributes"
              :id="`${uid}-rig-search`"
              type="text"
              :placeholder="canAddMoreRigs ? t('industry.structures.searchRig') : t('industry.structures.maxRigsReached')"
              :disabled="!canAddMoreRigs"
              class="w-full px-3 py-2 bg-slate-900 border border-slate-600 rounded-lg text-slate-200 text-sm focus:outline-hidden focus:border-cyan-500 disabled:opacity-50 disabled:cursor-not-allowed"
              @focus="showRigDropdown = filteredRigs.length > 0"
              @blur="onRigBlur"
              @keydown="onRigKeydown"
              @input="showRigDropdown = true"
            />

            <!-- Dropdown -->
            <div
              v-if="showRigDropdown && filteredRigs.length > 0"
              v-bind="rigListboxAttributes"
              class="absolute z-10 mt-1 w-full bg-slate-800 border border-slate-600 rounded-lg shadow-lg max-h-60 overflow-y-auto"
              @mousedown.prevent
            >
              <div
                v-for="(rig, index) in filteredRigs"
                :key="rig.name"
                v-bind="rigOptionAttributes(index)"
                role="option"
                tabindex="-1"
                :aria-selected="isRigOptionActive(index)"
                @keydown.enter.self.stop.prevent="addRig(rig)"
                class="w-full px-3 py-2 hover:bg-slate-700 text-left cursor-pointer"
                :class="{ 'bg-slate-700': isRigOptionActive(index) }"
                @click="addRig(rig)"
              >
                <div class="flex items-center justify-between">
                  <span class="text-sm text-slate-200">{{ formatRigName(rig.name) }}</span>
                  <RigBonusLabels :rig="rig" class="ml-2" />
                </div>
                <div class="text-table-cell text-slate-500 mt-0.5">{{ formatTargetCategories(rig.targetCategories) }}</div>
                <div v-if="rig.categoryBonuses" class="text-table-cell text-emerald-400/80 mt-0.5">{{ t('industry.structures.categoryBonusMe', { bonuses: formatCategoryBonuses(rig.categoryBonuses) }) }}</div>
              </div>
            </div>
            <p role="status" class="sr-only">{{ rigStatusMessage }}</p>

            <!-- No results -->
            <div
              v-if="showRigDropdown && rigSearchQuery.length >= 2 && filteredRigs.length === 0"
              class="absolute z-10 mt-1 w-full bg-slate-800 border border-slate-600 rounded-lg shadow-lg p-3 text-sm text-slate-400"
            >
              {{ t('industry.structures.noRigFound') }}
            </div>
          </div>

          <!-- Selected Rigs -->
          <div v-if="formRigs.length > 0" class="mt-3 space-y-1">
            <div
              v-for="rigInfo in selectedRigsInfo"
              :key="rigInfo.name"
              class="bg-slate-900/50 rounded-lg px-3 py-2"
            >
              <div class="flex items-center justify-between">
                <div class="flex items-center gap-2 flex-1 min-w-0">
                  <span class="text-sm text-slate-300 truncate">{{ formatRigName(rigInfo.name) }}</span>
                  <RigBonusLabels :rig="rigInfo" class="shrink-0" />
                </div>
                <button
                  @click="removeRig(rigInfo.name)"
                  class="ml-2 p-1 text-slate-400 hover:text-red-400 hover:bg-slate-700 rounded-sm shrink-0"
                  :title="t('industry.structures.removeRig')"
                  :aria-label="t('industry.structures.removeRig')"
                >
                  <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                  </svg>
                </button>
              </div>
              <div class="text-table-cell text-slate-500 mt-0.5">{{ formatTargetCategories(rigInfo.targetCategories) }}</div>
                <div v-if="rigInfo.categoryBonuses" class="text-table-cell text-emerald-400/80 mt-0.5">{{ t('industry.structures.categoryBonusMe', { bonuses: formatCategoryBonuses(rigInfo.categoryBonuses) }) }}</div>
            </div>
          </div>

          <p v-else class="mt-2 text-xs text-slate-500">
            {{ t('industry.structures.noRigsSelected') }}
          </p>
        </div>

        <!-- Preview Bonus -->
        <div class="bg-slate-900/50 rounded-lg p-3 border border-slate-700">
          <p class="text-body text-slate-400 mb-2">{{ t('industry.structures.bonusPreview') }}</p>
          <div class="space-y-2">
            <div v-if="isEngineeringComplex" class="flex flex-wrap gap-4">
              <div>
                <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.meManufacturing') }}</span>
                <span class="text-sm text-emerald-400 ml-1">{{ bonusPreview ? `-${bonusPreview.manufacturingMaterialBonus}%` : '…' }}</span>
              </div>
              <div>
                <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.teManufacturing') }}</span>
                <span class="text-sm text-amber-400 ml-1">{{ previewTimeBonus('manufacturingTimeBonus') }}</span>
              </div>
            </div>
            <div v-if="isRefinery" class="flex flex-wrap gap-4">
              <div>
                <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.meReactions') }}</span>
                <span class="text-sm text-emerald-400 ml-1">{{ bonusPreview ? `-${bonusPreview.reactionMaterialBonus}%` : '…' }}</span>
              </div>
              <div>
                <span class="text-xs text-slate-500">{{ t('industry.structures.previewBonus.teReactions') }}</span>
                <span class="text-sm text-amber-400 ml-1">{{ previewTimeBonus('reactionTimeBonus') }}</span>
              </div>
            </div>
            <div v-if="formStructureType === 'station'" class="text-slate-500 text-sm">
              {{ t('industry.structures.npcNoBonus') }}
            </div>
            <p v-if="bonusPreviewFailed" class="text-sm text-amber-400">
              {{ t('industry.structures.bonusPreviewUnavailable') }}
            </p>
          </div>
        </div>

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
      <div
        v-for="structure in store.structures"
        :key="structure.id"
        class="bg-slate-800/50 rounded-lg p-4 border border-slate-700 hover:border-slate-600"
      >
        <div class="flex items-start justify-between">
          <div class="flex-1">
            <div class="flex items-center gap-2">
              <h4 class="text-sm font-medium text-slate-200">{{ structure.name }}</h4>
              <span
                v-if="structure.isCorporationStructure"
                class="px-1.5 py-0.5 bg-cyan-900/50 text-cyan-400 text-xs rounded-sm border border-cyan-700/50"
              >
                {{ t('industry.structures.corpBadge') }}
              </span>
            </div>
            <p class="text-xs text-slate-500 mt-1">
              {{ structureTypeLabels[structure.structureType] }} -
              {{ securityLabels[structure.securityType] }}
            </p>
            <p class="text-xs text-slate-500 mt-1">
              {{ t('industry.structures.facilityTax') }}
              <span v-if="structure.facilityTaxRate != null" class="text-slate-300">{{ formatFacilityTaxRate(structure.facilityTaxRate) }}</span>
              <span
                v-else-if="structure.structureType !== 'station'"
                :data-testid="`facility-tax-warning-${structure.id}`"
                class="font-medium text-amber-400"
              >{{ t('industry.structures.facilityTaxNotSet') }}</span>
              <span v-else class="italic">{{ t('industry.structures.facilityTaxNotSet') }}</span>
            </p>
            <div class="flex flex-wrap gap-x-4 gap-y-1 mt-2">
              <template v-if="structure.manufacturingMaterialBonus > 0 || isPositive(structure.manufacturingTimeBonus)">
                <div>
                  <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.meManufacturing') }}</span>
                  <span class="text-sm text-emerald-400 ml-1">-{{ structure.manufacturingMaterialBonus }}%</span>
                </div>
                <div v-if="structure.manufacturingTimeBonus !== null">
                  <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.teManufacturing') }}</span>
                  <span class="text-sm text-amber-400 ml-1">-{{ structure.manufacturingTimeBonus }}%</span>
                </div>
              </template>
              <template v-if="structure.reactionMaterialBonus > 0 || isPositive(structure.reactionTimeBonus)">
                <div>
                  <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.meReactions') }}</span>
                  <span class="text-sm text-emerald-400 ml-1">-{{ structure.reactionMaterialBonus }}%</span>
                </div>
                <div v-if="structure.reactionTimeBonus !== null">
                  <span class="text-xs text-slate-500">{{ t('industry.structures.cardBonus.teReactions') }}</span>
                  <span class="text-sm text-amber-400 ml-1">-{{ structure.reactionTimeBonus }}%</span>
                </div>
              </template>
            </div>
            <div
              v-if="structure.hullToSpecify"
              :data-testid="`hull-to-specify-warning-${structure.id}`"
              class="mt-2 rounded-lg border border-amber-500/40 bg-amber-500/10 p-2"
            >
              <p class="text-sm font-medium text-amber-400">{{ t('industry.structures.hullToSpecify.title') }}</p>
              <p class="text-xs text-amber-300">{{ t('industry.structures.hullToSpecify.hint') }}</p>
              <div class="mt-2 flex flex-wrap items-center gap-2">
                <select
                  v-model="hullPicks[structure.id]"
                  :data-testid="`hull-to-specify-select-${structure.id}`"
                  :aria-label="t('industry.structures.hullToSpecify.pick')"
                  class="rounded-sm border border-slate-600 bg-slate-900 px-2 py-1 text-xs text-slate-200"
                >
                  <option value="">{{ t('industry.structures.hullToSpecify.pick') }}</option>
                  <option v-for="hull in hullsOf(structure)" :key="hull" :value="hull">{{ structureTypeLabels[hull] }}</option>
                </select>
                <button
                  type="button"
                  :data-testid="`hull-to-specify-apply-${structure.id}`"
                  :disabled="!hullPicks[structure.id]"
                  class="rounded-sm bg-amber-500/20 px-2 py-1 text-xs text-amber-300 hover:bg-amber-500/30 disabled:opacity-50"
                  @click="applyHull(structure)"
                >
                  {{ t('industry.structures.hullToSpecify.apply') }}
                </button>
              </div>
              <p v-if="hullErrors[structure.id]" class="mt-1 text-xs text-red-400">{{ hullErrors[structure.id] }}</p>
            </div>
            <div v-if="structure.rigs.length > 0" class="mt-2 flex flex-wrap gap-1">
              <span
                v-for="rig in structure.rigs"
                :key="rig"
                class="px-2 py-0.5 bg-slate-700 text-slate-300 text-xs rounded-sm"
              >
                {{ formatRigName(rig) }}
              </span>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <button
              @click="openEditForm(structure)"
              class="p-1.5 text-slate-400 hover:text-slate-200 hover:bg-slate-700 rounded-sm"
              :title="t('common.actions.edit')"
              :aria-label="t('common.actions.edit')"
            >
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
              </svg>
            </button>
            <button
              @click="openDeleteModal(structure)"
              class="p-1.5 text-slate-400 hover:text-red-400 hover:bg-slate-700 rounded-sm"
              :title="t('common.actions.delete')"
              :aria-label="t('common.actions.delete')"
            >
              <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
              </svg>
            </button>
          </div>
        </div>
      </div>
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
    <BaseModal
      :show="showDeleteModal"
      :title="t('industry.structures.deleteTitle')"
      panel-class="border-slate-700 max-w-md p-6"
      @close="cancelDelete"
    >
      <template #title="{ titleId }">
        <h3 :id="titleId" class="text-lg font-semibold text-slate-200 mb-2">{{ t('industry.structures.deleteTitle') }}</h3>
      </template>
      <p class="text-slate-400 mb-6">
        {{ t('industry.structures.deleteConfirm', { name: deleteStructureName }) }}
      </p>
      <p v-if="deleteFailed" role="alert" data-testid="structure-delete-error" class="text-sm text-red-400 mb-6">
        {{ t('industry.structures.deleteError') }}
      </p>
      <div class="flex gap-3">
        <button
          @click="cancelDelete"
          class="flex-1 py-2 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          @click="confirmDelete"
          class="flex-1 py-2 bg-red-600 hover:bg-red-500 rounded-lg text-white font-medium"
        >
          {{ t('common.actions.delete') }}
        </button>
      </div>
    </BaseModal>

    <!-- Corporation Structure Edit Confirmation Modal -->
    <BaseModal
      :show="showCorpEditModal"
      :title="t('industry.structures.editCorpTitle')"
      panel-class="border-amber-700/50 max-w-md p-6"
      @close="cancelCorpEdit"
    >
      <template #title="{ titleId }">
        <div class="flex items-center gap-3 mb-4">
          <div class="p-2 bg-amber-500/20 rounded-lg">
            <svg class="w-6 h-6 text-amber-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
          </div>
          <h3 :id="titleId" class="text-lg font-semibold text-slate-200">{{ t('industry.structures.editCorpTitle') }}</h3>
        </div>
      </template>
      <p class="text-slate-400 mb-2">
        {{ t('industry.structures.editCorpWarning1') }}
      </p>
      <p class="text-slate-400 mb-6">
        {{ t('industry.structures.editCorpWarning2') }}
      </p>
      <div class="flex gap-3">
        <button
          @click="cancelCorpEdit"
          class="flex-1 py-2 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          @click="confirmCorpEdit"
          class="flex-1 py-2 btn-warning"
        >
          {{ t('common.actions.confirm') }}
        </button>
      </div>
    </BaseModal>
  </div>
</template>
