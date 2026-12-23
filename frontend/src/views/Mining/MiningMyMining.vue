<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import MiningTab from '@/components/ledger/MiningTab.vue'
import LedgerPeriodSelector from '@/components/ledger/LedgerPeriodSelector.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import MiningModuleTabs from '@/components/mining-module/MiningModuleTabs.vue'
import SubTabs from '@/components/common/SubTabs.vue'
import { daysSinceOldestEntry, useLedgerPeriod } from '@/composables/useLedgerPeriod'
import { useTabQuery } from '@/composables/useTabQuery'
import { useLedgerStore } from '@/stores/ledger'
import MiningSeasonPanel from '@/views/MiningOperation/MiningSeasonPanel.vue'

type MyMiningTab = 'ledger' | 'season'

const MY_MINING_TABS = ['ledger', 'season'] as const satisfies readonly MyMiningTab[]

const activeTab = useTabQuery<MyMiningTab>(MY_MINING_TABS, 'ledger')
const { t } = useI18n()
const ledgerStore = useLedgerStore()
const { selectedDays, periodOptions, yearToDateDays } = useLedgerPeriod()

const allDays = computed(() => daysSinceOldestEntry(ledgerStore.dashboard?.oldestEntryDate))

const subTabs = computed(() => MY_MINING_TABS.map(tab => ({ id: tab, label: t(`miningModule.myMining.tabs.${tab}`) })))

onMounted(() => {
  void ledgerStore.fetchDashboard(selectedDays.value)
  return ledgerStore.fetchSettings()
})
</script>

<template>
  <MainLayout>
    <div class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
      <MiningModuleTabs active="my-mining" />

      <h1 class="sr-only">{{ t('miningModule.pages.myMining') }}</h1>

      <SubTabs v-model="activeTab" :tabs="subTabs" />

      <template v-if="activeTab === 'ledger'">
        <LedgerPeriodSelector v-model="selectedDays" :options="periodOptions" :ytd-days="yearToDateDays" :all-days="allDays" class="mb-6" />

        <MiningTab :selected-days="selectedDays" @sync="ledgerStore.fetchSettings()" />

        <ErrorBanner v-if="ledgerStore.error" class="mt-6" :message="ledgerStore.error" dismissible @dismiss="ledgerStore.clearError()" />
      </template>

      <MiningSeasonPanel v-else />
    </div>
  </MainLayout>
</template>
