<script setup lang="ts">
import { storeToRefs } from 'pinia'
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import PiSupplyCharacterFilter, { type SupplyCharacterSelection } from '@/components/planetary/PiSupplyCharacterFilter.vue'
import PiSection from '@/components/planetary/PiSection.vue'
import PiSupplyPendingBlocks from '@/components/planetary/PiSupplyPendingBlocks.vue'
import PiSupplyStockTransfer from '@/components/planetary/PiSupplyStockTransfer.vue'
import PiTierBadge from '@/components/planetary/PiTierBadge.vue'
import PiTierFilter from '@/components/planetary/PiTierFilter.vue'
import { useCopyFeedback } from '@/composables/useCopyFeedback'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { usePlanetaryTierFilter } from '@/composables/usePlanetaryTierFilter'
import { usePlanetaryTiers } from '@/composables/usePlanetaryTiers'
import { usePiCompanionStore } from '@/stores/piCompanion'
import { usePlanetaryStore } from '@/stores/planetary'
import { usePlanetarySupplyStore } from '@/stores/planetarySupply'
import { multibuyText } from '@/utils/multibuy'
import {
  MAX_SUPPLY_DAYS,
  NO_ROUNDING_STEP,
  SUPPLY_ROUNDING_STEPS,
  UNKNOWN_SUPPLY_TIER,
  buildSupplyGrid,
  explainSupplyCell,
  groupSupplyProductsByTier,
  isValidSupplyDays,
  sumKnownSupplyRows,
  supplyCharacterOptions,
  supplyProductLabel,
  type LaunchpadRefill,
  type SupplyTierKey,
} from '@/utils/planetarySupply'
import { pinDesignatorOf } from '@/utils/planetaryPinDesignator'

const ICON_SIZE = 32
const ONE_DECIMAL = 1
const WHOLE_NUMBER = 0
const TITLE_LINE_SEPARATOR = '\n'
const LEADING_AND_TOTAL_COLUMNS = 2

const emit = defineEmits<{ 'open-stock': [] }>()
const { t, locale } = useI18n()
const { formatNumber } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const { copied, failed, copy } = useCopyFeedback()
const planetaryStore = usePlanetaryStore()
const supplyStore = usePlanetarySupplyStore()
const companionStore = usePiCompanionStore()
const { tierOf, ensureCatalog } = usePlanetaryTiers()
const { selectedTier, matchesTier } = usePlanetaryTierFilter()

const { daysInput, roundingStep, optimized } = storeToRefs(supplyStore)

const rawDays = computed(() => String(daysInput.value).trim())
const days = computed(() => Number(rawDays.value))
const isDaysValid = computed(() => rawDays.value !== '' && isValidSupplyDays(days.value))

const launchpads = computed(() => supplyStore.data?.launchpads ?? [])
const hasFedLaunchpad = computed(() => launchpads.value.some(launchpad => launchpad.feeds.length > 0))
const grid = computed(() => buildSupplyGrid(launchpads.value, isDaysValid.value ? days.value : Number.NaN, roundingStep.value, optimized.value))

const selectedCharacter = ref<SupplyCharacterSelection>('all')
const characterOptions = computed(() => supplyCharacterOptions(launchpads.value))

const visibleRows = computed(() => grid.value.rows.filter(row => selectedCharacter.value === 'all' || row.characterId === selectedCharacter.value))
const visibleSums = computed(() => sumKnownSupplyRows(visibleRows.value))
const visibleProducts = computed(() => grid.value.columns.filter(column => matchesTier(column.typeId)
  && visibleRows.value.some(row => row.consumedTypeIds.includes(column.typeId))))
const tierGroups = computed(() => groupSupplyProductsByTier(visibleProducts.value, tierOf))
const groupHeaderSpan = computed(() => visibleRows.value.length + LEADING_AND_TOTAL_COLUMNS)

const typeNameById = computed(() => new Map(grid.value.columns.map(column => [column.typeId, column.typeName])))

const copyLines = computed(() => grid.value.totals
  .filter(total => total.quantity > 0)
  .flatMap(total => {
    const typeName = typeNameById.value.get(total.typeId)
    return typeName === null || typeName === undefined ? [] : [{ typeName, quantity: total.quantity }]
  }))

const unnamedTypeIds = computed(() => grid.value.totals
  .filter(total => total.quantity > 0 && typeNameById.value.get(total.typeId) === null)
  .map(total => total.typeId))

const limitedRows = computed(() => visibleRows.value.filter(row => row.refill.status === 'known' && row.refill.limited))

