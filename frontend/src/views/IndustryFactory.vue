<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import IndustryModuleTabs from '@/components/industry-module/IndustryModuleTabs.vue'
import FactoryBlueprints from '@/components/industry-factory/FactoryBlueprints.vue'
import FactoryPersonalStock from '@/components/industry-factory/FactoryPersonalStock.vue'
import FactoryPlayerLines from '@/components/industry-factory/FactoryPlayerLines.vue'
import FactoryProjectStock from '@/components/industry-factory/FactoryProjectStock.vue'
import FactoryStationsTable from '@/components/industry-factory/FactoryStationsTable.vue'
import FactoryStockpile from '@/components/industry-factory/FactoryStockpile.vue'
import { useBlueprintsStore } from '@/stores/industry/blueprints'
import { useFactoryStore } from '@/stores/industry/factory'
import { useRunningJobsStore } from '@/stores/industry/runningJobs'
import { useStockpileStore } from '@/stores/industry/stockpile'

const { t } = useI18n()
const factoryStore = useFactoryStore()
const blueprintsStore = useBlueprintsStore()
const runningJobsStore = useRunningJobsStore()
const stockpileStore = useStockpileStore()

const isShowingKept = computed(() =>
  factoryStore.isShowingKeptFactory || blueprintsStore.isShowingKeptInUse || runningJobsStore.isShowingKept || stockpileStore.isShowingKept
)

onMounted(() => {
  factoryStore.showKeptFactory()
  blueprintsStore.showKeptInUse()
})

onBeforeUnmount(() => {
  factoryStore.dropKeptFactory()
  blueprintsStore.dropKeptInUse()
})
</script>

<template>
  <MainLayout>
    <div>
      <IndustryModuleTabs active="factory" />

      <p v-if="isShowingKept" data-testid="factory-refreshing" role="status" class="text-xs text-cyan-300 mb-4">{{ t('industryFactory.refreshing') }}</p>

      <FactoryStationsTable />
      <FactoryStockpile />
      <FactoryProjectStock />
      <FactoryPlayerLines />
      <FactoryBlueprints />
      <FactoryPersonalStock />
    </div>
  </MainLayout>
</template>
