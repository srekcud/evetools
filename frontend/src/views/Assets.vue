<script setup lang="ts">
import SkeletonCard from '@/components/common/SkeletonCard.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import { useLastKnownCount } from '@/composables/useLastKnownCount'
import { ref, computed, nextTick, onMounted, watch, defineAsyncComponent } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAssetBrowse } from '@/composables/useAssetBrowse'
import { useAssetChanges } from '@/composables/useAssetChanges'
import { useAssetExpansion } from '@/composables/useAssetExpansion'
import { useAssetFilterOptions } from '@/composables/useAssetFilterOptions'
import { useAssetFilters } from '@/composables/useAssetFilters'
import { useAssetGrouping } from '@/composables/useAssetGrouping'
import { useAssetSafety } from '@/composables/useAssetSafety'
import { useAssetSearch } from '@/composables/useAssetSearch'
import { useAssetSelection } from '@/composables/useAssetSelection'
import { useAssetsLoader } from '@/composables/useAssetsLoader'
import { useAssetsRefresh } from '@/composables/useAssetsRefresh'
import { useCorporationAssetVisibility, type CorporationVisibilityPayload } from '@/composables/useCorporationAssetVisibility'
import { usePackagedVolumes } from '@/composables/usePackagedVolumes'
import { usePinnedContainers } from '@/composables/usePinnedContainers'
import { CORPORATION_ASSETS_PATH, characterAssetsPath } from '@/services/keptEndpoints'
import { locateContainer } from '@/utils/pinnedContainers'
import { syncedAtFreshness } from '@/utils/dataFreshness'
import MainLayout from '@/layouts/MainLayout.vue'
import DataFreshness from '@/components/common/DataFreshness.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import SyncButton from '@/components/common/SyncButton.vue'
import AssetsFilterBar from '@/components/assets/AssetsFilterBar.vue'
import AssetsStatsCards from '@/components/assets/AssetsStatsCards.vue'
import AssetSafetyBlock from '@/components/assets/AssetSafetyBlock.vue'
import AssetChangesPanel from '@/components/assets/AssetChangesPanel.vue'
import AssetLocationGroup from '@/components/assets/AssetLocationGroup.vue'
import AssetTypeView from '@/components/assets/AssetTypeView.vue'
import AssetSelectionBar from '@/components/assets/AssetSelectionBar.vue'
import AssetSortControls from '@/components/assets/AssetSortControls.vue'
import AssetsEmptyState from '@/components/assets/AssetsEmptyState.vue'
import AssetsSharedDivisionsNotice from '@/components/assets/AssetsSharedDivisionsNotice.vue'
import AssetsSyncProgressCard from '@/components/assets/AssetsSyncProgressCard.vue'
import CorpVisibilityPanel from '@/components/assets/CorpVisibilityPanel.vue'
import PinnedContainersPanel from '@/components/assets/PinnedContainersPanel.vue'
import PatrimoineModuleTabs from '@/components/patrimoine/PatrimoineModuleTabs.vue'

const AssetDistributionChart = defineAsyncComponent(() => import('@/components/assets/AssetDistributionChart.vue'))

const { t } = useI18n()

const {
  characters,
  selectedCharacterId,
  searchQuery,
  viewMode,
  groupBy,
  selectedSolarSystem,
  selectedLocation,
  selectedDivision,
  locationSort,
  itemSort,
  clearFilters,
  syncOwnerAndQuery,
} = useAssetFilters()

const error = ref('')
const nextRefreshAt = ref<string | null>(null)

const { visibility, visibilityPanel, isDirector, saveError: visibilitySaveError, fetchVisibility, saveVisibility, clearVisibility } = useCorporationAssetVisibility()

const isCorpView = computed(() => viewMode.value === 'corporation')
const isTypeView = computed(() => groupBy.value === 'type')

const ownerPath = computed(() => {
  if (isCorpView.value) return CORPORATION_ASSETS_PATH
  return selectedCharacterId.value ? characterAssetsPath(selectedCharacterId.value) : null
})

