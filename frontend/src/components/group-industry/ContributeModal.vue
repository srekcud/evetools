<script setup lang="ts">
import { ref, computed, watch, useId, onBeforeUnmount } from 'vue'
import { useI18n } from 'vue-i18n'
import BaseModal from '@/components/common/BaseModal.vue'
import IskInput from '@/components/common/IskInput.vue'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { useGroupContributionStore } from '@/stores/group-industry/contribution'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { pendingQuantityOf } from './pendingContributions'
import { projectDisplayNameOf } from './projectDisplayName'
import WalletTransactionsFirst from './WalletTransactionsFirst.vue'
import type {
  BomItem,
  ContributionType,
  ContributionValueSource,
  MaterialValuePreview,
  PurchaseSuggestion,
  LineRentalCategory,
  LineRentalSuggestion,
  SubmitContributionInput,
} from '@/stores/group-industry/types'

const PREVIEW_DEBOUNCE_MILLISECONDS = 300
const MATERIAL_VALUE_SOURCES: ContributionValueSource[] = ['jita_price', 'wallet_purchase']
const LAUNCH_PRICE_VALUE_SOURCES: ContributionValueSource[] = ['jita_price', 'wallet_purchase', 'launch_price']
const VALUE_SOURCE_LABEL_KEYS: Partial<Record<ContributionValueSource, string>> = {
  wallet_purchase: 'walletPurchase',
  jita_price: 'jitaPrice',
  launch_price: 'launchPrice',
}
const BPC_ACTIVITIES = ['invention', 'copy']
const INTERMEDIATE_ACTIVITIES = ['manufacturing', 'reaction']

const LINE_RENTAL_CATEGORY_LABEL_KEYS: Record<LineRentalCategory, string> = {
  component_t1: 'componentT1',
  module_t1: 'moduleT1',
  ship_t1: 'shipT1',
  module_t2: 'moduleT2',
  ship_t2: 'shipT2',
  capital_t1: 'capitalT1',
  capital_t2: 'capitalT2',
}

const { t } = useI18n()
const bomItemFieldId = useId()
const quantityFieldId = useId()
const estimatedValueFieldId = useId()
const noteFieldId = useId()
const projectStore = useGroupProjectStore()
const contributionStore = useGroupContributionStore()
const distributionStore = useGroupDistributionStore()
const { getTypeIconUrl, onImageError } = useEveImages()
const { formatNumber, formatIskFull } = useFormatters()

const props = defineProps<{
  show: boolean
  projectId: string
  prefilledBomItem?: BomItem
}>()

const emit = defineEmits<{
  close: []
  submitted: []
}>()

// Form state
const selectedType = ref<ContributionType>('material')
const selectedBomItemId = ref<string>('')
const quantity = ref<number>(0)
const estimatedValue = ref<number | null>(0)
const lineRentalSuggestion = ref<LineRentalSuggestion | null>(null)
const isSuggestionLoadFailed = ref(false)
const note = ref('')
const isSubmitting = ref(false)
const valueSource = ref<ContributionValueSource>('jita_price')
const valuePreview = ref<MaterialValuePreview | null>(null)
const walletSuggestions = ref<PurchaseSuggestion[]>([])
const isWalletLoadFailed = ref(false)
const isLinkingWalletTransaction = ref(false)
const walletLinkError = ref<string | null>(null)
let walletLoadNumber = 0
const isValuePreviewFailed = ref(false)
let previewTimer: ReturnType<typeof setTimeout> | null = null
let previewRequestNumber = 0

function contributionTypeOf(line: BomItem): ContributionType {
  if (!line.isJob) return 'material'
  return line.activityType !== null && BPC_ACTIVITIES.includes(line.activityType) ? 'bpc' : 'job_install'
}

function isIntermediateLine(line: BomItem): boolean {
  return line.isJob && line.jobGroup === 'component' && line.activityType !== null && INTERMEDIATE_ACTIVITIES.includes(line.activityType)
}

