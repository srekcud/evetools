<script setup lang="ts">
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { chunkTimeZone, formatChunkTime } from '@/composables/useCorporationMiningExtractions'
import { isBlocked, useCorporationRoleAccess, type CorporationRoleAccess } from '@/composables/useCorporationRoleAccess'
import type { CorporationStructureRow, CorporationStructures, StructureHealthState } from '@/composables/useCorporationStructures'
import CorporationAccessRequired from '@/components/ledger/CorporationAccessRequired.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'

const FUEL_BAR_FULL_DAYS = 30
const PERCENT = 100
const OFFLINE_SERVICES_SEPARATOR = ', '
const ROLE_LACKING_ACCESS_STATES: string[] = ['denied', 'reconnect']
const COLUMNS = ['name', 'type', 'system', 'fuel', 'health', 'offlineServices'] as const

const healthMarks: Record<StructureHealthState, { glyph: string; badge: string; bar: string }> = {
  ok: { glyph: '●', badge: 'border-emerald-500/40 text-emerald-300', bar: 'bg-emerald-400' },
  'low-fuel': { glyph: '▼', badge: 'border-amber-500/40 text-amber-300', bar: 'bg-amber-400' },
  'offline-service': { glyph: '⚠', badge: 'border-red-500/40 text-red-300', bar: 'bg-red-400' },
  unknown: { glyph: '?', badge: 'border-slate-600 text-slate-400', bar: 'bg-slate-500' },
}

const props = defineProps<{
  corporations: CorporationStructures[]
}>()

const emit = defineEmits<{ recheckHeld: [] }>()

const { t, locale } = useI18n()
const authStore = useAuthStore()
const { accesses, recheckingIds, loadAll: loadAccesses, recheck } = useCorporationRoleAccess('extractions')

const timeZone = chunkTimeZone('eve')
const fuelFormat = computed(() => new Intl.NumberFormat(locale.value, { maximumFractionDigits: 1 }))

function lacksRole(entry: CorporationStructures): boolean {
  return ROLE_LACKING_ACCESS_STATES.includes(entry.access)
}

function blockedAccessOf(entry: CorporationStructures): CorporationRoleAccess | null {
  const access = accesses.value[entry.corporationId]
  return lacksRole(entry) && isBlocked(access) ? access : null
}

async function recheckAccess(corporationId: number): Promise<void> {
  const access = await recheck(corporationId)
  if (access?.status === 'held') emit('recheckHeld')
}

watch(
  () => props.corporations,
  entries => {
    const unread = entries.filter(entry => lacksRole(entry) && accesses.value[entry.corporationId] === undefined)
    void loadAccesses(unread.map(entry => entry.corporationId))
  },
  { immediate: true },
)

function corporationLabel(corporationId: number): string {
  const character = authStore.user?.characters.find(candidate => candidate.corporationId === corporationId)
  return character?.corporationName ?? t('miningModule.structures.corporation', { id: corporationId })
}

function fuelBarPercent(row: CorporationStructureRow): number {
  if (row.fuelDays === null) return 0
  return Math.min(PERCENT, Math.max(0, (row.fuelDays / FUEL_BAR_FULL_DAYS) * PERCENT))
}

function offlineServicesOf(row: CorporationStructureRow): string {
  return row.offlineServiceNames.join(OFFLINE_SERVICES_SEPARATOR)
}
</script>

<template>
  <div class="space-y-6">
    <section
      v-for="entry in props.corporations"
      :key="entry.corporationId"
      :data-corporation="entry.corporationId"
      class="space-y-3"
    >
      <div class="flex flex-wrap items-baseline justify-between gap-2">
        <h4 class="min-w-0 truncate text-sm font-semibold uppercase tracking-wider text-slate-300" :title="corporationLabel(entry.corporationId)">{{ corporationLabel(entry.corporationId) }}</h4>
        <span v-if="entry.lastSuccessAt !== null" class="text-xs text-slate-400">
          {{ t('miningModule.structures.lastRead') }}
          <time data-last-success-at :datetime="entry.lastSuccessAt">{{ formatChunkTime(entry.lastSuccessAt, timeZone) }}</time>
        </span>
      </div>

      <template v-if="entry.access !== 'ok'">
        <CorporationAccessRequired
          v-if="blockedAccessOf(entry) !== null"
          :access="blockedAccessOf(entry) as CorporationRoleAccess"
          :is-rechecking="recheckingIds.includes(entry.corporationId)"
          @recheck="recheckAccess(entry.corporationId)"
        />
        <p
          v-else
          :data-access-state="entry.access"
          role="status"
          class="rounded-sm border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-sm text-amber-300"
        >
          <span aria-hidden="true">⚠ </span>{{ t(`ledger.mining.moonChunks.access.${entry.access}`) }}
        </p>
      </template>

      <p v-else-if="entry.structures.length === 0" data-empty-structures class="text-sm text-slate-500">
        {{ t('miningModule.structures.empty') }}
      </p>

      <div v-else class="overflow-x-auto rounded-xl border border-slate-800 bg-slate-900">
        <table class="w-full">
          <thead class="bg-slate-900/50">
            <tr>
              <th
                v-for="column in COLUMNS"
                :key="column"
                scope="col"
                class="whitespace-nowrap px-3 py-3 text-left text-xs font-medium uppercase tracking-wider text-slate-400"
              >
                {{ t(`miningModule.structures.columns.${column}`) }}
              </th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-800">
            <tr v-for="row in entry.structures" :key="row.structureId" :data-structure-id="row.structureId" class="text-sm text-slate-200">
              <td class="max-w-64 px-3 py-2">
                <span
                  v-if="row.name !== null"
                  data-structure-name
                  class="block truncate"
                  :title="row.name"
                >{{ row.name }}</span>
                <UnknownValue v-else />
              </td>
              <td class="whitespace-nowrap px-3 py-2">
                <span v-if="row.typeName !== null" data-structure-type>{{ row.typeName }}</span>
                <UnknownValue v-else />
              </td>
              <td class="whitespace-nowrap px-3 py-2">
                <span v-if="row.solarSystemName !== null" data-structure-system>{{ row.solarSystemName }}</span>
                <UnknownValue v-else />
              </td>
              <td class="whitespace-nowrap px-3 py-2">
                <div v-if="row.fuelDays !== null" class="flex items-center gap-2">
                  <span data-fuel-days class="tabular-nums">{{ t('miningModule.structures.fuelDays', { days: fuelFormat.format(row.fuelDays) }) }}</span>
                  <span aria-hidden="true" class="block h-1.5 w-20 overflow-hidden rounded-full bg-slate-700">
                    <span class="block h-full" :class="healthMarks[row.health].bar" :style="{ width: `${fuelBarPercent(row)}%` }"></span>
                  </span>
                </div>
                <span v-else data-fuel-unknown><UnknownValue /></span>
              </td>
              <td class="whitespace-nowrap px-3 py-2">
                <span class="inline-flex items-center gap-1 rounded-sm border px-2 py-0.5 text-xs font-medium uppercase tracking-wider" :class="healthMarks[row.health].badge">
                  <span aria-hidden="true">{{ healthMarks[row.health].glyph }}</span>
                  <span :data-structure-health="row.health">{{ t(`miningModule.structures.health.${row.health}`) }}</span>
                </span>
              </td>
              <td class="px-3 py-2">
                <span v-if="row.offlineServiceNames.length > 0" data-offline-services class="text-red-300">{{ offlineServicesOf(row) }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>
  </div>
</template>