const hasUnreachedCapacity = computed(() => visibleRows.value.some(row => {
  return row.refill.status === 'known' && row.refill.capacityDays !== null && !row.refill.limited
}))

const showGrid = computed(() => supplyStore.error === null && isDaysValid.value && hasFedLaunchpad.value)

function tierLabel(tier: SupplyTierKey): string {
  return tier === UNKNOWN_SUPPLY_TIER ? t('pi.supply.tierUnknown') : t(`pi.tiers.${tier}`)
}

function planetLabel(planetName: string | null): string {
  return planetName ?? t('common.unknownName')
}

function characterOf(colonyId: string | null): string | null {
  return colonyId === null ? null : planetaryStore.characterNameByColonyId.get(colonyId) ?? null
}

function planetWithCharacter(row: { planetName: string | null; colonyId: string | null }): string {
  const character = characterOf(row.colonyId)
  return character === null ? planetLabel(row.planetName) : `${planetLabel(row.planetName)} (${character})`
}

function formatDecimal(value: number): string {
  return value.toLocaleString(locale.value, { minimumFractionDigits: ONE_DECIMAL, maximumFractionDigits: ONE_DECIMAL })
}

function lineOf(refill: LaunchpadRefill, typeId: number): LaunchpadRefill['lines'][number] | undefined {
  return refill.lines.find(line => line.typeId === typeId)
}

function roundingStepLabel(step: number): string {
  return step === NO_ROUNDING_STEP ? t('pi.supply.roundingNone') : formatNumber(step, WHOLE_NUMBER)
}

function cellTitle(refill: LaunchpadRefill, typeId: number): string | undefined {
  const explanation = explainSupplyCell(refill, typeId, roundingStep.value)
  if (explanation === null) return undefined

  const lines = [t('pi.supply.cell.need', {
    rate: formatNumber(explanation.dailyRate, WHOLE_NUMBER),
    days: formatNumber(explanation.days),
    need: formatNumber(explanation.need, WHOLE_NUMBER),
  })]
  if (explanation.limited) lines.push(t('pi.supply.cell.capped'))
  if (explanation.projectedStock > 0) lines.push(t('pi.supply.cell.stock', { stock: formatNumber(explanation.projectedStock, WHOLE_NUMBER) }))
  lines.push(t('pi.supply.cell.unrounded', { quantity: formatNumber(explanation.unroundedQuantity, WHOLE_NUMBER) }))
  if (explanation.rounding !== 'none') {
    const quantity = formatNumber(explanation.quantity, WHOLE_NUMBER)
    lines.push(optimized.value
      ? t('pi.supply.cell.optimized', { quantity })
      : t(`pi.supply.cell.rounded.${explanation.rounding}`, { quantity, step: formatNumber(explanation.roundingStep, WHOLE_NUMBER) }))
  }
  lines.push(t('pi.supply.cell.volume', {
    fill: formatNumber(explanation.fillVolumeM3, ONE_DECIMAL),
    capacity: formatNumber(explanation.capacityM3, ONE_DECIMAL),
  }))
  return lines.join(TITLE_LINE_SEPARATOR)
}

function autonomyClass(limited: boolean): string {
  return limited ? 'text-orange-400' : 'text-slate-300'
}

function copyTotals(): Promise<void> {
  return copy(multibuyText(copyLines.value))
}

onMounted(() => {
  void supplyStore.loadRefill()
  supplyStore.fetchInputNeeds()
  ensureCatalog()
})

watch(() => planetaryStore.lastSyncAt, () => supplyStore.fetchInputNeeds())

watch(characterOptions, options => {
  if (selectedCharacter.value !== 'all' && !options.some(option => option.characterId === selectedCharacter.value)) selectedCharacter.value = 'all'
})
</script>

