<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import IntelBridgesTable from '@/components/intel/IntelBridgesTable.vue'
import IntelModuleTabs from '@/components/intel/IntelModuleTabs.vue'
import IntelReaderNotice from '@/components/intel/IntelReaderNotice.vue'
import IntelSegmented from '@/components/intel/IntelSegmented.vue'
import { BUTTON_ACCENT_CLASS, FIELD_CLASS } from '@/components/intel/intelStyles'
import { latestReportBySystem } from '@/intel/latestReports'
import { useIntelReader } from '@/composables/useIntelReader'
import { useNow } from '@/composables/useNow'
import MainLayout from '@/layouts/MainLayout.vue'
import { useIntelMapStore } from '@/stores/intelMap'
import { useIntelReportsStore } from '@/stores/intelReports'
import type { IntelBridge } from '@/types/intel'

type BridgeFilter = 'all' | 'inRange' | 'stale'

const { t } = useI18n()
const router = useRouter()
const intelStore = useIntelMapStore()
const { originSystem, bridges, range, loading, errors } = storeToRefs(intelStore)
const { reports } = storeToRefs(useIntelReportsStore())
const { ensureStarted } = useIntelReader()
const now = useNow()

const filter = ref<BridgeFilter>('all')
const query = ref('')

const filterOptions = computed(() => [
  { value: 'all' as const, label: t('intel.bridges.filters.all') },
  { value: 'inRange' as const, label: t('intel.bridges.filters.inRange') },
  { value: 'stale' as const, label: t('intel.bridges.filters.stale') },
])

const latestBySystem = computed(() => latestReportBySystem(reports.value))

const shownBridges = computed(() => {
  const needle = query.value.trim().toLowerCase()
  return (bridges.value === null ? [] : bridges.value.bridges).filter(bridge => {
    if (filter.value === 'stale' && !bridge.stale) return false
    if (filter.value === 'inRange' && (bridge.jumpsFromOrigin === null || bridge.jumpsFromOrigin > range.value)) return false
    return needle === '' || [bridge.source.solarSystemName, bridge.destination.solarSystemName].some(name => name.toLowerCase().includes(needle))
  })
})

function routeTo(bridge: IntelBridge): void {
  void router.push({ name: 'intel-map', query: { to: String(bridge.source.solarSystemId), toName: bridge.source.solarSystemName } })
}

function discover(): void {
  void intelStore.discoverBridges(originSystem.value === null ? null : originSystem.value.id)
}

onMounted(async () => {
  void ensureStarted()
  await intelStore.ensureOwnCharacters()
  await intelStore.loadBridges(originSystem.value === null ? null : originSystem.value.id)
})

watch(originSystem, origin => void intelStore.loadBridges(origin === null ? null : origin.id))
</script>

<template>
  <MainLayout>
    <div>
      <IntelModuleTabs active="bridges" />
      <IntelReaderNotice />
      <p v-if="bridges !== null && bridges.allianceId === null" class="mb-3.5 rounded-lg border border-cyan-400/20 bg-cyan-400/5 px-3.5 py-2.5 text-[13px] text-slate-300">{{ t('intel.bridges.noAlliance') }}</p>
      <p v-else class="mb-3.5 rounded-lg border border-cyan-400/20 bg-cyan-400/5 px-3.5 py-2.5 text-[13px] text-slate-300">{{ t('intel.bridges.info') }}</p>
      <div class="mb-3 flex flex-wrap items-center gap-2.5">
        <IntelSegmented v-model="filter" :options="filterOptions" :aria-label="t('intel.bridges.filter')" />
        <input v-model="query" type="search" :aria-label="t('intel.bridges.search')" :placeholder="t('intel.bridges.search')" :class="[FIELD_CLASS, 'w-60']" />
        <button type="button" :class="[BUTTON_ACCENT_CLASS, 'ml-auto']" :disabled="loading.discover" @click="discover">
          {{ loading.discover ? t('intel.bridges.discovering') : t('intel.bridges.discover') }}
        </button>
      </div>
      <p v-if="errors.discover !== null" role="alert" class="mb-3 text-sm text-red-400">{{ t('intel.bridges.discoverFailed', { cause: errors.discover }) }}</p>
      <p v-if="errors.bridges !== null" role="alert" class="mb-3 text-sm text-red-400">{{ t('intel.bridges.failed', { cause: errors.bridges }) }}</p>
      <p v-else-if="bridges === null" class="text-sm text-slate-400">{{ t('intel.bridges.loading') }}</p>
      <IntelBridgesTable
        v-else
        :bridges="shownBridges"
        :latest-report-by-system="latestBySystem"
        :origin-name="originSystem === null ? null : originSystem.name"
        :now-ms="now"
        @route="routeTo"
      />
      <p class="mt-2.5 text-xs text-slate-500">{{ t('intel.bridges.fuelNote') }}</p>
    </div>
  </MainLayout>
</template>
