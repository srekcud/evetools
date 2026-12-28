<script setup lang="ts">
import { computed, ref, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { TIER_CONFIG } from '@/composables/usePlanetaryHelpers'
import { useEveImages } from '@/composables/useEveImages'
import { usePlannerDisplay } from '@/composables/usePlannerDisplay'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import { indexCatalog, parseDecimalInput, type PlanetaryTier, type PlannerType } from '@/utils/planetaryPlanner'
import type { MaximumProductionStatus } from '@/utils/planetaryPlanets'
import FormField from '@/components/common/FormField.vue'
import PiSection from '@/components/planetary/PiSection.vue'

const SELECTABLE_TIERS: readonly PlanetaryTier[] = ['P4', 'P3', 'P2', 'P1']
const ICON_SIZE = 32

const { t } = useI18n()
const targetFieldIdPrefix = useId()

function targetInputId(rowIndex: number): string {
  return `${targetFieldIdPrefix}-target-${rowIndex}`
}

function targetErrorId(rowIndex: number): string {
  return `${targetInputId(rowIndex)}-error`
}
const store = usePlanetaryPlannerStore()
const { getTypeIconUrl, onImageError } = useEveImages()
const { typeOf, formatPlannerIsk, formatNumber } = usePlannerDisplay()

type DisabledReason = Exclude<MaximumProductionStatus, 'doesNotFit'>

const invalidTargets = ref<Record<number, boolean>>({})
const invalidPlanetBudget = ref(false)
const doesNotFit = ref(false)

const selectableGroups = computed(() => {
  const catalog = store.catalog
  if (!catalog) return []
  const { recipeByOutput } = indexCatalog(catalog)
  return SELECTABLE_TIERS.map(tier => ({
    tier,
    types: catalog.types.filter((type: PlannerType) => type.tier === tier && recipeByOutput.has(type.typeId)),
  })).filter(group => group.types.length > 0)
})

const rows = computed(() =>
  store.productions.map((production, index) => ({
    index,
    production,
    type: typeOf(production.typeId),
    profit: store.plan ? store.plan.summary.profitPerDay[index] : null,
    addedPlanets: store.planetPlan ? store.planetPlan.addedByProduction[index] : null,
    allocations: store.planetPlan && store.selectedIndex === index ? store.planetPlan.allocations[index] : [],
  })),
)

const disabledReason = computed<DisabledReason | null>(() => {
  if (store.productions.length === 0) return 'noProductions'
  if (store.planetPlan === null || store.planetPlan.accountMaxPlanets === null) return 'unknownBudget'
  return store.planetPlan.incomplete ? 'incomplete' : null
})

const shownReason = computed<MaximumProductionStatus | null>(() => disabledReason.value ?? (doesNotFit.value ? 'doesNotFit' : null))

const usage = computed(() => {
  const planetPlan = store.planetPlan
  const summary = store.plan ? store.plan.summary : null
  if (store.productions.length === 0 || planetPlan === null || planetPlan.accountMaxPlanets === null || summary === null) return null
  const profitKnown = summary.profitPerDay.some(profit => profit !== null)
  return {
    planets: planetPlan.totalPlanets,
    budget: planetPlan.accountMaxPlanets,
    profit: profitKnown ? summary.totalProfitPerDay : null,
    profitIncomplete: summary.profitIncomplete,
  }
})

watch(() => store.planetPlan, () => {
  doesNotFit.value = false
})

function onPlanetBudgetInput(event: Event): void {
  const raw = (event.target as HTMLInputElement).value
  if (raw.trim() === '') {
    store.setMaximumPlanetBudget(null)
    invalidPlanetBudget.value = false
    return
  }
  invalidPlanetBudget.value = !store.setMaximumPlanetBudget(parseDecimalInput(raw))
}

function onMaximumProduction(): void {
  doesNotFit.value = store.applyMaximumProduction().status === 'doesNotFit'
}

function onAdd(event: Event): void {
  const select = event.target as HTMLSelectElement
  const selected = select.value
  select.value = ''
  if (selected !== '') store.addProduction(Number(selected))
}

function onTargetInput(index: number, event: Event): void {
  const accepted = store.setTarget(index, parseDecimalInput((event.target as HTMLInputElement).value))
  invalidTargets.value = { ...invalidTargets.value, [index]: !accepted }
}

function onRemove(index: number): void {
  store.removeProduction(index)
  invalidTargets.value = {}
}

function rowClass(index: number): string[] {
  return [
    'rounded-lg border p-3 transition-colors',
    store.selectedIndex === index ? 'border-cyan-500/50 bg-cyan-500/5' : 'border-slate-800 bg-slate-950/40 hover:border-slate-700',
  ]
}
</script>

<template>
  <PiSection tab="planner" section-key="productions" data-testid="planner-productions">
    <template #title>{{ t('pi.planner.productions.title') }}</template>

    <div class="mb-4" data-testid="planner-max">
      <FormField
        :label="t('pi.planner.productions.maximumBudgetLabel')"
        :error="invalidPlanetBudget ? t('pi.planner.productions.maximumBudgetInvalid') : null"
        class="mb-2"
      >
        <template #default="{ id, describedBy }">
          <input
            :id="id"
            :aria-describedby="describedBy"
            :aria-invalid="invalidPlanetBudget"
            type="number"
            inputmode="numeric"
            min="1"
            step="1"
            data-testid="planner-max-budget"
            :placeholder="store.planetPlan !== null && store.planetPlan.accountMaxPlanets !== null ? String(store.planetPlan.accountMaxPlanets) : undefined"
            :value="store.maximumPlanetBudget === null ? '' : store.maximumPlanetBudget"
            :class="['w-full rounded-md border bg-slate-800 px-2 py-1 font-mono-tech text-sm text-white focus:outline-hidden', invalidPlanetBudget ? 'border-red-500/60' : 'border-slate-700 focus:border-cyan-500']"
            @input="onPlanetBudgetInput"
          />
        </template>
      </FormField>
      <button
        type="button"
        data-testid="planner-max-production"
        class="w-full rounded-md border border-cyan-500/50 bg-cyan-500/10 px-3 py-1.5 text-sm font-medium text-cyan-300 transition-colors hover:bg-cyan-500/20 disabled:cursor-not-allowed disabled:border-slate-700 disabled:bg-slate-800 disabled:text-slate-500"
        :disabled="disabledReason !== null"
        @click="onMaximumProduction"
      >
        {{ t('pi.planner.productions.maximumProduction') }}
      </button>
      <p v-if="shownReason !== null" class="mt-1.5 text-xs text-amber-400" data-testid="planner-max-reason" :data-reason="shownReason">
        {{ t(`pi.planner.productions.maximumReason.${shownReason}`) }}
      </p>
      <p v-if="usage !== null" class="mt-1.5 text-xs text-slate-400" data-testid="planner-max-usage" :data-planets="usage.planets" :data-budget="usage.budget">
        {{ t('pi.planner.productions.maximumUsage', { planets: formatNumber(usage.planets, 0), budget: formatNumber(usage.budget, 0) }) }}
        <span :class="['font-mono-tech', usage.profit !== null && usage.profit < 0 ? 'text-red-400' : 'text-emerald-400']">{{ usage.profit === null ? t('pi.planner.unknown') : formatPlannerIsk(usage.profit) }}</span>
        <span v-if="usage.profitIncomplete" class="text-amber-400">{{ t('pi.planner.summary.profitIncomplete') }}</span>
      </p>
    </div>

    <label class="mb-4 block">
      <span class="mb-1.5 block text-xs uppercase tracking-wider text-slate-500">{{ t('pi.planner.productions.addLabel') }}</span>
      <select
        data-testid="planner-add-select"
        class="w-full rounded-md border border-slate-700 bg-slate-800 px-3 py-1.5 text-sm text-white focus:border-cyan-500 focus:outline-hidden"
        @change="onAdd"
      >
        <option value="">{{ t('pi.planner.productions.addPlaceholder') }}</option>
        <optgroup v-for="group in selectableGroups" :key="group.tier" :label="t(`pi.planner.tiers.${group.tier}`)">
          <option v-for="type in group.types" :key="type.typeId" :value="type.typeId">{{ type.name }}</option>
        </optgroup>
      </select>
    </label>

    <p v-if="store.productions.length === 0" class="rounded-lg border border-dashed border-slate-700 p-4 text-sm text-slate-400" data-testid="planner-empty">
      {{ t('pi.planner.empty') }}
    </p>

    <ul v-else class="space-y-2">
      <li v-for="row in rows" :key="row.index" :class="rowClass(row.index)" data-testid="planner-production-row" :data-selected="store.selectedIndex === row.index">
        <div class="flex items-center gap-2">
          <button
            type="button"
            class="flex min-w-0 flex-1 items-center gap-2 text-left"
            :title="row.type.name"
            :aria-label="t('pi.planner.productions.select', { name: row.type.name })"
            :aria-pressed="store.selectedIndex === row.index"
            @click="store.selectProduction(row.index)"
          >
            <img loading="lazy" decoding="async" width="24" height="24" :src="getTypeIconUrl(row.type.typeId, ICON_SIZE)" alt="" class="h-6 w-6 shrink-0 rounded-sm" @error="onImageError" />
            <span :class="['shrink-0 rounded-sm border px-1.5 py-0.5 text-xs', TIER_CONFIG[row.type.tier].badgeBg, TIER_CONFIG[row.type.tier].badgeText, TIER_CONFIG[row.type.tier].badgeBorder]">{{ row.type.tier }}</span>
            <span class="min-w-0 truncate text-sm font-medium text-slate-100">{{ row.type.name }}</span>
          </button>
          <button
            type="button"
            class="shrink-0 rounded-md p-1 text-slate-500 transition-colors hover:bg-red-500/15 hover:text-red-400"
            :aria-label="t('pi.planner.productions.remove', { name: row.type.name })"
            @click="onRemove(row.index)"
          >
            <svg aria-hidden="true" class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
            </svg>
          </button>
        </div>

        <div class="mt-2 flex flex-wrap items-end gap-3">
          <FormField
            :id="targetInputId(row.index)"
            class="min-w-0 flex-1"
            :label="t('pi.planner.productions.targetLabel')"
          >
            <template #default="{ id }">
              <input
                :id="id"
                :aria-describedby="invalidTargets[row.index] === true ? targetErrorId(row.index) : undefined"
                :aria-invalid="invalidTargets[row.index] === true"
                type="number"
                inputmode="decimal"
                min="0"
                step="any"
                data-testid="planner-target-input"
                :value="row.production.targetPerDay"
                :class="['w-full rounded-md border bg-slate-800 px-2 py-1 font-mono-tech text-sm text-white focus:outline-hidden', invalidTargets[row.index] === true ? 'border-red-500/60' : 'border-slate-700 focus:border-cyan-500']"
                @input="onTargetInput(row.index, $event)"
              />
            </template>
          </FormField>
          <div class="text-right" data-testid="planner-production-planets" :data-added="row.addedPlanets === null ? undefined : row.addedPlanets">
            <span class="block text-xs text-slate-500">{{ t('pi.planner.productions.planetsAdded') }}</span>
            <span v-if="row.addedPlanets !== null" class="font-mono-tech text-sm text-slate-200">+{{ formatNumber(row.addedPlanets, 0) }}</span>
            <span v-else class="font-mono-tech text-sm text-slate-500">{{ t('pi.planner.unknown') }}</span>
          </div>
          <div class="text-right" data-testid="planner-production-profit">
            <span class="block text-xs text-slate-500">{{ t('pi.planner.productions.profitPerDay') }}</span>
            <span v-if="row.profit !== null" :class="['font-mono-tech text-sm', row.profit >= 0 ? 'text-emerald-400' : 'text-red-400']">{{ formatPlannerIsk(row.profit) }}</span>
            <span v-else class="font-mono-tech text-sm text-slate-500">{{ t('pi.planner.unknown') }}</span>
          </div>
        </div>
        <p v-if="invalidTargets[row.index] === true" :id="targetErrorId(row.index)" role="alert" class="mt-1 text-xs text-red-400">{{ t('pi.planner.productions.targetInvalid') }}</p>
        <ul v-if="row.allocations.length > 0" class="mt-2 space-y-1 border-t border-slate-800 pt-2">
          <li
            v-for="allocation in row.allocations"
            :key="allocation.tier"
            class="flex items-center gap-2 text-xs text-slate-400"
            data-testid="planner-production-allocation"
            :data-tier="allocation.tier"
            :data-on-free="allocation.onFreeSlots"
            :data-on-new="allocation.onNewPlanets"
            :data-free-remaining="allocation.freeRemaining"
          >
            <span :class="['shrink-0 rounded-sm border px-1.5 py-0.5', TIER_CONFIG[allocation.tier].badgeBg, TIER_CONFIG[allocation.tier].badgeText, TIER_CONFIG[allocation.tier].badgeBorder]">{{ allocation.tier }}</span>
            <span class="min-w-0">{{ t('pi.planner.productions.allocation', { onFree: formatNumber(allocation.onFreeSlots, 0), onNew: formatNumber(allocation.onNewPlanets, 0), remaining: formatNumber(allocation.freeRemaining, 0) }) }}</span>
          </li>
        </ul>
      </li>
    </ul>
  </PiSection>
</template>