const {
  summary: fullSummary,
  divisionSummary,
  rootRows,
  childRows,
  locationOfItem,
  loadingLocationIds,
  fullListLoaded,
  search: serverSearch,
  showKeptSummary,
  loadSummary,
  loadLocation,
  loadContainer,
  loadFullList,
  runSearch,
  reloadLoaded,
  reset: resetBrowse,
  replaceRow,
} = useAssetBrowse(ownerPath)

const summary = computed(() => (selectedDivision.value !== '' && divisionSummary.value !== null ? divisionSummary.value : fullSummary.value))
const summaryLocations = computed(() => summary.value?.locations ?? [])

const { catalog: packagedVolumeCatalog, unavailable: packagedVolumesUnavailable, fetchPackagedVolumes } = usePackagedVolumes()
const { entries: pinnedEntries, pinnedItemIds, projectPinnedItemIds, fetchPinned, pin: pinContainer, unpin: unpinContainer, clearPinned } = usePinnedContainers()

function reportLoadFailure(failure: unknown) {
  error.value = t('assets.loadFailed')
  console.error(failure)
}

const noDivisionsShared = computed(() =>
  isCorpView.value
  && !isDirector.value
  && visibility.value != null
  && visibility.value.accessibleDivisions.length === 0
  && visibility.value.updatedAt == null
)

const hasSharedDivisions = computed(() =>
  isCorpView.value
  && !isDirector.value
  && visibility.value != null
  && visibility.value.accessibleDivisions.length > 0
)

const { solarSystems, divisions, locations } = useAssetFilterOptions(fullSummary, selectedSolarSystem)

function applyResolvedItemName(itemId: number, itemName: string): void {
  replaceRow(itemId, { itemName, canResolveItemName: false })
}

const {
  expandedContainers,
  collapsedLocations,
  toggleContainer,
  toggleLocation,
  expandContainers,
  reopenLocation,
  loadExpandedLocations,
  applyDefaultOpenState,
  resetExpansion,
} = useAssetExpansion({ fullSummary, summaryLocations, loadLocation, loadContainer, reportLoadFailure })

const {
  normalizedSearchQuery,
  activeSearch,
  searchIsTruncated,
  visibleContainerContents,
  searchOnServer,
  stopSearchTimeout,
} = useAssetSearch({
  searchQuery,
  isTypeView,
  serverSearch,
  summaryLocations,
  locationOfItem,
  childRows,
  runSearch,
  loadLocation,
  loadContainer,
  reopenLocation,
  expandContainers,
  reportLoadFailure,
})

const {
  isInSelectedDivision,
  typeViewAssets,
  assetsByItemId,
  getContentsOfItem,
  assetsByLocation,
  typeGroups,
  largestLocationQuantity,
} = useAssetGrouping({
  rootRows,
  childRows,
  summaryLocations,
  loadingLocationIds,
  fullListLoaded,
  packagedVolumeCatalog,
  projectPinnedItemIds,
  activeSearch,
  normalizedSearchQuery,
  visibleContainerContents,
  searchQuery,
  isTypeView,
  selectedDivision,
  selectedSolarSystem,
  selectedLocation,
  locationSort,
})

const {
  selectedLocationNames,
  selectedTypeIds,
  toggleLocationSelection,
  clearLocationSelection,
  toggleTypeSelection,
  clearTypeSelection,
  selectedLocations,
  selectionSummary,
  selectionVolume,
  selectedTypeGroups,
  typeSelectionSummary,
  typeSelectionVolume,
  typeSelectionLocationNames,
} = useAssetSelection({
  assetsByLocation,
  typeGroups,
  typeViewAssets,
  visibleContainerContents,
  fullListLoaded,
  packagedVolumeCatalog,
  getContentsOfItem,
})

const lastSyncedAt = computed(() => fullSummary.value?.lastSyncedAt ?? null)

onMounted(() => {
  void fetchPackagedVolumes()
})

async function ensureFullList() {
  try {
    await loadFullList()
  } catch (e) {
    reportLoadFailure(e)
  }
}

