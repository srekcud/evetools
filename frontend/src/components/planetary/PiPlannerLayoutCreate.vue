<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePlannerDisplay } from '@/composables/usePlannerDisplay'
import { usePlanetaryLayoutsStore, type ColonyLayout, type ColonyLayoutError } from '@/stores/planetaryLayouts'
import { usePlanetaryPlannerStore } from '@/stores/planetaryPlanner'
import { generateColonyLayout } from '@/utils/planetaryLayoutGenerator'
import type { ChainPlanetRow } from '@/utils/planetaryChain'
import type { FactoryPlanetRow, FactoryTier, PlannerPlanetType } from '@/utils/planetaryPlanets'
import { activeNodes, indexCatalog, type PlannerCatalog, type TreeNode } from '@/utils/planetaryPlanner'

const props = defineProps<{
  row: FactoryPlanetRow | ChainPlanetRow
  remembered: string | null
}>()

const emit = defineEmits<{ remember: [planetTypeName: string] }>()

const { t, te } = useI18n()
const plannerStore = usePlanetaryPlannerStore()
const layoutsStore = usePlanetaryLayoutsStore()
const { typeOf, formatNumber } = usePlannerDisplay()

const chosenName = ref<string | null>(null)
const isCreating = ref(false)
const errors = ref<string[]>([])
const isCreated = ref(false)
const loadWarning = ref<string | null>(null)

function loadedPlanner(): { catalog: PlannerCatalog, trees: TreeNode[] } {
  if (plannerStore.catalog === null || plannerStore.plan === null) throw new Error('The planner is not loaded')
  return { catalog: plannerStore.catalog, trees: plannerStore.plan.trees }
}

const selectedName = computed(() => {
  const offered = props.row.planetTypes
  if (chosenName.value !== null && offered.includes(chosenName.value)) return chosenName.value
  if (props.remembered !== null && offered.includes(props.remembered)) return props.remembered
  return offered[0]
})

const rowTiers = computed<FactoryTier[]>(() => (props.row.role === 'factory' ? [props.row.tier] : props.row.tiers))

const productsWithoutSchema = computed(() => {
  const { catalog, trees } = loadedPlanner()
  const index = indexCatalog(catalog)
  const typeIds = trees.flatMap(activeNodes)
    .filter(node => node.factories !== null && rowTiers.value.some(tier => tier === node.tier) && !index.recipeByOutput.has(node.typeId))
    .map(node => node.typeId)
  return [...new Set(typeIds)].map(typeId => typeOf(typeId).name)
})

const disabledReason = computed(() =>
  productsWithoutSchema.value.length === 0 ? null : t('pi.planner.planets.layoutCreate.missingSchema', { products: productsWithoutSchema.value.join(', ') }),
)

function onPlanetTypeChange(event: Event): void {
  chosenName.value = (event.target as HTMLSelectElement).value
}

function errorMessageOf(error: ColonyLayoutError): string {
  const key = `pi.layouts.errors.${error.code}`
  return te(key) ? t(key) : error.code
}

function generate(planetType: PlannerPlanetType): string | null {
  const { catalog, trees } = loadedPlanner()
  try {
    return JSON.stringify(generateColonyLayout({ row: props.row, trees, catalog, planetType }))
  } catch (caught) {
    if (!(caught instanceof Error)) throw caught
    errors.value = [t('pi.planner.planets.layoutCreate.generationFailed', { reason: caught.message })]
    return null
  }
}

function loadWarningOf(planetType: PlannerPlanetType): string | null {
  const createdLayout = layoutsStore.layouts[0] as ColonyLayout | undefined
  if (createdLayout === undefined) throw new Error('The created layout is missing from the layouts store')
  const { load } = createdLayout.summary
  const limits = planetType.commandCenter
  if (load === null || (load.cpu <= limits.cpu && load.powergrid <= limits.pg)) return null
  return t('pi.planner.planets.layoutCreate.loadWarning', {
    cpu: formatNumber(load.cpu, 0),
    powergrid: formatNumber(load.powergrid, 0),
    cpuLimit: formatNumber(limits.cpu, 0),
    powergridLimit: formatNumber(limits.pg, 0),
    planetType: planetType.name,
  })
}

async function create(): Promise<void> {
  const planetType = loadedPlanner().catalog.planetTypes.find(candidate => candidate.name === selectedName.value)
  if (planetType === undefined) throw new Error(`Planet type ${selectedName.value} is missing from the planner catalog`)

  errors.value = []
  isCreated.value = false
  loadWarning.value = null
  emit('remember', planetType.name)

  const template = generate(planetType)
  if (template === null) return

  isCreating.value = true
  const importErrors = await layoutsStore.importLayout(template)
  isCreating.value = false
  if (importErrors.length > 0) {
    errors.value = importErrors.map(errorMessageOf)
    return
  }
  isCreated.value = true
  loadWarning.value = loadWarningOf(planetType)
}
</script>

<template>
  <div class="mt-2 space-y-1">
    <div class="flex flex-wrap items-center gap-2">
      <label class="flex items-center gap-1.5 text-xs text-slate-500">
        <span>{{ t('pi.planner.planets.layoutCreate.planetType') }}</span>
        <select
          data-testid="planets-layout-planet-type"
          :value="selectedName"
          class="rounded-md border border-slate-700 bg-slate-800 px-2 py-1 text-xs text-white focus:border-cyan-500 focus:outline-hidden"
          @change="onPlanetTypeChange"
        >
          <option v-for="planetTypeName in row.planetTypes" :key="planetTypeName" :value="planetTypeName">{{ planetTypeName }}</option>
        </select>
      </label>
      <button
        type="button"
        data-testid="planets-layout-create"
        :disabled="isCreating || disabledReason !== null"
        :title="disabledReason ?? undefined"
        class="rounded-md border border-cyan-500/50 bg-cyan-500/10 px-2 py-1 text-xs uppercase tracking-wider text-cyan-300 transition-colors hover:bg-cyan-500/20 disabled:cursor-not-allowed disabled:border-slate-700 disabled:bg-slate-800 disabled:text-slate-500"
        @click="create"
      >{{ t('pi.planner.planets.layoutCreate.create') }}</button>
    </div>
    <p class="max-w-md text-xs text-slate-500">{{ t('pi.planner.planets.layoutCreate.hint') }}</p>
    <p v-if="disabledReason !== null" class="text-xs text-amber-400" data-testid="planets-layout-disabled-reason">{{ disabledReason }}</p>
    <p v-if="isCreated" class="text-xs text-emerald-400" data-testid="planets-layout-result" data-status="created">
      {{ t('pi.planner.planets.layoutCreate.created') }}
      <router-link :to="{ query: { tab: 'layouts' } }" class="underline hover:text-emerald-300">{{ t('pi.planner.planets.layoutCreate.open') }}</router-link>
    </p>
    <ul v-if="errors.length > 0" role="alert" class="space-y-0.5 text-xs text-red-400" data-testid="planets-layout-errors">
      <li v-for="message in errors" :key="message">{{ message }}</li>
    </ul>
    <p v-if="loadWarning !== null" class="text-xs text-amber-400" data-testid="planets-layout-load-warning">{{ loadWarning }}</p>
  </div>
</template>