function prefilledQuantityOf(item: BomItem): number {
  const reservation = item.reservations.find(candidate => candidate.isMine)
  return reservation === undefined ? item.remainingQuantity : Math.max(0, reservation.quantity - pendingQuantityOf(item, reservation.participantId))
}

// Reset form when modal opens
watch(() => props.show, (visible) => {
  if (visible) {
    lineRentalSuggestion.value = null
    isSuggestionLoadFailed.value = false
    note.value = ''
    isSubmitting.value = false
    contributionStore.error = null
    valueSource.value = 'jita_price'
    if (props.prefilledBomItem) {
      selectedType.value = contributionTypeOf(props.prefilledBomItem)
      selectedBomItemId.value = props.prefilledBomItem.id
      quantity.value = prefilledQuantityOf(props.prefilledBomItem)
      estimatedValue.value = 0
    } else {
      selectedType.value = 'material'
      selectedBomItemId.value = ''
      quantity.value = 0
      estimatedValue.value = 0
    }
  }
})

// BOM items for dropdown, filtered by type
const isSoloProject = computed(() => projectStore.currentProject?.solo === true)
const projectDisplayName = computed(() => {
  const project = projectStore.currentProject
  return project === null ? '' : projectDisplayNameOf(project)
})

function isClaimableIntermediateLine(line: BomItem): boolean {
  return isIntermediateLine(line) && (line.unclaimedQuantity ?? 0) > 0 && line.launchPrice != null
}

const availableBomItems = computed(() => {
  if (selectedType.value === 'material') {
    const ownedIntermediates = isSoloProject.value
      ? projectStore.jobs.filter(job => !job.isFulfilled && isIntermediateLine(job))
      : projectStore.jobs.filter(isClaimableIntermediateLine)
    return [...projectStore.materials.filter(m => !m.isFulfilled), ...ownedIntermediates]
  }
  // For job_install, bpc, line_rental: show jobs
  return projectStore.jobs.filter(j => !j.isFulfilled)
})

const selectedBomItem = computed(() =>
  projectStore.bomItems.find(i => i.id === selectedBomItemId.value) ?? null
)

const isMaterialValuedFromTheWallet = computed(() =>
  selectedType.value === 'material' && selectedBomItem.value !== null && !selectedBomItem.value.isJob
)

const isGroupIntermediateClaim = computed(() => {
  const line = selectedBomItem.value
  return selectedType.value === 'material' && line !== null && !isSoloProject.value && line.isJob
})

const unlinkedWalletTransactions = computed(() => {
  const line = selectedBomItem.value
  return line === null ? [] : walletSuggestions.value.filter(suggestion => suggestion.typeId === line.typeId && !suggestion.alreadyLinked)
})

async function loadWalletTransactions(): Promise<void> {
  const loadNumber = ++walletLoadNumber
  walletSuggestions.value = []
  isWalletLoadFailed.value = false
  walletLinkError.value = null
  if (!props.show || !isMaterialValuedFromTheWallet.value) return
  try {
    const loaded = await projectStore.fetchPurchaseSuggestions(props.projectId)
    if (loadNumber !== walletLoadNumber) return
    walletSuggestions.value = loaded.suggestions
  } catch {
    if (loadNumber !== walletLoadNumber) return
    isWalletLoadFailed.value = true
  }
}

watch([() => props.show, selectedBomItemId, isMaterialValuedFromTheWallet], loadWalletTransactions)

