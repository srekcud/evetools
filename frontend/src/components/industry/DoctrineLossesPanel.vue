<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import ErrorBanner from '@/components/common/ErrorBanner.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import {
  DEFAULT_LOSS_PERIOD_IN_DAYS,
  LOSS_PERIODS_IN_DAYS,
  useDoctrineLossesStore,
  type LossReadingStatus,
} from '@/stores/industry/doctrineLosses'

const STATUS_BADGE_CLASSES: Record<LossReadingStatus, string> = {
  read: 'bg-emerald-500/10 text-emerald-400 border-emerald-500/30',
  partial: 'bg-amber-500/10 text-amber-300 border-amber-500/30',
  missing_scope: 'bg-amber-500/10 text-amber-300 border-amber-500/30',
  unavailable: 'bg-red-500/10 text-red-400 border-red-500/30',
}

const { t } = useI18n()
const store = useDoctrineLossesStore()

const days = ref<number>(DEFAULT_LOSS_PERIOD_IN_DAYS)

const hasRestockableHull = computed(() => store.losses?.hulls.some(hull => hull.inDoctrine) ?? false)
const readDays = computed(() => store.losses?.days ?? days.value)

function hullLabel(hull: { hullTypeId: number, hullName: string | null }): string {
  return hull.hullName ?? `#${hull.hullTypeId}`
}

async function read(): Promise<void> {
  await store.fetchLosses(days.value)
}

async function restock(): Promise<void> {
  await store.restock(readDays.value)
}
</script>

<template>
  <section data-testid="doctrine-losses" class="bg-slate-900 rounded-xl border border-slate-800 p-4 space-y-4">
    <div>
      <h3 class="text-xs font-semibold uppercase tracking-wider text-cyan-400">{{ t('industry.doctrines.losses.title') }}</h3>
      <p class="text-sm text-slate-400">{{ t('industry.doctrines.losses.subtitle') }}</p>
    </div>

    <div class="flex flex-wrap items-end gap-3">
      <div>
        <label for="doctrine-losses-period" class="block text-xs uppercase tracking-wider text-slate-500 mb-1">{{ t('industry.doctrines.losses.period') }}</label>
        <select
          id="doctrine-losses-period"
          v-model.number="days"
          data-testid="doctrine-losses-period"
          class="px-3 py-2 bg-slate-800 border border-slate-700 rounded-lg text-sm text-slate-200 focus:outline-hidden focus:border-cyan-500"
        >
          <option v-for="period in LOSS_PERIODS_IN_DAYS" :key="period" :value="period">{{ t('industry.doctrines.losses.periodOption', { days: period }) }}</option>
        </select>
      </div>
      <button
        type="button"
        data-testid="doctrine-losses-read"
        class="px-4 py-2 btn-secondary disabled:opacity-50 text-sm"
        :disabled="store.loading"
        @click="read"
      >{{ store.loading ? t('industry.doctrines.losses.reading') : t('industry.doctrines.losses.read') }}</button>
    </div>

    <ErrorBanner v-if="store.error" data-testid="doctrine-losses-error" :message="store.error" />

    <SkeletonRows v-if="store.loading && store.losses === null" :count="3" :columns="3" :label="t('common.actions.loading')" />

    <template v-if="store.losses">
      <ul class="space-y-2" data-testid="doctrine-losses-characters">
        <li
          v-for="character in store.losses.characters"
          :key="character.characterId"
          data-testid="doctrine-losses-character"
          :data-status="character.status"
          class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm"
        >
          <span class="min-w-0 max-w-48 truncate text-slate-200" :title="character.characterName">{{ character.characterName }}</span>
          <span
            class="inline-flex items-center px-2 py-0.5 rounded-sm border text-xs font-medium uppercase tracking-wider"
            :class="STATUS_BADGE_CLASSES[character.status]"
          >{{ t(`industry.doctrines.losses.status.${character.status}`) }}</span>
          <span class="font-mono text-slate-300">
            <UnknownValue v-if="character.lossCount === null" />
            <template v-else>{{ t('industry.doctrines.losses.lossCount', character.lossCount) }}</template>
          </span>
          <span v-if="character.status !== 'read'" class="basis-full text-xs text-amber-300">{{ t(`industry.doctrines.losses.statusHint.${character.status}`) }}</span>
        </li>
      </ul>

      <p v-if="store.losses.hulls.length === 0" data-testid="doctrine-losses-empty" class="text-sm text-slate-500">{{ t('industry.doctrines.losses.none') }}</p>

      <div v-else class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="text-left text-xs uppercase tracking-wider text-slate-500">
              <th class="px-3 py-2 font-medium">{{ t('industry.doctrines.losses.columns.hull') }}</th>
              <th class="px-3 py-2 font-medium text-right">{{ t('industry.doctrines.losses.columns.losses') }}</th>
              <th class="px-3 py-2 font-medium">{{ t('industry.doctrines.losses.columns.doctrines') }}</th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="hull in store.losses.hulls"
              :key="hull.hullTypeId"
              data-testid="doctrine-loss-row"
              :data-in-doctrine="hull.inDoctrine"
              class="border-t border-slate-800"
            >
              <th scope="row" class="px-3 py-2 text-left font-normal text-slate-200">
                <span class="block max-w-48 truncate" :title="hullLabel(hull)">{{ hullLabel(hull) }}</span>
              </th>
              <td class="px-3 py-2 text-right font-mono text-slate-100">{{ hull.losses }}</td>
              <td class="px-3 py-2 text-slate-300">
                <span v-if="hull.inDoctrine" class="block max-w-64 truncate" :title="hull.doctrineNames.join(', ')">{{ hull.doctrineNames.join(', ') }}</span>
                <span v-else class="text-xs text-slate-500">{{ t('industry.doctrines.losses.outsideDoctrines') }}</span>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <ErrorBanner v-if="store.restockError" data-testid="doctrine-losses-restock-error" :message="store.restockError" />

      <div v-if="store.restocked" data-testid="doctrine-losses-restocked" role="status" class="p-3 rounded-lg border border-emerald-500/30 bg-emerald-500/10 text-sm text-emerald-300 space-y-1">
        <p>{{ t('industry.doctrines.losses.restocked') }}</p>
        <ul>
          <li v-for="target in store.restocked.targets" :key="target.typeId" data-testid="doctrine-losses-restocked-line" class="font-mono">
            {{ t('industry.doctrines.losses.restockedLine', { name: target.typeName, added: target.addedQuantity, target: target.targetQuantity }) }}
          </li>
        </ul>
      </div>

      <button
        v-if="hasRestockableHull"
        type="button"
        data-testid="doctrine-losses-restock"
        class="px-4 py-2 btn-primary disabled:opacity-50 text-sm"
        :disabled="store.restocking || store.restocked !== null"
        @click="restock"
      >{{ store.restocking ? t('industry.doctrines.losses.restocking') : t('industry.doctrines.losses.restock') }}</button>
    </template>
  </section>
</template>
