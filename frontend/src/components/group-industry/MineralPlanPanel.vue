<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useCoalescedGroupProjectEvents } from '@/composables/useCoalescedGroupProjectEvents'
import { useEveImages } from '@/composables/useEveImages'
import { useFormatters } from '@/composables/useFormatters'
import { useRefetchOnReconnect } from '@/composables/useRefetchOnReconnect'
import { useGroupMineralPlanStore } from '@/stores/group-industry/mineralPlan'
import type { MineralPlanChoice, MineralPlanMarket } from '@/stores/group-industry/types'
import { useSyncStore } from '@/stores/sync'
import UnknownContributionValue from './UnknownContributionValue.vue'

const MARKET_CHIP_CLASSES: Record<MineralPlanMarket, string> = {
  jita: 'border-amber-500/40 bg-amber-500/10 text-amber-300',
  structure: 'border-cyan-500/40 bg-cyan-500/10 text-cyan-300',
  unknown: 'border-dashed border-violet-400 text-violet-300',
}

const MIN_REFINERY_TAX_PERCENT = 0
const MAX_REFINERY_TAX_PERCENT = 100
const FAMILY_SEPARATOR = ', '

const ORE_COLUMNS = ['ore', 'lots', 'quantity', 'volume', 'deliveredCost', 'market'] as const
const DIRECT_COLUMNS = ['mineral', 'quantity', 'deliveredCost', 'market'] as const
const SURPLUS_COLUMNS = ['mineral', 'quantity', 'value'] as const

const props = defineProps<{
  projectId: string
  canChoose: boolean
}>()

const { t } = useI18n()
const { formatIsk, formatNumber, formatVolume } = useFormatters()
const { getTypeIconUrl, onImageError } = useEveImages()
const syncStore = useSyncStore()
const planStore = useGroupMineralPlanStore()

const taxText = ref('')
const choosing = ref(false)
const choiceFailed = ref(false)

const plan = computed(() => planStore.plan)
const oreMix = computed(() => plan.value?.oreMix ?? null)
const oreMixChosen = computed(() => plan.value?.choice === 'ore_mix')
const unknownFamilyNames = computed(() => (plan.value?.unknownFamilies ?? []).map(family => family.skillName).join(FAMILY_SEPARATOR))
const hasAlert = computed(() => plan.value !== null && (plan.value.unknownFamilies.length > 0 || plan.value.unpricedOreCount > 0))
const visible = computed(() => planStore.error !== null || (plan.value !== null && plan.value.unavailableReason !== 'no_mineral'))

const refineryTaxPercent = computed<number | undefined>(() => {
  if (taxText.value.trim() === '') return undefined
  const typed = Number(taxText.value)
  if (Number.isNaN(typed)) return undefined
  return Math.min(MAX_REFINERY_TAX_PERCENT, Math.max(MIN_REFINERY_TAX_PERCENT, typed))
})

function reload(): Promise<void> {
  return planStore.fetchMineralPlan(props.projectId, refineryTaxPercent.value)
}

async function choose(choice: MineralPlanChoice): Promise<void> {
  if (!props.canChoose || choosing.value || plan.value?.choice === choice) return
  choosing.value = true
  choiceFailed.value = false
  const saved = await planStore.choosePlan(props.projectId, choice)
  choiceFailed.value = !saved
  if (saved) await reload()
  choosing.value = false
}

function onTaxChange(event: Event): void {
  taxText.value = (event.target as HTMLInputElement).value
  reload()
}

watch(() => props.projectId, () => {
  taxText.value = ''
  reload()
}, { immediate: true })

useCoalescedGroupProjectEvents(
  () => props.projectId,
  () => {
    reload()
  },
)

useRefetchOnReconnect(reload)

watch(
  () => syncStore.getSyncProgress('industry-project'),
  (progress) => {
    if (progress?.data?.projectId !== props.projectId) return
    reload()
  },
)

watch(
  () => syncStore.getSyncProgress('market-structure'),
  (progress) => {
    if (progress?.status !== 'completed') return
    reload()
  },
)
</script>

