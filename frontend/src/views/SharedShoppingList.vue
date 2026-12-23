<script setup lang="ts">
import { ref, onMounted, computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import { safeJsonParse } from '@/services/api'
import { useFormatters } from '@/composables/useFormatters'
import AppraisalResultsTable from '@/components/appraisal/AppraisalResultsTable.vue'
import AppraisalActions from '@/components/appraisal/AppraisalActions.vue'
import MissingVolumeWarning from '@/components/appraisal/MissingVolumeWarning.vue'
import { missingVolumeTypeNames } from '@/components/appraisal/missingVolume'
import { toResultsTableItems } from '@/components/appraisal/sharedAppraisal'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import type { SharedAppraisalItem, SharedAppraisalTotals } from '@/components/appraisal/sharedAppraisal'

interface SharedListResponse {
  token: string
  items: SharedAppraisalItem[]
  notFound: string[]
  totals: SharedAppraisalTotals
  transportCostPerM3: number
  structureId: number | null
  structureName: string | null
  createdAt: string
  expiresAt: string
}

const LOW_COVERAGE_THRESHOLD = 0.5
const APPRAISAL_ROUTE = { name: 'appraisal' }

const { t } = useI18n()
const route = useRoute()
const { formatDateTime, formatIsk } = useFormatters()

const isLoading = ref(true)
const error = ref('')
const data = ref<SharedListResponse | null>(null)

const token = computed(() => route.params.token as string)

const missingVolumeTypeIds = computed(() => (data.value?.items ?? []).filter(item => item.totalVolume === null).map(item => item.typeId))

const missingVolumeTypeNamesText = computed(() => missingVolumeTypeNames(data.value?.items ?? [], missingVolumeTypeIds.value))

const tableItems = computed(() => toResultsTableItems(data.value?.items ?? []))

const lowCoverageItems = computed(() => tableItems.value.filter(item => item.sellCoverage !== null && item.sellCoverage < LOW_COVERAGE_THRESHOLD).length)

onMounted(async () => {
  await loadSharedList()
})

async function loadSharedList() {
  isLoading.value = true
  error.value = ''

  try {
    const response = await fetch(`/api/shopping-list/shared/${token.value}`, {
      headers: {
        'X-Requested-With': 'XMLHttpRequest',
      },
    })

    if (!response.ok) {
      if (response.status === 404) {
        throw new Error(t('shopping.sharedExpired'))
      }
      throw new Error(t('shopping.loadError'))
    }

    data.value = await safeJsonParse<SharedListResponse>(response)
  } catch (e) {
    error.value = e instanceof Error ? e.message : t('common.errors.loadFailed')
  } finally {
    isLoading.value = false
  }
}
</script>

<template>
  <div class="min-h-screen bg-slate-950">
    <div class="max-w-6xl mx-auto px-4 py-8">
      <div class="mb-8">
        <div class="flex items-center gap-3 mb-2">
          <svg class="w-8 h-8 text-cyan-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
          </svg>
          <h1 class="text-2xl font-bold text-slate-100">
            {{ t('shopping.sharedAppraisal') }}
          </h1>
        </div>
        <p class="text-slate-400 text-sm">
          {{ t('shopping.sharedSubtitle') }}
        </p>
      </div>

      <div v-if="isLoading" class="flex justify-center py-20">
        <LoadingSpinner size="lg" class="text-cyan-500" />
      </div>

      <div v-else-if="error" class="bg-red-900/30 border border-red-500/30 rounded-xl p-6 text-center">
        <svg class="w-12 h-12 text-red-400 mx-auto mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
        </svg>
        <p class="text-red-400 text-lg font-medium">{{ error }}</p>
        <RouterLink
          :to="APPRAISAL_ROUTE"
          class="inline-block mt-4 px-6 py-2 btn-primary text-sm"
        >
          {{ t('shopping.createNewAppraisal') }}
        </RouterLink>
      </div>

      <div v-else-if="data" class="space-y-6">
        <div class="bg-slate-900 border border-slate-800 rounded-lg p-4 flex items-center justify-between">
          <div class="text-sm text-slate-400">
            <span>{{ t('shopping.createdAt') }} {{ formatDateTime(data.createdAt) }}</span>
            <span class="mx-2">•</span>
            <span>{{ t('shopping.expiresAt') }} {{ formatDateTime(data.expiresAt) }}</span>
          </div>
          <RouterLink
            :to="APPRAISAL_ROUTE"
            class="text-sm text-cyan-400 hover:text-cyan-300 transition-colors"
          >
            {{ t('shopping.createMyOwnAppraisal') }}
          </RouterLink>
        </div>

        <div v-if="data.notFound.length > 0" class="bg-yellow-900/30 border border-yellow-500/30 rounded-xl p-4">
          <h3 class="text-yellow-400 font-medium mb-2">{{ t('shopping.notFound', { count: data.notFound.length }) }}</h3>
          <p class="text-yellow-300/70 text-sm">
            {{ data.notFound.join(', ') }}
          </p>
        </div>

        <MissingVolumeWarning
          v-if="missingVolumeTypeNamesText"
          :message="t('appraisal.missingVolumeWarning', { types: missingVolumeTypeNamesText })"
        />

        <div
          data-testid="shared-split-value"
          class="bg-slate-900 border border-slate-800 border-t-2 border-t-emerald-400 rounded-lg px-4 py-3 flex items-baseline justify-between gap-4"
        >
          <div>
            <p class="text-xs text-slate-500 uppercase tracking-wider">{{ t('appraisal.splitValue') }}</p>
            <p class="text-xs text-slate-500">{{ t('appraisal.splitValueDesc') }}</p>
          </div>
          <div class="text-right">
            <p class="text-lg font-bold text-emerald-400 font-mono">{{ formatIsk(data.totals.splitTotalWeighted ?? data.totals.splitTotal) }}</p>
            <p v-if="data.totals.splitTotalWeighted !== null" class="text-xs text-slate-500 font-mono">
              {{ t('appraisal.bestPrice') }}: {{ formatIsk(data.totals.splitTotal) }}
            </p>
          </div>
        </div>

        <AppraisalResultsTable
          :items="tableItems"
          :has-structure-results="false"
          short-structure-name=""
          :item-count="tableItems.length"
          :jita-item-count="tableItems.length"
          :structure-item-count="0"
          :total-volume="data.totals.volume"
          :sell-value="data.totals.sellTotalWeighted ?? data.totals.sellTotal"
          :sell-value-best="data.totals.sellTotal"
          :buy-value="data.totals.buyTotalWeighted ?? data.totals.buyTotal"
          :buy-value-best="data.totals.buyTotal"
          :jita-plus-transport="null"
          :structure-total="null"
          :best-price="null"
          :low-coverage-items="lowCoverageItems"
          :has-sell-total-weighted="data.totals.sellTotalWeighted !== null"
          :has-buy-total-weighted="data.totals.buyTotalWeighted !== null"
        />

        <AppraisalActions
          :merged-items="tableItems"
          :has-structure-results="false"
          short-structure-name=""
          :jita-item-count="tableItems.length"
          :structure-item-count="0"
          :is-sharing="false"
          :share-url="null"
          read-only
        />
      </div>

      <div class="mt-12 text-center text-slate-500 text-sm">
        <p>{{ t('shopping.sharedFooter') }}</p>
      </div>
    </div>
  </div>
</template>
