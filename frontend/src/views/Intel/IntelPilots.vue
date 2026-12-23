<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelModuleTabs from '@/components/intel/IntelModuleTabs.vue'
import IntelPilotCard from '@/components/intel/IntelPilotCard.vue'
import IntelPilotsTable from '@/components/intel/IntelPilotsTable.vue'
import IntelReaderNotice from '@/components/intel/IntelReaderNotice.vue'
import IntelSegmented from '@/components/intel/IntelSegmented.vue'
import { FIELD_CLASS } from '@/components/intel/intelStyles'
import { useIntelReader } from '@/composables/useIntelReader'
import { useNow } from '@/composables/useNow'
import MainLayout from '@/layouts/MainLayout.vue'
import { buildPilotRows, unnamedHostileCount, type PilotPeriod } from '@/intel/pilotRows'
import { MAX_RANGE, useIntelMapStore } from '@/stores/intelMap'
import { useIntelReportsStore } from '@/stores/intelReports'

const { t } = useI18n()
const intelStore = useIntelMapStore()
const { originSystem, resolvedPilots, errors } = storeToRefs(intelStore)
const { reports } = storeToRefs(useIntelReportsStore())
const { ensureStarted } = useIntelReader()
const now = useNow()

const period = ref<PilotPeriod>('hour')
const query = ref('')
const selectedName = ref<string | null>(null)

const periodOptions = computed(() => [
  { value: 'hour' as const, label: t('intel.pilots.periods.hour') },
  { value: 'day' as const, label: t('intel.pilots.periods.day') },
  { value: 'week' as const, label: t('intel.pilots.periods.week') },
])

const jumpsBySolarSystemId = computed(() => {
  const map = originSystem.value === null ? null : intelStore.mapOf(originSystem.value.id, MAX_RANGE)
  return new Map((map === null ? [] : map.systems).map(system => [system.solarSystemId, system.jumps]))
})

const namesInPeriod = computed(() => buildPilotRows(reports.value, [], { period: period.value, query: '', jumpsBySolarSystemId: new Map() }, now.value).map(row => row.name))
const rows = computed(() => buildPilotRows(reports.value, resolvedPilots.value, { period: period.value, query: query.value, jumpsBySolarSystemId: jumpsBySolarSystemId.value }, now.value))
const unnamedCount = computed(() => unnamedHostileCount(reports.value, period.value, now.value))
const selectedRow = computed(() => rows.value.find(row => row.name === selectedName.value) ?? null)

watch(() => namesInPeriod.value.join('\n'), () => void intelStore.resolvePilots(namesInPeriod.value), { immediate: true })
watch(originSystem, origin => {
  if (origin !== null) void intelStore.loadMap(origin.id, MAX_RANGE)
}, { immediate: true })

onMounted(() => void ensureStarted())
</script>

<template>
  <MainLayout>
    <div>
      <IntelModuleTabs active="pilots" />
      <IntelReaderNotice />
      <div class="mb-3 flex flex-wrap items-center gap-2.5">
        <IntelSegmented v-model="period" :options="periodOptions" :aria-label="t('intel.pilots.period')" />
        <input v-model="query" type="search" :aria-label="t('intel.pilots.search')" :placeholder="t('intel.pilots.search')" :class="[FIELD_CLASS, 'w-60']" />
      </div>
      <p v-if="errors.pilots !== null" role="alert" class="mb-3 text-sm text-red-400">{{ t('intel.pilots.resolveFailed', { cause: errors.pilots }) }}</p>
      <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
        <IntelPilotsTable :rows="rows" :selected-name="selectedName" :unnamed-count="unnamedCount" @select="selectedName = $event" />
        <IntelPilotCard :row="selectedRow" :now-ms="now" />
      </div>
    </div>
  </MainLayout>
</template>
