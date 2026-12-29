<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import IndustryRevenueTab from '@/components/industry/IndustryRevenueTab.vue'
import LedgerPeriodSelector from '@/components/ledger/LedgerPeriodSelector.vue'
import { daysSinceOldestEntry, useLedgerPeriod } from '@/composables/useLedgerPeriod'
import { useLedgerStore } from '@/stores/ledger'

const { t } = useI18n()
const ledgerStore = useLedgerStore()
const { selectedDays, periodOptions, yearToDateDays } = useLedgerPeriod()

const allDays = computed(() => daysSinceOldestEntry(ledgerStore.dashboard?.oldestEntryDate))

ledgerStore.showKeptIndustry(selectedDays.value)

onMounted(() => ledgerStore.fetchDashboard(selectedDays.value))

onBeforeUnmount(() => ledgerStore.dropKeptIndustry())
</script>

<template>
  <MainLayout>
    <div>
      <IndustryModuleTabs active="revenue" />

      <LedgerPeriodSelector v-model="selectedDays" :options="periodOptions" :ytd-days="yearToDateDays" :all-days="allDays" class="mb-6" />

      <ErrorBanner v-if="ledgerStore.error" class="mb-6" :message="ledgerStore.error" dismissible @dismiss="ledgerStore.clearError()" />

      <p v-if="ledgerStore.isShowingKeptIndustry" data-testid="industry-revenue-refreshing" role="status" class="mb-4 text-xs text-cyan-300">{{ t('revenue.industry.refreshing') }}</p>

      <IndustryRevenueTab :selected-days="selectedDays" />
    </div>
  </MainLayout>
</template>