<template>
  <div class="space-y-4" data-testid="pi-supply-tab">
    <ErrorBanner v-if="supplyStore.error" :message="supplyStore.error" dismissible @dismiss="supplyStore.clearError()" />

    <PiSection tab="supply" section-key="refill">
      <template #title>{{ t('pi.supply.title') }}</template>
      <p class="text-sm text-slate-500">{{ t('pi.supply.help') }}</p>

      <div class="mt-4 flex flex-wrap items-end gap-4">
        <label class="block">
          <span class="mb-1.5 block text-xs uppercase tracking-wider text-slate-500">{{ t('pi.supply.daysLabel') }}</span>
          <input
            v-model="daysInput"
            type="number"
            min="0"
            :max="MAX_SUPPLY_DAYS"
            step="any"
            data-testid="pi-supply-days"
            :class="[
              'w-28 rounded-md border bg-slate-800 px-3 py-1.5 font-mono-tech text-sm text-white focus:outline-hidden',
              isDaysValid ? 'border-slate-700 focus:border-cyan-500' : 'border-red-500/60 focus:border-red-400',
            ]"
          />
        </label>
        <label class="block">
          <span class="mb-1.5 block text-xs uppercase tracking-wider text-slate-500">{{ t('pi.supply.roundingLabel') }}</span>
          <select
            v-model.number="roundingStep"
            data-testid="pi-supply-rounding"
            class="w-28 rounded-md border border-slate-700 bg-slate-800 px-3 py-1.5 font-mono-tech text-sm text-white focus:border-cyan-500 focus:outline-hidden"
          >
            <option v-for="step in SUPPLY_ROUNDING_STEPS" :key="step" :value="step">{{ roundingStepLabel(step) }}</option>
          </select>
        </label>
        <button
          type="button"
          data-testid="pi-supply-optimize"
          :aria-pressed="optimized"
          :disabled="!isDaysValid"
          :class="[
            'rounded-md border px-3 py-1.5 text-sm font-semibold transition-colors focus:outline-hidden focus-visible:border-cyan-500 disabled:cursor-not-allowed disabled:opacity-50',
            optimized ? 'border-cyan-500 bg-cyan-500/15 text-cyan-300' : 'border-slate-700 bg-slate-800 text-slate-200 hover:border-slate-600',
          ]"
          @click="optimized = !optimized"
        >
          {{ t('pi.supply.optimize') }}
        </button>
        <button
          type="button"
          data-testid="pi-supply-copy"
          :disabled="copyLines.length === 0"
          class="btn-primary px-4 py-2 text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50"
          @click="copyTotals"
        >
          {{ copied ? t('pi.supply.copied') : t('pi.supply.copy') }}
        </button>
        <button
          type="button"
          data-testid="pi-supply-companion"
          :title="t('piCompanion.openTitle')"
          class="rounded-md border border-slate-700 bg-slate-800 px-3 py-1.5 text-sm font-semibold text-slate-200 transition-colors hover:border-slate-600 focus:outline-hidden focus-visible:border-cyan-500"
          @click="companionStore.open()"
        >
          {{ t('groupIndustry.companion.open') }}
        </button>
      </div>

      <p v-if="optimized && isDaysValid" class="mt-2 text-xs text-cyan-400" data-testid="pi-supply-optimize-hint">
        {{ t('pi.supply.optimizeHint', { days: formatNumber(days) }) }}
      </p>
      <p v-if="!isDaysValid" class="mt-2 text-xs text-red-400" data-testid="pi-supply-days-invalid">
        {{ t('pi.supply.daysInvalid', { max: MAX_SUPPLY_DAYS }) }}
      </p>
      <p v-if="supplyStore.refillError" class="mt-2 text-xs text-red-400" data-testid="pi-supply-refill-error">{{ supplyStore.refillError }}</p>
      <p v-if="failed" class="mt-2 text-xs text-red-400">{{ t('pi.supply.copyFailed') }}</p>
      <p v-if="unnamedTypeIds.length > 0" class="mt-2 text-xs text-amber-400" data-testid="pi-supply-unnamed">
        {{ t('pi.supply.unnamed', { types: unnamedTypeIds.map(typeId => `#${typeId}`).join(', ') }) }}
      </p>
    </PiSection>

    <div v-if="supplyStore.isLoading && supplyStore.data === null" class="flex items-center justify-center py-16">
      <div class="flex flex-col items-center gap-4">
        <LoadingSpinner size="xl" class="text-cyan-500" />
        <span class="text-sm text-slate-400">{{ t('pi.supply.loading') }}</span>
      </div>
    </div>

    <template v-else-if="supplyStore.data !== null">
      <p
        v-if="!supplyStore.data.complete"
        class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-2 text-sm text-amber-300"
        data-testid="pi-supply-incomplete"
      >
        {{ t('pi.supply.incomplete') }}
      </p>

      <div
        v-if="!hasFedLaunchpad"
        class="rounded-xl border border-slate-800 bg-slate-900 px-6 py-12 text-center text-sm text-slate-400"
        data-testid="pi-supply-empty"
      >
        {{ t('pi.supply.empty') }}
      </div>

      <template v-else-if="showGrid">
        <p
          v-if="grid.excludedCount > 0"
          class="rounded-lg border border-slate-700 bg-slate-900 px-4 py-2 text-sm text-slate-300"
          data-testid="pi-supply-excluded"
        >
          {{ t('pi.supply.excluded', { count: grid.excludedCount }, grid.excludedCount) }}
        </p>

        <p
          v-for="row in limitedRows"
          :key="`warning-${row.key}`"
          class="rounded-lg border border-orange-500/30 bg-orange-500/10 px-4 py-2 text-sm text-orange-300"
          data-testid="pi-supply-capacity-warning"
        >
          {{ t('pi.supply.capacityWarning', {
            planet: planetWithCharacter(row),
            capacityDays: row.refill.capacityDays === null ? '' : formatDecimal(row.refill.capacityDays),
            days: formatNumber(days),
          }) }}
        </p>

        <PiSupplyStockTransfer :launchpads="launchpads" :days="days" :rounding-step="roundingStep" :optimized="optimized" :rows="grid.rows" @open-stock="emit('open-stock')" />

        <div class="flex flex-wrap items-center gap-x-6 gap-y-2">
          <PiTierFilter v-model="selectedTier" test-id="supply-tier-filter" />
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs uppercase tracking-wider text-slate-500">{{ t('pi.supply.character') }}</span>
            <PiSupplyCharacterFilter v-model="selectedCharacter" :characters="characterOptions" />
          </div>
        </div>

        <PiSection tab="supply" section-key="grid">
          <template #title>{{ t('pi.supply.gridTitle') }}</template>
          <div class="overflow-x-auto">
            <table class="w-full text-sm" data-testid="pi-supply-grid">
              <thead>
                <tr class="border-b border-slate-800 text-left text-xs uppercase tracking-wider text-slate-500">
                  <th class="px-4 py-3 font-medium">{{ t('pi.supply.product') }}</th>
                  <th
                    v-for="row in visibleRows"
                    :key="row.key"
                    class="max-w-40 px-3 py-3 text-right font-medium normal-case tracking-normal"
                    data-testid="pi-supply-launchpad"
                    :data-launchpad-key="row.key"
                  >
                    <div class="truncate font-medium text-white" :title="planetLabel(row.planetName)">{{ planetLabel(row.planetName) }}</div>
                    <div class="flex items-baseline justify-end gap-1.5 text-xs font-normal text-slate-500">
                      <span class="min-w-0 truncate" :title="row.launchpadTypeName ?? ''">{{ row.launchpadTypeName }}</span>
                      <span class="whitespace-nowrap font-mono text-cyan-300">{{ pinDesignatorOf(row.pinId) }}</span>
                    </div>
                    <div v-if="characterOf(row.colonyId) !== null" class="truncate text-xs font-normal text-cyan-400" :title="characterOf(row.colonyId) ?? ''" data-testid="pi-supply-row-character">{{ characterOf(row.colonyId) }}</div>
                  </th>
                  <th class="px-3 py-3 text-right font-medium">{{ t('pi.supply.total') }}</th>
                </tr>
              </thead>
              <tbody>
                <template v-for="group in tierGroups" :key="group.tier">
                  <tr class="bg-slate-950/40" data-testid="pi-supply-tier-group" :data-tier="group.tier">
                    <th :colspan="groupHeaderSpan" scope="colgroup" class="px-4 py-1.5 text-left text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ tierLabel(group.tier) }}</th>
                  </tr>
                  <tr
                    v-for="product in group.products"
                    :key="product.typeId"
                    class="border-b border-slate-800/60"
                    data-testid="pi-supply-product-row"
                    :data-type-id="product.typeId"
                  >
                    <td class="max-w-56 px-4 py-2">
                      <div class="flex items-center gap-2">
                        <img
                          loading="lazy"
                          decoding="async"
                          width="24"
                          height="24"
                          :src="getTypeIconUrl(product.typeId, ICON_SIZE)"
                          :alt="supplyProductLabel(product)"
                          class="h-6 w-6 shrink-0 rounded"
                          @error="onImageError"
                        />
                        <span class="truncate text-white" :title="supplyProductLabel(product)">{{ supplyProductLabel(product) }}</span>
                        <PiTierBadge :tier="tierOf(product.typeId)" />
                      </div>
                    </td>
                    <td
                      v-for="row in visibleRows"
                      :key="row.key"
                      class="px-3 py-2 text-right font-mono-tech text-slate-200"
                      data-testid="pi-supply-cell"
                      :data-type-id="product.typeId"
                      :data-launchpad-key="row.key"
                      :title="cellTitle(row.refill, product.typeId)"
                    >
                      <template v-if="row.consumedTypeIds.includes(product.typeId)">
                        <span v-if="row.refill.status === 'unknown'" class="text-slate-500" data-testid="pi-supply-unknown">{{ t('pi.supply.unknown') }}</span>
                        <template v-else>
                          <span
                            v-if="lineOf(row.refill, product.typeId)?.rounding === 'down'"
                            class="mr-1 text-orange-400"
                            data-testid="pi-supply-rounded-down"
                            :title="optimized ? t('pi.supply.roundedDownOptimized') : t('pi.supply.roundedDown')"
                          >↓</span>{{ formatNumber(lineOf(row.refill, product.typeId)?.quantity, WHOLE_NUMBER) }}
                        </template>
                      </template>
                    </td>
                    <td
                      class="px-3 py-2 text-right font-mono-tech font-semibold text-slate-100"
                      data-testid="pi-supply-total-cell"
                      :data-type-id="product.typeId"
                    >
                      <template v-if="visibleSums.quantityByType.has(product.typeId)">{{ formatNumber(visibleSums.quantityByType.get(product.typeId), 0) }}</template>
                    </td>
                  </tr>
                </template>
              </tbody>
              <tfoot>
                <tr class="bg-slate-950/60 text-slate-100">
                  <td class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('pi.supply.bring') }}</td>
                  <td
                    v-for="row in visibleRows"
                    :key="row.key"
                    class="px-3 py-3 text-right font-mono-tech"
                    data-testid="pi-supply-bring"
                    :data-launchpad-key="row.key"
                  >
                    <span v-if="row.refill.bringM3 === null" class="text-slate-500" data-testid="pi-supply-unknown">{{ t('pi.supply.unknown') }}</span>
                    <template v-else>{{ formatNumber(row.refill.bringM3, ONE_DECIMAL) }} m³</template>
                  </td>
                  <td class="px-3 py-3 text-right font-mono-tech font-semibold" data-testid="pi-supply-total-bring">
                    {{ formatNumber(visibleSums.totalM3, ONE_DECIMAL) }} m³
                  </td>
                </tr>
                <tr class="bg-slate-950/60">
                  <td class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('pi.supply.autonomy') }}</td>
                  <td
                    v-for="row in visibleRows"
                    :key="row.key"
                    class="px-3 py-3 text-right font-mono-tech"
                    :class="autonomyClass(row.refill.limited)"
                    data-testid="pi-supply-autonomy"
                    :data-launchpad-key="row.key"
                  >
                    <span v-if="row.refill.status === 'unknown'" class="text-slate-500" data-testid="pi-supply-unknown">{{ t('pi.supply.unknown') }}</span>
                    <template v-else-if="row.refill.autonomyDays === null">{{ t('pi.supply.noConsumption') }}</template>
                    <template v-else>{{ t('pi.supply.daysShort', { value: formatDecimal(row.refill.autonomyDays) }) }}</template>
                  </td>
                  <td class="px-3 py-3"></td>
                </tr>
                <tr class="bg-slate-950/60" data-testid="pi-supply-capacity-row">
                  <td class="px-4 py-3 text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('pi.supply.capacityDays') }}</td>
                  <td
                    v-for="row in visibleRows"
                    :key="row.key"
                    class="px-3 py-3 text-right font-mono-tech"
                    data-testid="pi-supply-capacity-days"
                    :data-launchpad-key="row.key"
                  >
                    <span v-if="row.refill.capacityDays === null" class="text-slate-500">{{ t('pi.supply.unknown') }}</span>
                    <template v-else-if="!Number.isFinite(row.refill.capacityDays)">{{ t('pi.supply.noConsumption') }}</template>
                    <template v-else>{{ t('pi.supply.daysShort', { value: formatDecimal(row.refill.capacityDays) }) }}</template>
                  </td>
                  <td class="px-3 py-3"></td>
                </tr>
              </tfoot>
            </table>
          </div>
          <p v-if="hasUnreachedCapacity" class="mt-3 text-xs text-slate-400" data-testid="pi-supply-capacity-hint">
            {{ t('pi.supply.capacityHint') }}
          </p>
        </PiSection>
      </template>
    </template>

    <PiSupplyPendingBlocks :totals="grid.totals" :type-names="typeNameById" @open-stock="emit('open-stock')" />
  </div>
</template>