<template>
  <section v-if="visible" data-testid="mineral-plan" class="bg-slate-900/80 rounded-xl border border-slate-800 overflow-hidden mb-6">
    <header class="flex flex-wrap items-center justify-between gap-3 px-4 py-3 border-b border-slate-800">
      <h2 class="font-display text-sm font-semibold uppercase tracking-widest text-cyan-400">
        {{ t('groupIndustry.mineralPlan.title') }}
      </h2>
      <div v-if="plan !== null" class="flex flex-wrap items-center gap-3">
        <label class="inline-flex items-center gap-2 text-xs text-slate-400">
          {{ t('groupIndustry.mineralPlan.taxLabel') }}
          <input
            :value="taxText"
            data-testid="mineral-plan-tax-input"
            type="number"
            inputmode="decimal"
            step="0.1"
            :min="MIN_REFINERY_TAX_PERCENT"
            :max="MAX_REFINERY_TAX_PERCENT"
            placeholder="—"
            :aria-label="t('groupIndustry.mineralPlan.taxInputLabel')"
            class="w-16 px-2 py-1 rounded border border-slate-700 bg-slate-800 text-right text-slate-100"
            @change="onTaxChange"
          />
        </label>
        <div role="group" :aria-label="t('groupIndustry.mineralPlan.selectorLabel')" class="inline-flex rounded-lg border border-slate-700 overflow-hidden" :class="{ 'opacity-60': !canChoose }">
          <button
            type="button"
            data-testid="mineral-plan-choice-minerals"
            :aria-pressed="!oreMixChosen"
            :disabled="!canChoose || choosing"
            class="px-3 py-1.5 text-sm transition-colors disabled:cursor-not-allowed"
            :class="oreMixChosen ? 'text-slate-300 hover:bg-slate-800' : 'bg-cyan-500/20 text-cyan-300'"
            @click="choose('minerals')"
          >{{ t('groupIndustry.mineralPlan.plans.minerals') }}</button>
          <button
            type="button"
            data-testid="mineral-plan-choice-ore-mix"
            :aria-pressed="oreMixChosen"
            :disabled="!canChoose || choosing || oreMix === null"
            class="px-3 py-1.5 text-sm transition-colors disabled:cursor-not-allowed"
            :class="oreMixChosen ? 'bg-cyan-500/20 text-cyan-300' : 'text-slate-300 hover:bg-slate-800'"
            @click="choose('ore_mix')"
          >{{ t('groupIndustry.mineralPlan.plans.oreMix') }}</button>
        </div>
      </div>
    </header>

    <div
      v-if="planStore.error !== null"
      data-testid="mineral-plan-error"
      role="alert"
      class="m-4 p-3 rounded border border-red-500/30 bg-red-500/10 text-sm text-red-300"
    >
      <p class="font-semibold">{{ t(choiceFailed ? 'groupIndustry.mineralPlan.chooseError' : 'groupIndustry.mineralPlan.loadError') }}</p>
      <p class="mt-1 break-words">{{ planStore.error }}</p>
    </div>

    <template v-if="plan !== null">
      <p
        v-if="plan.startedJobConsumptionUnknown"
        data-testid="mineral-plan-consumption-unknown"
        class="px-4 py-3 border-b border-slate-800 text-sm text-amber-300"
      >{{ t('groupIndustry.materialSourcing.consumptionUnknown') }}</p>

      <div class="grid grid-cols-1 md:grid-cols-2">
        <div class="p-4 md:border-r border-slate-800" :class="{ 'bg-cyan-500/5': !oreMixChosen }">
          <h3 class="flex flex-wrap items-center gap-2 mb-2 text-xs uppercase tracking-wider text-slate-400">
            {{ t('groupIndustry.mineralPlan.plans.minerals') }}
            <span v-if="!oreMixChosen" class="px-2 py-0.5 rounded border border-slate-700 text-slate-300">{{ t('groupIndustry.mineralPlan.chosen') }}</span>
          </h3>
          <dl class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.mineralPlan.deliveredCost') }}</dt>
            <dd data-testid="mineral-plan-minerals-cost" class="text-right font-mono tabular-nums font-semibold text-emerald-400">
              <UnknownContributionValue v-if="plan.minerals.deliveredCost === null" />
              <template v-else>{{ formatIsk(plan.minerals.deliveredCost) }}</template>
            </dd>
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.mineralPlan.volume') }}</dt>
            <dd data-testid="mineral-plan-minerals-volume" class="text-right font-mono tabular-nums text-slate-200">
              <UnknownContributionValue v-if="plan.minerals.volume === null" />
              <template v-else>{{ formatVolume(plan.minerals.volume) }}</template>
            </dd>
          </dl>
        </div>

        <div class="p-4 border-t md:border-t-0 border-slate-800" :class="{ 'bg-cyan-500/5': oreMixChosen }">
          <h3 class="flex flex-wrap items-center gap-2 mb-2 text-xs uppercase tracking-wider text-slate-400">
            {{ t('groupIndustry.mineralPlan.plans.oreMix') }}
            <span v-if="oreMixChosen" class="px-2 py-0.5 rounded border border-slate-700 text-slate-300">{{ t('groupIndustry.mineralPlan.chosen') }}</span>
            <span
              v-if="oreMix?.excludesRefineryTax"
              data-testid="mineral-plan-excludes-tax"
              class="px-2 py-0.5 rounded border border-amber-500/40 text-amber-300 normal-case tracking-normal"
            >{{ t('groupIndustry.mineralPlan.excludesRefineryTax') }}</span>
          </h3>

          <div v-if="oreMix === null && plan.unavailableReason !== null" data-testid="mineral-plan-unavailable" class="text-sm text-slate-400">
            {{ t(`groupIndustry.mineralPlan.unavailable.${plan.unavailableReason}`) }}
            <RouterLink
              v-if="plan.unavailableReason === 'profile_missing'"
              :to="{ name: 'mining-ore-value' }"
              data-testid="mineral-plan-profile-link"
              class="ml-1 inline-block px-3 py-1.5 rounded-lg border border-slate-700 text-slate-200 hover:bg-slate-800 transition-colors"
            >{{ t('groupIndustry.mineralPlan.openProfile') }}</RouterLink>
          </div>

          <dl v-else-if="oreMix !== null" class="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1">
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t(oreMix.excludesRefineryTax ? 'groupIndustry.mineralPlan.deliveredCostGross' : 'groupIndustry.mineralPlan.deliveredCost') }}</dt>
            <dd data-testid="mineral-plan-ore-mix-cost" class="text-right font-mono tabular-nums font-semibold text-emerald-400">
              <UnknownContributionValue v-if="oreMix.deliveredCost === null" />
              <template v-else>{{ formatIsk(oreMix.deliveredCost) }}</template>
            </dd>
            <template v-if="!oreMix.excludesRefineryTax">
              <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.mineralPlan.refineryTax') }}</dt>
              <dd data-testid="mineral-plan-ore-mix-refinery-tax" class="text-right font-mono tabular-nums text-slate-200">
                <UnknownContributionValue v-if="oreMix.refineryTax === null" />
                <template v-else>{{ formatIsk(oreMix.refineryTax) }}</template>
              </dd>
            </template>
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.mineralPlan.volume') }}</dt>
            <dd data-testid="mineral-plan-ore-mix-volume" class="text-right font-mono tabular-nums text-slate-200">
              <UnknownContributionValue v-if="oreMix.volume === null" />
              <template v-else>{{ formatVolume(oreMix.volume) }}</template>
            </dd>
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.mineralPlan.surplusValue') }}</dt>
            <dd data-testid="mineral-plan-ore-mix-surplus-value" class="text-right font-mono tabular-nums text-slate-200">
              <UnknownContributionValue v-if="oreMix.surplusValue === null" />
              <template v-else>{{ formatIsk(oreMix.surplusValue) }}</template>
            </dd>
            <dt class="text-xs uppercase tracking-wider text-slate-500">{{ t('groupIndustry.mineralPlan.indicativeNetCost') }}</dt>
            <dd data-testid="mineral-plan-ore-mix-net-cost" class="text-right font-mono tabular-nums text-slate-200">
              <UnknownContributionValue v-if="oreMix.indicativeNetCost === null" />
              <template v-else>{{ formatIsk(oreMix.indicativeNetCost) }}</template>
            </dd>
          </dl>
        </div>
      </div>

      <p
        v-if="hasAlert"
        class="px-4 py-3 border-t border-slate-800 text-sm text-amber-300 space-y-1"
      >
        <span
          v-if="plan.unknownFamilies.length > 0"
          data-testid="mineral-plan-unknown-families"
          class="block"
        >{{ t('groupIndustry.mineralPlan.unknownFamilies', { count: plan.unknownFamilies.length, families: unknownFamilyNames }) }}</span>
        <span
          v-if="plan.unpricedOreCount > 0"
          data-testid="mineral-plan-unpriced-ores"
          class="block"
        >{{ t('groupIndustry.mineralPlan.unpricedOres', { count: plan.unpricedOreCount }) }}</span>
      </p>

      <template v-if="oreMix !== null">
        <template v-if="oreMix.ores.length > 0">
          <h3 class="px-4 pt-3 text-xs uppercase tracking-wider text-slate-400">{{ t('groupIndustry.mineralPlan.oresToBuy') }}</h3>
          <div class="overflow-x-auto">
            <table class="w-full min-w-[40rem] text-sm">
              <thead>
                <tr class="border-b border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                  <th
                    v-for="column in ORE_COLUMNS"
                    :key="column"
                    scope="col"
                    class="px-4 py-2 font-medium"
                    :class="column === 'ore' ? 'text-left' : 'text-right'"
                  >{{ t(`groupIndustry.mineralPlan.columns.${column}`) }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr
                  v-for="ore in oreMix.ores"
                  :key="ore.typeId"
                  :data-testid="`mineral-plan-ore-${ore.typeId}`"
                  class="align-top hover:bg-slate-800/30"
                >
                  <td class="px-4 py-3 max-w-[16rem]">
                    <div class="flex items-center gap-2 min-w-0">
                      <img
                        loading="lazy"
                        decoding="async"
                        width="32"
                        height="32"
                        :src="getTypeIconUrl(ore.typeId, 32)"
                        alt=""
                        class="w-8 h-8 rounded border border-slate-700 bg-slate-800 flex-shrink-0"
                        @error="onImageError"
                      />
                      <span class="truncate font-medium text-slate-100" :title="ore.typeName">{{ ore.typeName }}</span>
                    </div>
                  </td>
                  <td :data-testid="`mineral-plan-ore-${ore.typeId}-lots`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">{{ formatNumber(ore.lots) }}</td>
                  <td :data-testid="`mineral-plan-ore-${ore.typeId}-quantity`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">{{ formatNumber(ore.quantity) }}</td>
                  <td :data-testid="`mineral-plan-ore-${ore.typeId}-volume`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">
                    <UnknownContributionValue v-if="ore.volume === null" />
                    <template v-else>{{ formatVolume(ore.volume) }}</template>
                  </td>
                  <td :data-testid="`mineral-plan-ore-${ore.typeId}-cost`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">
                    <UnknownContributionValue v-if="ore.deliveredCost === null" />
                    <template v-else>{{ formatIsk(ore.deliveredCost) }}</template>
                  </td>
                  <td class="px-4 py-3 text-right">
                    <span
                      :data-testid="`mineral-plan-ore-${ore.typeId}-market`"
                      class="inline-block px-2 py-0.5 rounded border text-xs uppercase tracking-wider"
                      :class="MARKET_CHIP_CLASSES[ore.market]"
                    >{{ t(`groupIndustry.materialSourcing.side.${ore.market}`) }}</span>
                    <div
                      v-if="ore.structureFallback"
                      :data-testid="`mineral-plan-ore-${ore.typeId}-fallback`"
                      class="mt-1 text-xs text-amber-400"
                    >{{ t('groupIndustry.materialSourcing.structureFallback') }}</div>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>

        <template v-if="oreMix.direct.length > 0">
          <h3 class="px-4 pt-3 text-xs uppercase tracking-wider text-slate-400">{{ t('groupIndustry.mineralPlan.directToBuy') }}</h3>
          <div class="overflow-x-auto">
            <table class="w-full min-w-[32rem] text-sm">
              <thead>
                <tr class="border-b border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                  <th
                    v-for="column in DIRECT_COLUMNS"
                    :key="column"
                    scope="col"
                    class="px-4 py-2 font-medium"
                    :class="column === 'mineral' ? 'text-left' : 'text-right'"
                  >{{ t(`groupIndustry.mineralPlan.columns.${column}`) }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr
                  v-for="line in oreMix.direct"
                  :key="line.typeId"
                  :data-testid="`mineral-plan-direct-${line.typeId}`"
                  class="align-top hover:bg-slate-800/30"
                >
                  <td class="px-4 py-3 max-w-[16rem]">
                    <div class="flex items-center gap-2 min-w-0">
                      <img
                        loading="lazy"
                        decoding="async"
                        width="32"
                        height="32"
                        :src="getTypeIconUrl(line.typeId, 32)"
                        alt=""
                        class="w-8 h-8 rounded border border-slate-700 bg-slate-800 flex-shrink-0"
                        @error="onImageError"
                      />
                      <span class="truncate font-medium text-slate-100" :title="line.typeName ?? undefined">{{ line.typeName }}</span>
                    </div>
                  </td>
                  <td :data-testid="`mineral-plan-direct-${line.typeId}-quantity`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">{{ formatNumber(line.quantity) }}</td>
                  <td :data-testid="`mineral-plan-direct-${line.typeId}-cost`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">
                    <UnknownContributionValue v-if="line.deliveredCost === null" />
                    <template v-else>{{ formatIsk(line.deliveredCost) }}</template>
                  </td>
                  <td class="px-4 py-3 text-right">
                    <span
                      :data-testid="`mineral-plan-direct-${line.typeId}-market`"
                      class="inline-block px-2 py-0.5 rounded border text-xs uppercase tracking-wider"
                      :class="MARKET_CHIP_CLASSES[line.market]"
                    >{{ t(`groupIndustry.materialSourcing.side.${line.market}`) }}</span>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>

        <template v-if="oreMix.surplus.length > 0">
          <h3 class="px-4 pt-3 text-xs uppercase tracking-wider text-slate-400">{{ t('groupIndustry.mineralPlan.surplus') }}</h3>
          <div class="overflow-x-auto">
            <table class="w-full min-w-[28rem] text-sm">
              <thead>
                <tr class="border-b border-slate-800 text-xs uppercase tracking-wider text-slate-500">
                  <th
                    v-for="column in SURPLUS_COLUMNS"
                    :key="column"
                    scope="col"
                    class="px-4 py-2 font-medium"
                    :class="column === 'mineral' ? 'text-left' : 'text-right'"
                  >{{ t(`groupIndustry.mineralPlan.columns.${column}`) }}</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-slate-800/60">
                <tr
                  v-for="line in oreMix.surplus"
                  :key="line.typeId"
                  :data-testid="`mineral-plan-surplus-${line.typeId}`"
                  class="align-top hover:bg-slate-800/30"
                >
                  <td class="px-4 py-3 max-w-[16rem]">
                    <div class="flex items-center gap-2 min-w-0">
                      <img
                        loading="lazy"
                        decoding="async"
                        width="32"
                        height="32"
                        :src="getTypeIconUrl(line.typeId, 32)"
                        alt=""
                        class="w-8 h-8 rounded border border-slate-700 bg-slate-800 flex-shrink-0"
                        @error="onImageError"
                      />
                      <span class="truncate font-medium text-slate-100" :title="line.typeName ?? undefined">{{ line.typeName }}</span>
                    </div>
                  </td>
                  <td :data-testid="`mineral-plan-surplus-${line.typeId}-quantity`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">{{ formatNumber(line.quantity) }}</td>
                  <td :data-testid="`mineral-plan-surplus-${line.typeId}-value`" class="px-4 py-3 text-right font-mono tabular-nums text-slate-300">
                    <UnknownContributionValue v-if="line.jitaBuyValue === null" />
                    <template v-else>{{ formatIsk(line.jitaBuyValue) }}</template>
                  </td>
                </tr>
              </tbody>
            </table>
          </div>
        </template>
      </template>

      <p class="px-4 py-3 border-t border-slate-800 text-xs text-slate-500">{{ t('groupIndustry.mineralPlan.hint') }}</p>
    </template>
  </section>
</template>
