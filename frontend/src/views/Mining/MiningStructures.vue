<script setup lang="ts">
import { computed, onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import MainLayout from '@/layouts/MainLayout.vue'
import MiningModuleTabs from '@/components/mining-module/MiningModuleTabs.vue'
import CorporationStructuresTable from '@/components/mining-module/CorporationStructuresTable.vue'
import StructureTimersBoard from '@/components/mining-module/StructureTimersBoard.vue'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import { useCorporationStructures } from '@/composables/useCorporationStructures'

const { t } = useI18n()
const { corporations, isLoading, hasError, load } = useCorporationStructures()

const corporationIds = computed(() => corporations.value.map(entry => entry.corporationId))

onMounted(load)
</script>

<template>
  <MainLayout>
    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6">
      <MiningModuleTabs active="structures" />

      <div class="space-y-8">
        <StructureTimersBoard :corporation-ids="corporationIds" />

        <div class="space-y-4">
          <div>
            <h3 class="text-lg font-semibold text-white">{{ t('miningModule.structures.title') }}</h3>
            <p class="text-sm text-slate-400">{{ t('miningModule.structures.subtitle') }}</p>
          </div>

          <ErrorBanner v-if="hasError" :message="t('miningModule.structures.loadError')" />

          <LoadingSpinner v-if="isLoading && corporations.length === 0" />

          <CorporationStructuresTable :corporations="corporations" @recheck-held="load" />
        </div>
      </div>
    </div>
  </MainLayout>
</template>