const { assetSafetyLocations, assetSafetyNeedsVolume, assetSafetyVolumes, showAssetSafetyContent } = useAssetSafety({
  summaryLocations,
  rootRows,
  childRows,
  fullListLoaded,
  packagedVolumeCatalog,
  selectedDivision,
  selectedSolarSystem,
  selectedLocation,
  isInSelectedDivision,
  reopenLocation,
  loadExpandedLocations,
})

watch([isTypeView, selectedLocationNames, locationSort, itemSort, assetSafetyNeedsVolume], () => {
  const needsWholeList = isTypeView.value || selectedLocationNames.value.size > 0 || locationSort.value === 'volume' || itemSort.value === 'volume' || assetSafetyNeedsVolume.value
  if (needsWholeList) {
    void ensureFullList()
  }
}, { immediate: true })

watch(selectedSolarSystem, () => {
  selectedLocation.value = ''
})

const totalItems = computed(() => summary.value?.itemCount ?? 0)
const totalTypes = computed(() => summary.value?.typeCount ?? 0)
const totalLocations = computed(() => summary.value?.locationCount ?? 0)
const totalSystems = computed(() => summary.value?.systemCount ?? 0)
const hasNoAssets = computed(() => (fullSummary.value?.locations.length ?? 0) === 0)

const { isLoading, isReloading, fetchAssets, resetLoading } = useAssetsLoader({
  viewMode,
  selectedCharacterId,
  searchQuery,
  selectedSolarSystem,
  selectedLocation,
  selectedDivision,
  solarSystems,
  locations,
  divisions,
  fullSummary,
  nextRefreshAt,
  error,
  showKeptSummary,
  loadSummary,
  reloadLoaded,
  fetchPinned,
  applyDefaultOpenState,
  loadExpandedLocations,
  searchOnServer,
  reportLoadFailure,
})

async function onTogglePin(itemId: number) {
  try {
    if (pinnedItemIds.value.has(itemId)) {
      await unpinContainer(itemId)
    } else {
      await pinContainer(itemId)
    }
  } catch (e) {
    error.value = e instanceof Error ? e.message : t('assets.loadFailed')
  }
}

async function openPinnedContainer(itemId: number) {
  await ensureFullList()
  const located = locateContainer(itemId, assetsByItemId.value)
  if (!located) {
    return
  }
  searchQuery.value = ''
  selectedDivision.value = ''
  selectedSolarSystem.value = ''
  selectedLocation.value = ''
  await nextTick()
  reopenLocation(located.locationName)
  expandContainers(located.containerItemIds)
  await nextTick()
  document.querySelector(`[data-asset-item-id="${itemId}"]`)?.scrollIntoView?.({ block: 'center' })
}

const changesEndpoint = computed(() => {
  if (isCorpView.value) return '/me/corporation/assets/changes'
  return selectedCharacterId.value ? `/me/characters/${selectedCharacterId.value}/assets/changes` : null
})
const { changes: assetChanges, hasError: assetChangesFailed, load: loadAssetChanges } = useAssetChanges(changesEndpoint)

async function onSaveVisibility(payload: CorporationVisibilityPayload) {
  if (await saveVisibility(payload)) {
    void loadAssetChanges()
    await fetchAssets()
  } else {
    error.value = visibilitySaveError.value
  }
}

const {
  isRefreshing,
  refreshNotice,
  refreshBlockedUntil,
  refreshBlockedLabel,
  currentSyncProgress,
  assetsUpdated,
  refreshAssets,
} = useAssetsRefresh({ viewMode, selectedCharacterId, isCorpView, hasNoAssets, error, nextRefreshAt, fetchAssets, loadAssetChanges })

const knownLocationCount = useLastKnownCount('assets-locations', () => assetsByLocation.value.length)
const knownTypeCount = useLastKnownCount('assets-types', () => typeGroups.value.length)

syncOwnerAndQuery()

watch([selectedCharacterId, viewMode], (_current, previous) => {
  const previousView = previous?.[1]
  const isFirstOwnerResolution = (previous?.[0] ?? null) === null && (previousView === undefined || previousView === viewMode.value)
  resetLoading()
  resetBrowse()
  stopSearchTimeout()
  clearLocationSelection()
  clearTypeSelection()
  nextRefreshAt.value = null
  resetExpansion()
  if (!isFirstOwnerResolution) {
    selectedSolarSystem.value = ''
    selectedLocation.value = ''
    selectedDivision.value = ''
    searchQuery.value = ''
  }
  if (viewMode.value === 'corporation') {
    fetchVisibility()
  } else {
    clearVisibility()
    clearPinned()
  }
  fetchAssets()
}, { immediate: true })
</script>

