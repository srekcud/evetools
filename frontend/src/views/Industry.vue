<script setup lang="ts">
import { computed, ref, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'
import { useTabQuery } from '@/composables/useTabQuery'
import { useIndustryStore } from '@/stores/industry'
import { useAdminStore } from '@/stores/admin'
import { DATA_FRESHNESS_SOURCES, useDataFreshnessStore } from '@/stores/dataFreshness'
import MainLayout from '@/layouts/MainLayout.vue'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import SubTabs from '@/components/common/SubTabs.vue'
import BaseModal from '@/components/common/BaseModal.vue'
import DataFreshnessList from '@/components/common/DataFreshnessList.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import IndustrySettings, { type IndustryConfigSection } from '@/components/industry/IndustrySettings.vue'
import IndustryDashboard from '@/components/industry/IndustryDashboard.vue'
import IndustryWorkshop from '@/components/industry/IndustryWorkshop.vue'
import IndustrySlotsSection from '@/components/industry/IndustrySlotsSection.vue'
import ProfitMarginTab from '@/components/industry/ProfitMarginTab.vue'
import BatchScanTab from '@/components/industry/BatchScanTab.vue'
import BuyVsBuildTab from '@/components/industry/BuyVsBuildTab.vue'
import PivotAdvisorTab from '@/components/industry/PivotAdvisorTab.vue'
import StockpileDashboard from '@/components/industry/StockpileDashboard.vue'
import BlueprintLibraryTab from '@/components/industry/BlueprintLibraryTab.vue'
import DoctrinesTab from '@/components/industry/DoctrinesTab.vue'

const props = defineProps<{
  page: 'workshop' | 'analysis' | 'production'
}>()

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const store = useIndustryStore()
const adminStore = useAdminStore()
const dataFreshnessStore = useDataFreshnessStore()
const isAdmin = ref(false)

function typeIdFromQuery(): number | undefined {
  const queryTypeId = route.query.typeId
  return typeof queryTypeId === 'string' && /^\d+$/.test(queryTypeId) ? Number(queryTypeId) : undefined
}

const ANALYSIS_TABS = ['margins', 'batch', 'buy-vs-build', 'pivot']
const PRODUCTION_TABS = ['slots', 'stockpile', 'blueprints', 'doctrines']
const analysisTab = useTabQuery(ANALYSIS_TABS, 'margins')
const productionTab = useTabQuery(PRODUCTION_TABS, 'slots')
const subTabIds = computed(() => props.page === 'analysis' ? ANALYSIS_TABS : PRODUCTION_TABS)

const activeSubTab = computed<string>({
  get: () => props.page === 'analysis' ? analysisTab.value : productionTab.value,
  set: (tab) => {
    if (props.page === 'analysis') {
      analysisTab.value = tab
    } else {
      productionTab.value = tab
    }
  },
})

const SUB_TAB_LABEL_KEYS: Record<string, string> = {
  margins: 'industry.tabs.margins',
  batch: 'industry.tabs.batch',
  'buy-vs-build': 'industry.tabs.buyVsBuild',
  pivot: 'industry.tabs.pivot',
  slots: 'industry.tabs.slots',
  stockpile: 'industry.tabs.stockpile',
  blueprints: 'industry.tabs.blueprints',
  doctrines: 'industry.tabs.doctrines',
}

const subTabs = computed(() => subTabIds.value.map(id => ({ id, label: t(SUB_TAB_LABEL_KEYS[id]) })))

const analysisInitialTypeId = ref<number | undefined>(typeIdFromQuery())

watch(() => route.query.typeId, () => {
  analysisInitialTypeId.value = typeIdFromQuery()
})

// Config slide-over panel
const showConfigPanel = ref(false)
const expandedConfigSection = ref<IndustryConfigSection | null>('fees')

function onOpenConfigSection(section: IndustryConfigSection) {
  showConfigPanel.value = true
  expandedConfigSection.value = section
}

onMounted(async () => {
  dataFreshnessStore.fetchDataFreshness()
  isAdmin.value = await adminStore.checkAccess()
})

const ANALYSIS_PATH = '/industry/analysis'
const PRODUCTION_PATH = '/industry/production'

function pageLocationOf(path: string, tab: string, typeId?: number) {
  return { path, query: typeId === undefined ? { tab } : { tab, typeId: String(typeId) } }
}

// NavigationIntent watcher for cross-tab navigation
watch(() => store.navigationIntent, (intent) => {
  if (!intent) return

  switch (intent.target) {
    case 'projects':
      router.push({ name: 'industry-projects' })
      return
    case 'margins':
    case 'buy-vs-build':
    case 'pivot':
      router.push(pageLocationOf(ANALYSIS_PATH, intent.target, intent.typeId))
      break
    case 'batch':
      router.push(pageLocationOf(ANALYSIS_PATH, intent.target))
      break
    case 'slots':
    case 'stockpile':
      router.push(pageLocationOf(PRODUCTION_PATH, intent.target))
      break
  }

  store.navigationIntent = null
})
</script>

<template>
  <MainLayout>
      <IndustryModuleTabs :active="page" />

      <ErrorBanner v-if="store.error" :message="store.error" class="mb-6" dismissible @dismiss="store.clearError()" />

      <template v-if="page === 'workshop'">
        <IndustryDashboard />
        <IndustryWorkshop />
      </template>

      <template v-else>
        <SubTabs v-model="activeSubTab" :tabs="subTabs" />

        <DataFreshnessList
          v-if="page === 'analysis'"
          :sources="DATA_FRESHNESS_SOURCES"
          class="mb-4"
        />

        <ProfitMarginTab v-if="activeSubTab === 'margins'" :initial-type-id="analysisInitialTypeId" />
        <BatchScanTab v-else-if="activeSubTab === 'batch'" />
        <BuyVsBuildTab v-else-if="activeSubTab === 'buy-vs-build'" :initial-type-id="analysisInitialTypeId" />
        <PivotAdvisorTab v-else-if="activeSubTab === 'pivot'" :initial-type-id="analysisInitialTypeId" />
        <IndustrySlotsSection v-else-if="activeSubTab === 'slots'" @open-config="onOpenConfigSection" />
        <StockpileDashboard v-else-if="activeSubTab === 'stockpile'" />
        <BlueprintLibraryTab v-else-if="activeSubTab === 'blueprints'" />
        <DoctrinesTab v-else-if="activeSubTab === 'doctrines'" />
      </template>

      <BaseModal
        :show="showConfigPanel"
        :title="t('industry.tabs.config')"
        variant="drawer"
        @close="showConfigPanel = false"
      >
        <template #title="{ titleId }">
          <div class="px-6 py-4 border-b border-slate-800 flex items-center justify-between sticky top-0 bg-slate-900 z-10">
            <h3 :id="titleId" class="text-lg font-semibold text-white">{{ t('industry.tabs.config') }}</h3>
            <button
              data-modal-close
              @click="showConfigPanel = false"
              class="p-1.5 hover:bg-slate-800 rounded-lg text-slate-400 hover:text-slate-200 transition-colors"
              :aria-label="t('common.actions.close')"
            >
              <svg aria-hidden="true" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </template>
        <IndustrySettings v-model:expanded-section="expandedConfigSection" />
      </BaseModal>
  </MainLayout>
</template>

