<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import { syncedAtFreshness } from '@/utils/dataFreshness'
import type { Character } from '@/types'
import DataFreshness from '@/components/common/DataFreshness.vue'
import IskAmount from '@/components/common/IskAmount.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'

const props = defineProps<{
  characters: Character[]
  balances: Record<string, number | null>
  isLoading: boolean
  loadFailed: boolean
  total: number | null
  unknownBalanceCount: number
  reauthorizingId: string | null
}>()

const emit = defineEmits<{
  reauthorize: [character: Character]
}>()

const PORTRAIT_SIZE = 64
const COLUMN_COUNT = 6
const HEADER_CLASS = 'px-3 py-2 text-left font-mono text-xs font-normal uppercase tracking-[0.14em] text-slate-400'
const CELL_CLASS = 'px-3 py-2.5 align-middle'

const { t } = useI18n()
const { getCharacterPortraitUrl, onImageError } = useEveImages()

const orderedCharacters = computed(() => [...props.characters].sort((a, b) => Number(b.isMain) - Number(a.isMain)))

function balanceOf(character: Character): number | null {
  return props.balances[character.id] ?? null
}

function balanceReason(character: Character): string {
  if (props.loadFailed) return t('dashboard.characterGrid.reasonWalletFailed')
  if (!character.hasValidToken) return t('dashboard.characterGrid.reasonTokenExpired')
  return t('dashboard.characterGrid.reasonNotReturned')
}

const totalReason = computed(() => t(props.loadFailed ? 'dashboard.characterGrid.reasonWalletFailed' : 'dashboard.characterGrid.reasonNoBalance'))
</script>

<template>
  <div class="overflow-x-auto rounded-sm border border-slate-700 bg-slate-900/80" data-testid="character-grid">
    <table class="w-full whitespace-nowrap text-sm">
      <caption class="sr-only">{{ t('dashboard.characterGrid.caption') }}</caption>
      <thead class="border-b border-slate-700">
        <tr>
          <th scope="col" :class="HEADER_CLASS">{{ t('dashboard.characterGrid.character') }}</th>
          <th scope="col" :class="HEADER_CLASS">{{ t('dashboard.characterGrid.corporation') }}</th>
          <th scope="col" :class="[HEADER_CLASS, 'text-right']">{{ t('dashboard.characterGrid.balance') }}</th>
          <th scope="col" :class="HEADER_CLASS">{{ t('dashboard.characterGrid.token') }}</th>
          <th scope="col" :class="HEADER_CLASS">{{ t('dashboard.characterGrid.freshness') }}</th>
          <th scope="col" :class="HEADER_CLASS">{{ t('dashboard.characterGrid.action') }}</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-slate-800">
        <tr v-if="characters.length === 0">
          <td :colspan="COLUMN_COUNT" :class="[CELL_CLASS, 'text-slate-400']">{{ t('dashboard.characterGrid.empty') }}</td>
        </tr>
        <tr
          v-for="character in orderedCharacters"
          :key="character.id"
          data-testid="character-grid-row"
          :data-character-id="character.id"
        >
          <th scope="row" :class="[CELL_CLASS, 'text-left font-normal']">
            <div class="flex items-center gap-3">
              <img
                :src="getCharacterPortraitUrl(character.eveCharacterId, PORTRAIT_SIZE)"
                alt=""
                class="hud-hex h-10 w-10 shrink-0 bg-slate-800"
                @error="onImageError"
              />
              <span class="max-w-48 truncate font-semibold text-slate-100" :title="character.name">{{ character.name }}</span>
              <span v-if="character.isMain" class="rounded-sm border border-amber-400/70 px-1.5 py-0.5 font-mono text-xs uppercase tracking-wider text-amber-300">{{ t('dashboard.characterGrid.main') }}</span>
            </div>
          </th>
          <td :class="CELL_CLASS">
            <div class="max-w-56 truncate text-slate-200" :title="character.corporationName">{{ character.corporationName }}</div>
            <div v-if="character.allianceName" class="max-w-56 truncate text-xs text-slate-400" :title="character.allianceName">{{ character.allianceName }}</div>
          </td>
          <td :class="[CELL_CLASS, 'text-right font-mono tabular-nums text-slate-100']">
            <UnknownValue v-if="isLoading" loading />
            <IskAmount v-else-if="balanceOf(character) !== null" :value="balanceOf(character)" />
            <UnknownValue v-else :reason="balanceReason(character)" />
          </td>
          <td :class="CELL_CLASS">
            <span
              class="inline-flex items-center gap-1.5 text-xs font-semibold uppercase tracking-wider"
              :class="character.hasValidToken ? 'text-emerald-300' : 'text-red-300'"
            >
              <span class="h-1.5 w-1.5 rounded-full bg-current" aria-hidden="true"></span>
              {{ character.hasValidToken ? t('dashboard.characterGrid.tokenValid') : t('dashboard.characterGrid.tokenExpired') }}
            </span>
          </td>
          <td :class="CELL_CLASS">
            <DataFreshness source="character" :freshness="syncedAtFreshness(character.lastSyncAt, null)" />
          </td>
          <td :class="CELL_CLASS">
            <button
              v-if="!character.hasValidToken"
              type="button"
              data-testid="character-reauthorize"
              class="btn-warning px-3 py-1 text-xs"
              :disabled="reauthorizingId === character.id"
              :aria-label="t('dashboard.characterGrid.reauthorizeLabel', { name: character.name })"
              @click="emit('reauthorize', character)"
            >{{ t('dashboard.characterGrid.reauthorize') }}</button>
          </td>
        </tr>
      </tbody>
      <tfoot class="border-t border-slate-700" data-testid="character-grid-total">
        <tr>
          <th scope="row" :colspan="2" :class="[HEADER_CLASS, 'text-slate-300']">{{ t('dashboard.characterGrid.total') }}</th>
          <td :class="[CELL_CLASS, 'text-right font-mono text-base font-semibold tabular-nums text-slate-50']">
            <UnknownValue v-if="isLoading" loading />
            <IskAmount v-else-if="total !== null" :value="total" />
            <UnknownValue v-else :reason="totalReason" />
            <span v-if="!isLoading && total !== null && unknownBalanceCount > 0" class="block font-sans text-xs font-normal text-amber-300">{{ t('dashboard.kpi.partialTotal', unknownBalanceCount) }}</span>
          </td>
          <td :colspan="3"></td>
        </tr>
      </tfoot>
    </table>
  </div>
</template>
