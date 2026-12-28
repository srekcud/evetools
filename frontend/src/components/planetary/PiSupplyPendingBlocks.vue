<script setup lang="ts">
import { computed, onMounted, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import PiSection from '@/components/planetary/PiSection.vue'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { usePlanetaryStore } from '@/stores/planetary'
import { usePlanetaryPendingStockStore } from '@/stores/planetaryPendingStock'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import { usePlanetaryStockStore } from '@/stores/planetaryStock'
import { buildPickupPlan, shortfallOf, sortBringBack } from '@/utils/planetaryPickup'
import type { PendingOutput, PickupSource } from '@/utils/planetaryPickup'
import { salePrice, type SaleSource } from '@/utils/planetaryPlanner'

const ICON_SIZE = 32
const ONE_DECIMAL = 1
const SECONDS_PER_HOUR = 3600
const SALE_SOURCE_LABEL_KEY: Record<SaleSource, string> = {
  'jita-sell': 'pi.planner.settings.jitaSell',
  'jita-buy': 'pi.planner.settings.jitaBuy',
  hub: 'pi.planner.settings.hubSource',
}

const props = defineProps<{
  totals: readonly { typeId: number; quantity: number }[]
  typeNames: ReadonlyMap<number, string | null>
}>()

const emit = defineEmits<{ 'open-stock': [] }>()
const { t } = useI18n()
const { formatNumber, formatIsk } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const planetaryStore = usePlanetaryStore()
const pendingStore = usePlanetaryPendingStockStore()
const stockStore = usePlanetaryStockStore()
const plannerStore = usePlanetaryPlannerStore()

const homeByTypeId = computed(() => new Map(stockStore.rows.map(row => [row.typeId, row.home])))

function homeOf(typeId: number): number | null {
  return homeByTypeId.value.get(typeId) ?? null
}

function shortfallOfRow(row: { typeId: number; remaining: number }): number | null {
  return shortfallOf(row.remaining, homeOf(row.typeId))
}

const outputs = computed(() => pendingStore.data?.pendingOutputs ?? [])
const pickupRows = computed(() => pendingStore.data === null
  ? []
  : buildPickupPlan(props.totals, props.typeNames, pendingStore.data.pendingOutputs, pendingStore.data.customsOfficeStocks))
const bringBackRows = computed(() => sortBringBack(outputs.value))
const hasUnknownSource = computed(() => pickupRows.value.some(row => row.unknownSources.length > 0))

const saleSourceLabel = computed(() => {
  const source = plannerStore.settings.saleSource
  if (source !== 'hub') return t(SALE_SOURCE_LABEL_KEY[source])

  const hub = plannerStore.hub
  return hub === null || hub.structureName === ''
    ? t('pi.planner.settings.hubSourceUnnamed')
    : t(SALE_SOURCE_LABEL_KEY.hub, { name: hub.structureName })
})

function valueOf(output: PendingOutput): number | null {
  const catalog = plannerStore.catalog
  if (catalog === null || output.quantity === null) return null

  const price = salePrice(output.typeId, catalog, plannerStore.settings.saleSource)
  return price === null ? null : output.quantity * price
}

const bringBackValues = computed(() => bringBackRows.value.map(valueOf))
const knownValues = computed(() => bringBackValues.value.filter((value): value is number => value !== null))
const unknownValueCount = computed(() => bringBackValues.value.length - knownValues.value.length)
const totalValue = computed(() => knownValues.value.length === 0 ? null : knownValues.value.reduce((sum, value) => sum + value, 0))

function typeLabel(typeId: number, typeName: string | null): string {
  return typeName ?? `#${typeId}`
}

function planetLabel(planetName: string | null): string {
  return planetName ?? t('common.unknownName')
}

function sourceLabel(source: PickupSource): string {
  if (source.kind === 'colony') return planetLabel(source.planetName)

  return source.probable && source.planetName !== null
    ? t('pi.supply.pickup.customsOfficeProbable', { planet: source.planetName })
    : t('pi.supply.pickup.customsOfficeUnlocated')
}

function ageHours(dataAgeSeconds: number): number {
  return Math.floor(dataAgeSeconds / SECONDS_PER_HOUR)
}

function staleClass(dataStale: boolean): string {
  return dataStale ? 'text-orange-400' : 'text-slate-200'
}

function destinationLabel(output: PendingOutput): string {
  return output.destination === 'colony'
    ? t('pi.supply.bringBack.to', { planets: output.consumers.map(consumer => consumer.planetName).join(', ') })
    : t('pi.supply.bringBack.unplaced')
}

onMounted(() => {
  pendingStore.fetchPendingStock()
  stockStore.load()
})

watch(() => planetaryStore.lastSyncAt, () => pendingStore.fetchPendingStock())
</script>

<template>
  <div class="space-y-4" data-testid="pi-supply-pending">
    <ErrorBanner v-if="pendingStore.error" :message="pendingStore.error" dismissible @dismiss="pendingStore.clearError()" />

    <div v-if="pendingStore.isLoading && pendingStore.data === null" class="flex items-center justify-center py-10">
      <div class="flex flex-col items-center gap-4">
        <LoadingSpinner size="xl" class="text-cyan-500" />
        <span class="text-sm text-slate-400">{{ t('pi.supply.pickup.loading') }}</span>
      </div>
    </div>

    <template v-else-if="pendingStore.data !== null">
      <p
        v-if="!pendingStore.data.complete"
        class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-2 text-sm text-amber-300"
        data-testid="pi-pending-incomplete"
      >
        {{ t('pi.supply.pickup.incomplete') }}
      </p>

      <PiSection v-if="pickupRows.length > 0" tab="supply" section-key="pickup" data-testid="pi-pickup">
        <template #title>{{ t('pi.supply.pickup.title') }}</template>
        <p class="mb-3 text-sm text-slate-500">{{ t('pi.supply.pickup.help') }}</p>
        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-800 text-left text-xs uppercase tracking-wider text-slate-500">
                <th class="px-4 py-3 font-medium">{{ t('pi.supply.pickup.product') }}</th>
                <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.pickup.needed') }}</th>
                <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.pickup.amount') }}</th>
                <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.pickup.remaining') }}</th>
                <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.pickup.home') }}</th>
                <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.pickup.shortfall') }}</th>
                <th class="px-4 py-3 font-medium">{{ t('pi.supply.pickup.sources') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="row in pickupRows"
                :key="row.typeId"
                class="border-b border-slate-800/60 align-top"
                data-testid="pi-pickup-row"
                :data-type-id="row.typeId"
              >
                <td class="max-w-56 px-4 py-2">
                  <div class="flex items-center gap-2">
                    <img
                      loading="lazy"
                      decoding="async"
                      width="24"
                      height="24"
                      :src="getTypeIconUrl(row.typeId, ICON_SIZE)"
                      :alt="typeLabel(row.typeId, row.typeName)"
                      class="h-6 w-6 shrink-0 rounded"
                      @error="onImageError"
                    />
                    <span class="truncate font-medium text-white" :title="typeLabel(row.typeId, row.typeName)">{{ typeLabel(row.typeId, row.typeName) }}</span>
                  </div>
                </td>
                <td class="px-3 py-2 text-right font-mono-tech text-slate-200" data-testid="pi-pickup-needed">{{ formatNumber(row.needed, 0) }}</td>
                <td class="px-3 py-2 text-right font-mono-tech font-semibold text-cyan-400" data-testid="pi-pickup-amount">{{ formatNumber(row.pickup, 0) }}</td>
                <td class="px-3 py-2 text-right font-mono-tech text-slate-200" data-testid="pi-pickup-remaining">{{ formatNumber(row.remaining, 0) }}</td>
                <td class="px-3 py-2 text-right font-mono-tech text-slate-200" data-testid="pi-pickup-home">
                  <UnknownValue v-if="homeOf(row.typeId) === null" />
                  <template v-else>{{ formatNumber(homeOf(row.typeId), 0) }}</template>
                </td>
                <td class="px-3 py-2 text-right font-mono-tech" data-testid="pi-pickup-shortfall">
                  <UnknownValue v-if="shortfallOfRow(row) === null" />
                  <template v-else>
                    <span :class="shortfallOfRow(row) === 0 ? 'text-slate-200' : 'font-semibold text-orange-400'">{{ formatNumber(shortfallOfRow(row), 0) }}</span>
                    <button
                      v-if="shortfallOfRow(row) !== 0"
                      type="button"
                      class="ml-2 text-xs text-cyan-300 hover:text-cyan-200 hover:underline"
                      data-testid="pi-pickup-open-stock"
                      @click="emit('open-stock')"
                    >{{ t('pi.supply.pickup.openStock') }}</button>
                  </template>
                </td>
                <td class="px-4 py-2">
                  <ul class="space-y-1">
                    <li
                      v-for="source in row.sources"
                      :key="`${source.kind}-${source.colonyId}`"
                      class="flex items-baseline gap-3"
                      data-testid="pi-pickup-source"
                      :data-kind="source.kind"
                    >
                      <span class="min-w-0 flex-1 truncate" :class="source.kind === 'customs' ? 'text-cyan-300' : 'text-slate-300'" :title="sourceLabel(source)" data-testid="pi-pickup-source-planet">{{ sourceLabel(source) }}</span>
                      <span v-if="source.characterName" class="max-w-32 shrink-0 truncate text-xs text-cyan-400" :title="source.characterName" data-testid="pi-pickup-source-character">{{ source.characterName }}</span>
                      <span class="font-mono-tech" :class="staleClass(source.dataStale)" data-testid="pi-pickup-source-quantity">{{ formatNumber(source.quantity, 0) }}</span>
                      <span class="font-mono-tech text-xs text-slate-500" data-testid="pi-pickup-source-volume">
                        <template v-if="source.volumeM3 === null">{{ t('pi.supply.bringBack.unknown') }}</template>
                        <template v-else>{{ formatNumber(source.volumeM3, ONE_DECIMAL) }} m³</template>
                      </span>
                    </li>
                    <li
                      v-for="source in row.unknownSources"
                      :key="source.colonyId"
                      class="flex items-baseline gap-3 text-slate-500"
                      data-testid="pi-pickup-unknown-source"
                    >
                      <span class="min-w-0 flex-1 truncate" :title="planetLabel(source.planetName)">{{ planetLabel(source.planetName) }}</span>
                      <span v-if="source.characterName" class="max-w-32 shrink-0 truncate text-xs text-cyan-400" :title="source.characterName" data-testid="pi-pickup-source-character">{{ source.characterName }}</span>
                      <span class="font-mono-tech text-xs">{{ t('pi.supply.pickup.unknownSource') }}</span>
                    </li>
                  </ul>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-if="hasUnknownSource" class="px-1 pt-3 text-xs text-slate-500" data-testid="pi-pickup-unknown-note">
          {{ t('pi.supply.pickup.unknownNote') }}
        </p>
      </PiSection>

      <PiSection tab="supply" section-key="bringback" data-testid="pi-bringback">
        <template #title>{{ t('pi.supply.bringBack.title') }}</template>
        <div
          v-if="bringBackRows.length === 0"
          class="px-6 py-10 text-center text-sm text-slate-400"
          data-testid="pi-bringback-empty"
        >
          {{ t('pi.supply.bringBack.empty') }}
        </div>
        <div v-else class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr class="border-b border-slate-800 text-left text-xs uppercase tracking-wider text-slate-500">
                <th class="px-4 py-3 font-medium">{{ t('pi.supply.bringBack.planet') }}</th>
                <th class="px-3 py-3 font-medium">{{ t('pi.supply.bringBack.product') }}</th>
                <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.bringBack.quantity') }}</th>
                <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.bringBack.volume') }}</th>
                <th class="px-3 py-3 text-right font-medium" data-testid="pi-bringback-value-header">{{ t('pi.supply.bringBack.value', { source: saleSourceLabel }) }}</th>
                <th class="px-4 py-3 font-medium">{{ t('pi.supply.bringBack.destination') }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="(output, index) in bringBackRows"
                :key="`${output.colonyId}-${output.typeId}`"
                class="border-b border-slate-800/60"
                data-testid="pi-bringback-row"
              >
                <td class="max-w-56 px-4 py-2">
                  <div class="truncate font-medium text-white" :title="planetLabel(output.planetName)" data-testid="pi-bringback-planet">{{ planetLabel(output.planetName) }}</div>
                  <div v-if="output.characterName" class="truncate text-xs text-cyan-400" :title="output.characterName" data-testid="pi-bringback-character">{{ output.characterName }}</div>
                  <div v-if="output.solarSystemName" class="truncate text-xs text-slate-500" :title="output.solarSystemName">{{ output.solarSystemName }}</div>
                </td>
                <td class="max-w-56 px-3 py-2">
                  <div class="flex items-center gap-2">
                    <img
                      loading="lazy"
                      decoding="async"
                      width="24"
                      height="24"
                      :src="getTypeIconUrl(output.typeId, ICON_SIZE)"
                      :alt="typeLabel(output.typeId, output.typeName)"
                      class="h-6 w-6 shrink-0 rounded"
                      @error="onImageError"
                    />
                    <span class="truncate text-slate-200" :title="typeLabel(output.typeId, output.typeName)">{{ typeLabel(output.typeId, output.typeName) }}</span>
                  </div>
                </td>
                <td
                  class="px-3 py-2 text-right font-mono-tech"
                  :class="staleClass(output.dataStale)"
                  data-testid="pi-bringback-quantity"
                >
                  <span v-if="output.quantity === null" class="text-slate-500" data-testid="pi-bringback-unknown">{{ t('pi.supply.bringBack.unknown') }}</span>
                  <template v-else>{{ formatNumber(output.quantity, 0) }}</template>
                  <span v-if="output.dataStale" class="ml-1 text-xs" data-testid="pi-bringback-age">{{ t('pi.supply.bringBack.age', { hours: ageHours(output.dataAgeSeconds) }) }}</span>
                </td>
                <td class="px-3 py-2 text-right font-mono-tech text-slate-200" data-testid="pi-bringback-volume">
                  <span v-if="output.volumeM3 === null" class="text-slate-500">{{ t('pi.supply.bringBack.unknown') }}</span>
                  <template v-else>{{ formatNumber(output.volumeM3, ONE_DECIMAL) }} m³</template>
                </td>
                <td class="px-3 py-2 text-right font-mono-tech text-slate-200" data-testid="pi-bringback-value">
                  <span v-if="bringBackValues[index] === null" class="text-slate-500">{{ t('pi.supply.bringBack.unknown') }}</span>
                  <template v-else>{{ formatIsk(bringBackValues[index]) }}</template>
                </td>
                <td
                  class="max-w-72 px-4 py-2"
                  :class="output.destination === 'colony' ? 'text-slate-200' : 'text-slate-400'"
                  data-testid="pi-bringback-destination"
                  :data-destination="output.destination"
                >
                  <div class="line-clamp-2" :title="destinationLabel(output)">{{ destinationLabel(output) }}</div>
                </td>
              </tr>
            </tbody>
            <tfoot>
              <tr class="bg-slate-950/60 text-slate-100">
                <td class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('pi.supply.bringBack.total') }}</td>
                <td></td>
                <td></td>
                <td></td>
                <td class="px-3 py-3 text-right font-mono-tech font-semibold">
                  <span v-if="totalValue === null" class="text-slate-500" data-testid="pi-bringback-total-value">{{ t('pi.supply.bringBack.unknown') }}</span>
                  <span v-else data-testid="pi-bringback-total-value">{{ formatIsk(totalValue) }}</span>
                  <span v-if="unknownValueCount > 0" class="ml-1 text-xs font-normal text-amber-400" data-testid="pi-bringback-total-unknown">{{ t('pi.supply.bringBack.unknownPrices', { count: unknownValueCount }, unknownValueCount) }}</span>
                </td>
                <td></td>
              </tr>
            </tfoot>
          </table>
        </div>
      </PiSection>
    </template>
  </div>
</template>