<template>
  <MainLayout>
    <PatrimoineModuleTabs active="assets" />
    <div class="space-y-6">
      <div class="space-y-6">
        <!-- Action bar -->
        <div class="flex flex-wrap items-center justify-between gap-3">
          <div>
            <p class="text-slate-400">{{ t('assets.subtitle') }}</p>
            <DataFreshness source="assets" :freshness="syncedAtFreshness(lastSyncedAt, null)" />
          </div>
          <SyncButton
            :loading="isRefreshing"
            :disabled="isLoading || refreshBlockedUntil !== null"
            :label="isRefreshing ? undefined : refreshBlockedLabel"
            @click="refreshAssets"
          />
        </div>

        <!-- Sync progress bar (Mercure real-time) -->
        <div v-if="currentSyncProgress && (currentSyncProgress.status === 'started' || currentSyncProgress.status === 'in_progress')">
          <AssetsSyncProgressCard :progress="currentSyncProgress" />
        </div>

        <!-- Corp visibility panel (Director only) -->
        <CorpVisibilityPanel
          v-if="isCorpView && visibility"
          ref="visibilityPanel"
          :visibility="visibility"
          @save="onSaveVisibility"
        />

        <!-- Shared divisions info (non-director, read-only) -->
        <AssetsSharedDivisionsNotice v-if="hasSharedDivisions && visibility" :visibility="visibility" />

        <!-- Error message -->
        <ErrorBanner v-if="error" :message="error" dismissible @dismiss="error = ''" />
        <p v-if="refreshNotice" data-testid="assets-refresh-notice" class="text-sm text-cyan-300">{{ refreshNotice }}</p>

        <!-- No divisions shared (non-director, no config) -->
        <div v-if="noDivisionsShared" class="text-center py-20">
          <svg class="w-16 h-16 mx-auto text-slate-500 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
          </svg>
          <p class="text-slate-500">{{ t('assets.visibility.noDivisionsShared') }}</p>
        </div>

        <!-- Filters, stats, and assets list (hidden when no divisions shared) -->
        <template v-if="!noDivisionsShared">
          <!-- Filters -->
          <AssetsFilterBar
            :view-mode="viewMode"
            :group-by="groupBy"
            :characters="characters"
            :selected-character-id="selectedCharacterId"
            :search-query="searchQuery"
            :solar-systems="solarSystems"
            :locations="locations"
            :selected-solar-system="selectedSolarSystem"
            :selected-location="selectedLocation"
            :divisions="divisions"
            :selected-division="selectedDivision"
            :all-divisions-row-count="fullSummary?.itemCount ?? 0"
            @update:view-mode="viewMode = $event"
            @update:group-by="groupBy = $event"
            @update:selected-character-id="selectedCharacterId = $event"
            @update:search-query="searchQuery = $event"
            @update:selected-solar-system="selectedSolarSystem = $event"
            @update:selected-location="selectedLocation = $event"
            @update:selected-division="selectedDivision = $event"
            @clear-filters="clearFilters"
          />

          <p v-if="searchIsTruncated" data-testid="assets-search-truncated" class="text-xs text-amber-400">{{ t('assets.searchTruncated') }}</p>

          <AssetSafetyBlock
            v-if="assetSafetyLocations.length > 0"
            :locations="assetSafetyLocations"
            :volumes="assetSafetyVolumes"
            @show-content="showAssetSafetyContent"
          />

          <AssetChangesPanel :changes="assetChanges" :error="assetChangesFailed" />

          <!-- Stats -->
          <AssetsStatsCards
            :total-items="totalItems"
            :total-types="totalTypes"
            :total-systems="totalSystems"
            :total-locations="totalLocations"
          />

          <!-- Distribution chart -->
          <AssetDistributionChart
            v-if="!isLoading && assetsByLocation.length > 0"
            :location-groups="assetsByLocation"
          />

          <div
            v-if="isReloading"
            data-testid="assets-reloading"
            role="progressbar"
            :aria-label="t('assets.loading')"
            class="h-0.5 w-full overflow-hidden rounded-full bg-slate-800"
          >
            <div class="h-full w-1/3 animate-pulse bg-cyan-500"></div>
          </div>

          <!-- Loading state -->
          <SkeletonCard v-if="isLoading" :count="knownLocationCount" :label="t('assets.loading')" />

          <!-- Empty state -->
          <AssetsEmptyState
            v-else-if="hasNoAssets"
            :is-refreshing="isRefreshing"
            :refresh-disabled="isRefreshing || refreshBlockedUntil !== null"
            @refresh="refreshAssets"
          />

          <SkeletonRows v-else-if="isTypeView && !fullListLoaded" data-testid="assets-type-loading" :count="knownTypeCount" :label="t('assets.loading')" />

          <!-- Assets by type -->
          <div v-else-if="isTypeView" class="space-y-4">
            <AssetTypeView
              :groups="typeGroups"
              :packaged-volumes="packagedVolumeCatalog"
              :selected-type-ids="selectedTypeIds"
              @toggle-selection="toggleTypeSelection"
            />
            <AssetSelectionBar
              v-if="selectedTypeGroups.length > 0"
              kind="type"
              :count="selectedTypeGroups.length"
              :location-names="typeSelectionLocationNames"
              :summary="typeSelectionSummary"
              :volume="typeSelectionVolume"
              @clear="clearTypeSelection"
            />
          </div>

          <!-- Assets by location -->
          <div v-else class="relative rounded-xl space-y-4" :class="{ 'hud-updated': assetsUpdated }">
            <PinnedContainersPanel v-if="isCorpView" :entries="pinnedEntries" @open="openPinnedContainer" />
            <AssetSortControls
              v-model:location-sort="locationSort"
              v-model:item-sort="itemSort"
              :volume-available="packagedVolumeCatalog !== null"
            />
            <p
              v-if="packagedVolumesUnavailable"
              data-testid="packaged-volumes-notice"
              class="text-xs text-amber-400"
            >{{ t('assets.volume.notLoaded') }}</p>
            <AssetLocationGroup
              v-for="location in assetsByLocation"
              :key="location.locationName"
              :location="location"
              :expanded-containers="expandedContainers"
              :collapsed-locations="collapsedLocations"
              :container-contents="visibleContainerContents"
              :fit-contents="childRows"
              :max-quantity="largestLocationQuantity"
              :selected="selectedLocationNames.has(location.locationName)"
              :can-pin="isCorpView"
              :pinned-item-ids="pinnedItemIds"
              :project-pinned-item-ids="projectPinnedItemIds"
              :packaged-volumes="fullListLoaded ? packagedVolumeCatalog : null"
              :item-sort="itemSort"
              @toggle-pin="onTogglePin"
              @toggle-container="toggleContainer"
              @toggle-location="toggleLocation"
              @toggle-selection="toggleLocationSelection"
              @item-name-resolved="applyResolvedItemName"
            />
            <AssetSelectionBar
              v-if="selectedLocations.length > 0 && selectionSummary !== null"
              :count="selectedLocations.length"
              :location-names="selectedLocations.map(location => location.locationName)"
              :summary="selectionSummary"
              :volume="selectionVolume"
              @clear="clearLocationSelection"
            />
            <p
              v-else-if="selectedLocations.length > 0"
              data-testid="selection-loading"
              class="text-xs text-slate-500"
            >{{ t('assets.selectionLoading') }}</p>
          </div>

          <!-- No results -->
          <div v-if="!isLoading && !hasNoAssets && (isTypeView ? fullListLoaded && typeGroups.length === 0 : assetsByLocation.length === 0)" class="text-center py-12">
            <p class="text-slate-500">{{ t('assets.noMatchingItems') }}</p>
          </div>
        </template>
      </div>
    </div>
  </MainLayout>
</template>
