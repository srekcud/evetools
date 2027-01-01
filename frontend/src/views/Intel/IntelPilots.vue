<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import IntelLocalScanPanel from '@/components/intel/IntelLocalScanPanel.vue'
import IntelModuleTabs from '@/components/intel/IntelModuleTabs.vue'
import IntelPilotCard from '@/components/intel/IntelPilotCard.vue'
import IntelPilotsTable from '@/components/intel/IntelPilotsTable.vue'
import IntelReaderNotice from '@/components/intel/IntelReaderNotice.vue'
import IntelSegmented from '@/components/intel/IntelSegmented.vue'
import { FIELD_CLASS } from '@/components/intel/intelStyles'
import { useIntelReader } from '@/composables/useIntelReader'
import { useNow } from '@/composables/useNow'
import MainLayout from '@/layouts/MainLayout.vue'
import { hasReadyDanger, idsToLoad } from '@/intel/pilotDanger'
import { buildPilotRows, unnamedHostileCount, type PilotPeriod } from '@/intel/pilotRows'
import { MAX_RANGE, useIntelMapStore } from '@/stores/intelMap'
import { useIntelPilotsStore } from '@/stores/intelPilots'
import { useIntelReportsStore } from '@/stores/intelReports'

const { t } = useI18n()
const intelStore = useIntelMapStore()
const { originSystem, resolvedPilots, errors } = storeToRefs(intelStore)
const { reports } = storeToRefs(useIntelReportsStore())
const pilotsStore = useIntelPilotsStore()
const { dangers, cards, retryAfterSeconds, errors: pilotErrors } = storeToRefs(pilotsStore)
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
const resolvedIds = computed(() => rows.value.flatMap(row => (row.characterId === null ? [] : [row.characterId])))
const selectedCharacterId = computed(() => (selectedRow.value === null ? null : selectedRow.value.characterId))
const selectedSummary = computed(() => (selectedCharacterId.value === null ? null : (dangers.value.get(selectedCharacterId.value) ?? null)))
const selectedCard = computed(() => (selectedCharacterId.value === null ? null : (cards.value.get(selectedCharacterId.value) ?? null)))
const sortedByDanger = computed(() => hasReadyDanger(rows.value, dangers.value))

function pickPilot(name: string): void {
  selectedName.value = name
  const picked = rows.value.find(row => row.name === name)
  if (picked !== undefined && picked.characterId !== null) void pilotsStore.loadCard(picked.characterId)
}

watch(() => namesInPeriod.value.join('\n'), () => void intelStore.resolvePilots(namesInPeriod.value), { immediate: true })
watch(() => resolvedIds.value.join(','), () => void pilotsStore.loadDangers(idsToLoad(resolvedIds.value, dangers.value)), { immediate: true })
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
      <div class="mb-4">
        <IntelLocalScanPanel />
      </div>
      <div class="mb-3 flex flex-wrap items-center gap-2.5">
        <IntelSegmented v-model="period" :options="periodOptions" :aria-label="t('intel.pilots.period')" />
        <input v-model="query" type="search" :aria-label="t('intel.pilots.search')" :placeholder="t('intel.pilots.search')" :class="[FIELD_CLASS, 'w-60']" />
        <span v-if="sortedByDanger" class="ml-auto text-xs text-slate-400">{{ t('intel.pilots.sortedByDanger') }}</span>
      </div>
      <p v-if="errors.pilots !== null" role="alert" class="mb-3 text-sm text-red-400">{{ t('intel.pilots.resolveFailed', { cause: errors.pilots }) }}</p>
      <p v-if="pilotErrors.dangers !== null" role="alert" class="mb-3 text-sm text-red-400">{{ t('intel.pilots.dangerFailed', { cause: pilotErrors.dangers }) }}</p>
      <div class="grid grid-cols-1 items-start gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
        <IntelPilotsTable :rows="rows" :dangers="dangers" :retry-after-seconds="retryAfterSeconds" :selected-name="selectedName" :unnamed-count="unnamedCount" @select="pickPilot" />
        <IntelPilotCard :row="selectedRow" :now-ms="now" :summary="selectedSummary" :card="selectedCard" :card-error="pilotErrors.card" :retry-after-seconds="retryAfterSeconds" />
      </div>
    </div>
  </MainLayout>
</template>