async function linkWalletTransaction(suggestion: PurchaseSuggestion): Promise<void> {
  const line = selectedBomItem.value
  if (line === null) return
  isLinkingWalletTransaction.value = true
  walletLinkError.value = null
  try {
    await projectStore.createPurchase(props.projectId, line.id, { transactionId: suggestion.transactionUuid })
    walletSuggestions.value = walletSuggestions.value.map(candidate =>
      candidate.transactionId === suggestion.transactionId ? { ...candidate, alreadyLinked: true } : candidate,
    )
    if (selectedBomItem.value !== null) {
      quantity.value = prefilledQuantityOf(selectedBomItem.value)
    }
  } catch (e) {
    walletLinkError.value = e instanceof Error ? e.message : t('groupIndustry.contribute.walletFirst.linkError')
  } finally {
    isLinkingWalletTransaction.value = false
  }
}

watch([selectedType, selectedBomItemId], () => {
  if (isGroupIntermediateClaim.value) {
    quantity.value = selectedBomItem.value?.unclaimedQuantity ?? 0
  } else if (selectedBomItem.value !== null) {
    quantity.value = prefilledQuantityOf(selectedBomItem.value)
  }
})

const isLaunchPriceClaimable = computed(() => {
  const line = selectedBomItem.value
  return isMaterialValuedFromTheWallet.value && line !== null && (line.unclaimedQuantity ?? 0) > 0 && line.launchPrice != null
})

const valueSources = computed(() => isLaunchPriceClaimable.value ? LAUNCH_PRICE_VALUE_SOURCES : MATERIAL_VALUE_SOURCES)

watch(valueSources, (sources) => {
  if (!sources.includes(valueSource.value)) {
    valueSource.value = 'jita_price'
  }
})

function clearPreviewTimer(): void {
  if (previewTimer !== null) {
    clearTimeout(previewTimer)
    previewTimer = null
  }
}

async function loadValuePreview(bomItemId: string, requestedQuantity: number): Promise<void> {
  const requestNumber = ++previewRequestNumber
  try {
    const preview = await contributionStore.fetchMaterialValuePreview(props.projectId, bomItemId, requestedQuantity)
    if (requestNumber !== previewRequestNumber) return
    valuePreview.value = preview
    isValuePreviewFailed.value = false
  } catch {
    if (requestNumber !== previewRequestNumber) return
    valuePreview.value = null
    isValuePreviewFailed.value = true
  }
}

watch([() => props.show, isMaterialValuedFromTheWallet, selectedBomItemId, quantity], () => {
  clearPreviewTimer()
  previewRequestNumber++
  valuePreview.value = null
  isValuePreviewFailed.value = false
  if (!props.show || !isMaterialValuedFromTheWallet.value || !Number.isInteger(quantity.value) || quantity.value <= 0) return
  const bomItemId = selectedBomItemId.value
  const requestedQuantity = quantity.value
  previewTimer = setTimeout(() => {
    previewTimer = null
    void loadValuePreview(bomItemId, requestedQuantity)
  }, PREVIEW_DEBOUNCE_MILLISECONDS)
})

onBeforeUnmount(clearPreviewTimer)

const previewMatchedLabel = computed(() => {
  const preview = valuePreview.value
  if (preview === null) return ''
  if (preview.matchedQuantity === 0 || preview.matchedValue === null) return t('groupIndustry.contribute.valuePreview.noneMatched')
  return t('groupIndustry.contribute.valuePreview.matched', {
    count: formatNumber(preview.matchedQuantity, 0),
    value: formatNumber(preview.matchedValue, 0),
  })
})

const previewUnmatchedLabel = computed(() => {
  const preview = valuePreview.value
  if (preview === null || preview.unmatchedQuantity === 0) return ''
  const key = valueSource.value === 'wallet_purchase' ? 'awaiting' : 'atJita'
  return t(`groupIndustry.contribute.valuePreview.${key}`, { count: formatNumber(preview.unmatchedQuantity, 0) })
})

const requiresEnteredValue = computed(() =>
  selectedType.value === 'job_install' || selectedType.value === 'bpc' || selectedType.value === 'line_rental'
)

const enteredValue = computed(() => estimatedValue.value)

const isEnteredValueMissing = computed(() =>
  (selectedType.value === 'job_install' || selectedType.value === 'bpc') && (enteredValue.value === null || enteredValue.value <= 0)
)

const isFormValid = computed(() => {
  if (!selectedBomItemId.value) return false
  if (quantity.value <= 0) return false
  if (selectedType.value === 'line_rental' && enteredValue.value === null) return false
  if ((selectedType.value === 'job_install' || selectedType.value === 'bpc') && (enteredValue.value === null || enteredValue.value <= 0)) return false
  return true
})

const suggestionCategoryLabel = computed(() => {
  const category = lineRentalSuggestion.value?.category
  return category ? t(`groupIndustry.modals.lineRental.${LINE_RENTAL_CATEGORY_LABEL_KEYS[category]}`) : ''
})

watch(selectedBomItemId, async (bomItemId) => {
  lineRentalSuggestion.value = null
  isSuggestionLoadFailed.value = false
  if (selectedType.value !== 'line_rental') return
  estimatedValue.value = null
  if (!bomItemId) return

  try {
    const suggestion = await contributionStore.fetchLineRentalSuggestion(props.projectId, bomItemId)
    if (selectedBomItemId.value !== bomItemId) return
    lineRentalSuggestion.value = suggestion
    if (suggestion.suggestedValue !== null) {
      estimatedValue.value = suggestion.suggestedValue
    }
  } catch {
    if (selectedBomItemId.value === bomItemId) {
      isSuggestionLoadFailed.value = true
    }
  }
})

const allContributionTypeOptions: { key: ContributionType; icon: string; activeColor: string }[] = [
  {
    key: 'material',
    icon: 'M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4',
    activeColor: 'text-cyan-400',
  },
  {
    key: 'job_install',
    icon: 'M19.428 15.428a2 2 0 00-1.022-.547l-2.387-.477a6 6 0 00-3.86.517l-.318.158a6 6 0 01-3.86.517L6.05 15.21a2 2 0 00-1.806.547M8 4h8l-1 1v5.172a2 2 0 00.586 1.414l5 5c1.26 1.26.367 3.414-1.415 3.414H4.828c-1.782 0-2.674-2.154-1.414-3.414l5-5A2 2 0 009 10.172V5L8 4z',
    activeColor: 'text-amber-400',
  },
  {
    key: 'bpc',
    icon: 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z',
    activeColor: 'text-violet-400',
  },
  {
    key: 'line_rental',
    icon: 'M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4',
    activeColor: 'text-pink-400',
  },
]

const contributionTypeOptions = computed(() =>
  isSoloProject.value ? allContributionTypeOptions.filter(option => option.key !== 'line_rental') : allContributionTypeOptions
)

const REVIEWING_ROLES = ['owner', 'admin']

const isOnlyReviewerOfOwnContributions = computed(() => {
  const reviewers = distributionStore.members.filter(member => member.status === 'accepted' && REVIEWING_ROLES.includes(member.role))
  return projectStore.currentProject?.myRole === 'owner' && reviewers.length === 1
})

const isReviewNoteShown = computed(() => {
  if (isSoloProject.value) return false
  if (projectStore.currentProject?.myRole !== 'owner') return true
  return distributionStore.members.length > 0 && !isOnlyReviewerOfOwnContributions.value
})

function selectType(type: ContributionType): void {
  selectedType.value = type
  // Reset BOM selection when type changes
  if (!availableBomItems.value.some(item => item.id === selectedBomItemId.value)) {
    selectedBomItemId.value = ''
    quantity.value = 0
  }
  estimatedValue.value = 0
}

async function submit(): Promise<void> {
  if (!isFormValid.value) return
  isSubmitting.value = true

  const input: SubmitContributionInput = {
    type: selectedType.value,
    quantity: quantity.value,
  }

  if (selectedBomItemId.value) {
    input.bomItemId = selectedBomItemId.value
  }

  if (requiresEnteredValue.value && enteredValue.value !== null) {
    input.estimatedValue = enteredValue.value
  }

  if (isMaterialValuedFromTheWallet.value && (valueSource.value === 'wallet_purchase' || valueSource.value === 'launch_price')) {
    input.valueSource = valueSource.value
  }

  if (isGroupIntermediateClaim.value) {
    input.valueSource = 'launch_price'
  }

  if (note.value.trim()) {
    input.note = note.value.trim()
  }

  try {
    await contributionStore.submitContribution(props.projectId, input)
    emit('submitted')
  } catch {
    // Error is already set in the store
  } finally {
    isSubmitting.value = false
  }
}
</script>

<template>
  <BaseModal
    :show="show"
    :title="t('groupIndustry.contribute.title')"
    panel-class="border-slate-700 max-w-2xl max-h-[90vh] overflow-y-auto"
    @close="emit('close')"
  >

    <!-- Header -->
    <template #title="{ titleId }">
      <div class="px-6 py-5 border-b border-slate-800 flex items-center justify-between">
        <div>
          <h2 :id="titleId" class="text-lg font-bold text-slate-100">{{ t('groupIndustry.contribute.title') }}</h2>
          <p class="text-sm text-slate-500 mt-0.5">
            {{ t('groupIndustry.contribute.project', { name: projectDisplayName }) }}
          </p>
        </div>
        <button
          @click="emit('close')"
          class="w-8 h-8 rounded-lg bg-slate-800 hover:bg-slate-700 flex items-center justify-center text-slate-400 hover:text-slate-200 transition-colors"
          :aria-label="t('common.actions.close')"
        >
          <svg aria-hidden="true" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
        </button>
      </div>
    </template>

    <!-- Body -->
    <div class="px-6 py-5 space-y-6">

      <!-- Type Selector (4 cards) -->
      <div>
        <p class="text-sm font-medium text-slate-300 mb-3 block">{{ t('groupIndustry.contribute.type') }}</p>
        <div class="grid grid-cols-4 gap-2">
          <button
            v-for="opt in contributionTypeOptions"
            :key="opt.key"
            type="button"
            class="rounded-xl border p-3 cursor-pointer text-center transition-all"
            :class="selectedType === opt.key
              ? 'border-cyan-500/50 bg-cyan-500/5'
              : 'border-slate-700 hover:bg-slate-800/80 hover:border-slate-600'"
            @click="selectType(opt.key)"
          >
            <div
              class="w-8 h-8 mx-auto mb-2 rounded-lg flex items-center justify-center"
              :class="selectedType === opt.key ? 'bg-cyan-500/10' : 'bg-slate-800'"
            >
              <svg
                class="w-4 h-4"
                :class="selectedType === opt.key ? opt.activeColor : 'text-slate-500'"
                fill="none" stroke="currentColor" viewBox="0 0 24 24"
              >
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="opt.icon" />
              </svg>
            </div>
            <span
              class="text-xs font-medium"
              :class="selectedType === opt.key ? opt.activeColor : 'text-slate-500'"
            >
              {{ t(`groupIndustry.contributions.typeLabels.${opt.key}`) }}
            </span>
          </button>
        </div>
      </div>

      <div class="border-t border-slate-800"></div>

      <!-- Form fields -->
      <div class="space-y-4">
        <!-- BOM Item selector -->
        <div>
          <label :for="bomItemFieldId" class="text-sm font-medium text-slate-300 mb-1.5 block">
            {{ selectedType === 'material' ? t('groupIndustry.contribute.item') : t('groupIndustry.contribute.bomStep') }}
          </label>
          <!-- Pre-filled display -->
          <div v-if="selectedBomItem" class="bg-slate-800 border border-cyan-500/50 rounded-lg px-4 py-2.5 text-sm text-slate-200 flex items-center gap-3">
            <div class="w-7 h-7 rounded bg-slate-700 border border-slate-600 overflow-hidden flex-shrink-0">
              <img
                :src="getTypeIconUrl(selectedBomItem.typeId, 32)"
                :alt="selectedBomItem.typeName"
                class="w-full h-full"
                @error="onImageError"
              />
            </div>
            <span>{{ selectedBomItem.typeName }}</span>
            <button
              @click="selectedBomItemId = ''"
              class="text-slate-500 hover:text-slate-300 ml-auto"
              :aria-label="t('common.actions.clear')"
            >
              <svg aria-hidden="true" class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
            </button>
          </div>
          <!-- Dropdown -->
          <select
            v-else
            :id="bomItemFieldId"
            v-model="selectedBomItemId"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm text-slate-300 focus:border-cyan-500 focus:outline-none transition-colors"
          >
            <option value="" disabled>{{ t('groupIndustry.contribute.selectItem') }}</option>
            <option v-for="item in availableBomItems" :key="item.id" :value="item.id">
              {{ item.typeName }}
              <template v-if="item.remainingQuantity > 0"> ({{ t('groupIndustry.contribute.remaining', { quantity: formatNumber(item.remainingQuantity, 0) }) }})</template>
            </option>
          </select>
        </div>

        <p
          v-if="isWalletLoadFailed"
          data-testid="wallet-first-load-error"
          class="text-xs text-amber-400"
        >{{ t('groupIndustry.contribute.walletFirst.loadError') }}</p>
        <WalletTransactionsFirst
          v-else-if="unlinkedWalletTransactions.length > 0"
          :transactions="unlinkedWalletTransactions"
          :is-linking="isLinkingWalletTransaction"
          :link-error="walletLinkError"
          @link="linkWalletTransaction"
        />

        <!-- Quantity -->
        <div>
          <label :for="quantityFieldId" class="text-sm font-medium text-slate-300 mb-1.5 block">{{ t('groupIndustry.contribute.quantity') }}</label>
          <input
            :id="quantityFieldId"
            v-model.number="quantity"
            type="number"
            min="1"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none transition-colors"
            style="font-variant-numeric: tabular-nums;"
          />
        </div>

        <p
          v-if="isMaterialValuedFromTheWallet && unlinkedWalletTransactions.length > 0"
          data-testid="stock-duplicate-hint"
          class="text-xs text-amber-400"
        >{{ t('groupIndustry.contribute.walletFirst.stockHint') }}</p>

        <fieldset v-if="isMaterialValuedFromTheWallet" class="space-y-2">
          <legend class="text-sm font-medium text-slate-300 mb-1.5">{{ t('groupIndustry.contribute.valueSource.title') }}</legend>
          <label
            v-for="source in valueSources"
            :key="source"
            class="flex items-start gap-3 rounded-lg border p-3 cursor-pointer transition-colors"
            :class="valueSource === source ? 'border-cyan-500/50 bg-cyan-500/5' : 'border-slate-700 hover:bg-slate-800/80'"
          >
            <input
              v-model="valueSource"
              type="radio"
              name="contribution-value-source"
              :value="source"
              :data-testid="`value-source-${source}`"
              class="mt-1"
            />
            <span>
              <span class="block text-sm text-slate-200">{{ t(`groupIndustry.contribute.valueSource.${VALUE_SOURCE_LABEL_KEYS[source]}`) }}</span>
              <span class="block text-xs text-slate-500">{{ t(`groupIndustry.contribute.valueSource.${VALUE_SOURCE_LABEL_KEYS[source]}Note`) }}</span>
            </span>
          </label>

          <div v-if="valuePreview !== null && valueSource !== 'launch_price'" data-testid="value-preview" class="rounded-lg border border-cyan-500/30 bg-cyan-500/5 p-3 text-xs text-slate-300 space-y-1">
            <p>{{ previewMatchedLabel }}</p>
            <p v-if="previewUnmatchedLabel" class="text-amber-400">{{ previewUnmatchedLabel }}</p>
          </div>
          <p v-else-if="isValuePreviewFailed && valueSource !== 'launch_price'" data-testid="value-preview-error" class="text-xs text-amber-400">
            {{ t('groupIndustry.contribute.valuePreview.loadError') }}
          </p>
        </fieldset>

        <div v-if="isGroupIntermediateClaim" data-testid="intermediate-claim-note" class="rounded-lg border border-cyan-500/30 bg-cyan-500/5 p-4">
          <p class="text-xs font-medium uppercase tracking-wider text-cyan-400">{{ t('groupIndustry.contribute.valueSource.launchPrice') }}</p>
          <p class="mt-1.5 text-xs text-slate-500">{{ t('groupIndustry.contribute.valueSource.launchPriceNote') }}</p>
        </div>

        <!-- Auto-calculated price for materials -->
        <div v-else-if="selectedType === 'material' && (!isMaterialValuedFromTheWallet || valueSource === 'jita_price')" class="rounded-lg border border-cyan-500/30 bg-cyan-500/5 p-4">
          <p class="text-xs font-medium uppercase tracking-wider text-cyan-400">{{ t('groupIndustry.contribute.depositDayPrice') }}</p>
          <p class="mt-1.5 text-xs text-slate-500">{{ t('groupIndustry.contribute.depositDayPriceNote') }}</p>
        </div>

        <!-- Manual estimated value for BPC / Line Rental -->
        <div v-if="requiresEnteredValue">
          <label :for="estimatedValueFieldId" class="text-sm font-medium text-slate-300 mb-1.5 block">
            {{ t('groupIndustry.contribute.estimatedValueIsk') }}
          </label>
          <IskInput
            :id="estimatedValueFieldId"
            v-model="estimatedValue"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none transition-colors"
            style="font-variant-numeric: tabular-nums;"
          />
          <p v-if="isEnteredValueMissing" data-testid="contribute-value-required" class="mt-1.5 text-xs text-amber-400">
            {{ t('groupIndustry.contribute.valueRequired') }}
          </p>
        </div>

        <div
          v-if="lineRentalSuggestion && lineRentalSuggestion.suggestedValue !== null"
          data-testid="line-rental-suggestion-detail"
          class="rounded-lg border border-cyan-500/30 bg-cyan-500/5 p-4"
        >
          <p class="text-xs font-medium uppercase tracking-wider text-cyan-400">{{ t('groupIndustry.contribute.lineRentalSuggestion.title') }}</p>
          <dl class="mt-3 grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
            <dt class="text-slate-500">{{ t('groupIndustry.contribute.lineRentalSuggestion.category') }}:</dt>
            <dd class="text-right font-mono text-slate-200">{{ suggestionCategoryLabel }}</dd>
            <dt class="text-slate-500">{{ t('groupIndustry.contribute.lineRentalSuggestion.dayFactor') }}:</dt>
            <dd class="text-right font-mono text-slate-200" style="font-variant-numeric: tabular-nums;">{{ formatNumber(lineRentalSuggestion.dayFactor, 0) }} {{ t('groupIndustry.modals.lineRental.perDay') }}</dd>
            <dt class="text-slate-500">{{ t('groupIndustry.contribute.lineRentalSuggestion.days') }}:</dt>
            <dd class="text-right font-mono text-slate-200" style="font-variant-numeric: tabular-nums;">{{ formatNumber(lineRentalSuggestion.days, 2) }}</dd>
            <dt class="text-slate-500">{{ t('groupIndustry.contribute.lineRentalSuggestion.ratePerRun') }}:</dt>
            <dd class="text-right font-mono text-slate-200" style="font-variant-numeric: tabular-nums;">{{ formatNumber(lineRentalSuggestion.ratePerRun, 0) }} {{ t('groupIndustry.modals.lineRental.perRun') }}</dd>
            <dt class="text-slate-500">{{ t('groupIndustry.contribute.lineRentalSuggestion.runs') }}:</dt>
            <dd class="text-right font-mono text-slate-200" style="font-variant-numeric: tabular-nums;">{{ formatNumber(lineRentalSuggestion.runs, 0) }}</dd>
          </dl>
        </div>

        <div
          v-else-if="lineRentalSuggestion"
          data-testid="line-rental-suggestion-unknown"
          class="rounded-lg border border-amber-500/30 bg-amber-500/5 p-4"
        >
          <p class="text-xs font-medium uppercase tracking-wider text-amber-400">{{ t('groupIndustry.contribute.lineRentalSuggestion.unknownTitle') }}</p>
          <p v-if="lineRentalSuggestion.unknownReason" class="mt-1.5 text-xs text-slate-400">
            {{ t(`groupIndustry.contribute.lineRentalSuggestion.unknownReasons.${lineRentalSuggestion.unknownReason}`) }}
          </p>
        </div>

        <div
          v-else-if="isSuggestionLoadFailed"
          data-testid="line-rental-suggestion-error"
          class="rounded-lg border border-amber-500/30 bg-amber-500/5 p-4"
        >
          <p class="text-xs text-slate-400">{{ t('groupIndustry.contribute.lineRentalSuggestion.loadError') }}</p>
        </div>

        <!-- Total Valuation display -->
        <div v-if="requiresEnteredValue && enteredValue !== null && enteredValue > 0" class="bg-emerald-500/5 rounded-xl border border-emerald-500/30 p-5 text-center">
          <p class="text-xs text-emerald-400/60 uppercase tracking-wider mb-1">{{ t('groupIndustry.contribute.totalValuation') }}</p>
          <p class="text-3xl font-mono font-bold text-emerald-400" style="font-variant-numeric: tabular-nums;">
            {{ formatIskFull(enteredValue) }}
          </p>
        </div>

        <!-- Notes -->
        <div>
          <label :for="noteFieldId" class="text-sm font-medium text-slate-300 mb-1.5 block">
            {{ t('groupIndustry.contribute.notes') }} <span class="text-slate-500 font-normal">({{ t('groupIndustry.contribute.optional') }})</span>
          </label>
          <textarea
            :id="noteFieldId"
            v-model="note"
            :placeholder="t('groupIndustry.contribute.notesPlaceholder')"
            rows="2"
            class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm text-slate-400 resize-none placeholder-slate-500 focus:border-cyan-500 focus:outline-none transition-colors"
          ></textarea>
        </div>

        <!-- Error from store -->
        <p v-if="contributionStore.error" class="text-sm text-red-400">{{ contributionStore.error }}</p>
      </div>

    </div>

    <!-- Footer -->
    <div class="px-6 py-4 border-t border-slate-800 flex items-center justify-between">
      <p v-if="isReviewNoteShown" class="text-xs text-slate-500">
        {{ t('groupIndustry.contribute.pendingNote') }}
      </p>
      <span v-else></span>
      <div class="flex gap-3">
        <button
          @click="emit('close')"
          class="px-4 py-2.5 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-300 text-sm font-medium transition-colors"
        >
          {{ t('common.actions.cancel') }}
        </button>
        <button
          @click="submit"
          :disabled="!isFormValid || isSubmitting"
          class="px-6 py-2.5 bg-cyan-600 hover:bg-cyan-500 rounded-lg text-white text-sm font-medium flex items-center gap-2 transition-all disabled:opacity-50 disabled:cursor-not-allowed hover:-translate-y-px"
        >
          <svg v-if="isSubmitting" class="w-4 h-4 animate-spin" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
          </svg>
          <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
          </svg>
          {{ t('groupIndustry.contribute.submit') }}
        </button>
      </div>
    </div>

  </BaseModal>
</template>
