<script setup lang="ts">
import DataTable from '@/components/common/DataTable.vue'
import { ref, computed, onMounted, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import { useAuthStore } from '@/stores/auth'
import { useGroupDistributionStore } from '@/stores/group-industry/distribution'
import { useGroupProjectStore } from '@/stores/group-industry/project'
import { buildProductSales } from '@/components/group-industry/productSales'
import { useFormatters } from '@/composables/useFormatters'
import type { GroupSale, RecordSaleInput, SaleChannel, UpdateSaleInput } from '@/stores/group-industry/types'
import IskInput from '@/components/common/IskInput.vue'
import LoadingSpinner from '@/components/common/LoadingSpinner.vue'
import SkeletonRows from '@/components/common/SkeletonRows.vue'
import UnknownValue from '@/components/common/UnknownValue.vue'
import { useLastKnownCount } from '@/composables/useLastKnownCount'
import type { SkeletonColumn } from '@/utils/skeleton'
import ConfirmModal from '@/components/common/ConfirmModal.vue'

const { t } = useI18n()
const saleTypeNameFieldId = useId()
const saleQuantityFieldId = useId()
const saleUnitPriceFieldId = useId()
const saleVenueFieldId = useId()
const saleChannelFieldId = useId()
const saleSellerFieldId = useId()
const mySalesToggleId = useId()

const props = defineProps<{
  projectId: string
  isAdmin: boolean
  canRecord?: boolean
  isCompleted?: boolean
}>()

const store = useGroupDistributionStore()
const mayRecord = computed(() => props.isCompleted !== true && (props.isAdmin || props.canRecord === true))
const knownSaleCount = useLastKnownCount('group-sales', () => store.sales.length)

const skeletonHeaders = computed<SkeletonColumn[]>(() => [
  { label: t('groupIndustry.sales.form.columns.date'), width: '72px' },
  { label: t('groupIndustry.sales.item'), kind: 'lead' },
  { label: t('groupIndustry.sales.sellerColumn'), width: '70%' },
  { label: t('groupIndustry.sales.form.columns.quantity'), align: 'end', width: '40px' },
  { label: t('groupIndustry.sales.form.columns.unitPrice'), align: 'end', width: '64px' },
  { label: t('groupIndustry.sales.form.columns.revenue'), align: 'end', width: '72px' },
  { label: t('groupIndustry.sales.channelColumn'), width: '56px' },
  { label: t('groupIndustry.sales.form.columns.venue'), width: '64px' },
])
const projectStore = useGroupProjectStore()
const authStore = useAuthStore()
const { formatNumber, formatDate } = useFormatters()

const SALE_CHANNELS: readonly SaleChannel[] = ['market', 'contract']

type SaleFormState = Omit<RecordSaleInput, 'unitPrice'> & { unitPrice: number | null }

// Inline sale form state
const showSaleForm = ref(false)
const saleForm = ref<SaleFormState>({
  typeId: 0,
  typeName: '',
  quantity: 1,
  unitPrice: null,
  venue: '',
  channel: 'market',
})
const submittingSale = ref(false)
const correctedSale = ref<GroupSale | null>(null)
const saleToDelete = ref<GroupSale | null>(null)
const deletingSale = ref(false)
const chosenSellerCharacterId = ref<number | null>(null)
const onlyMySales = ref(false)

const projectItems = computed(() => projectStore.currentProject?.items ?? [])
const productSales = computed(() => buildProductSales(projectItems.value, projectStore.bomItems, store.sales))
const pickedItemTypeId = ref<number | null>(null)
const correctedSaleIsLinked = computed(() => correctedSale.value?.linkedToWalletTransaction === true)
const itemChosenByList = computed(() => projectItems.value.length > 0 && !correctedSaleIsLinked.value)

function pickItem(typeId: number | null): void {
  pickedItemTypeId.value = typeId
  const item = projectItems.value.find(candidate => candidate.typeId === typeId)
  saleForm.value.typeId = item?.typeId ?? 0
  saleForm.value.typeName = item?.typeName ?? ''
}

const myCharacters = computed(() => authStore.user?.characters ?? [])
const myEveCharacterIds = computed(() => new Set(myCharacters.value.map(character => character.eveCharacterId)))
const shownSales = computed(() =>
  onlyMySales.value
    ? store.sales.filter(sale => sale.sellerCharacterId !== null && myEveCharacterIds.value.has(sale.sellerCharacterId))
    : store.sales,
)
const totalQuantity = computed(() =>
  shownSales.value.reduce((sum, s) => sum + s.quantity, 0),
)
const totalRevenue = computed(() =>
  shownSales.value.reduce((sum, s) => sum + s.totalPrice, 0),
)

function ownSellerOf(sale: GroupSale): number | null {
  return sale.sellerCharacterId !== null && myEveCharacterIds.value.has(sale.sellerCharacterId)
    ? sale.sellerCharacterId
    : null
}

function itemOfSale(sale: GroupSale): number | null {
  const items = projectItems.value
  const byTypeId = items.find(item => item.typeId === sale.typeId)
  if (byTypeId !== undefined) return byTypeId.typeId
  return items.find(item => item.typeName === sale.typeName)?.typeId ?? null
}

function toggleSaleForm(): void {
  correctedSale.value = null
  showSaleForm.value = !showSaleForm.value
  if (showSaleForm.value) {
    saleForm.value = { typeId: 0, typeName: '', quantity: 1, unitPrice: null, venue: '', channel: 'market' }
    pickedItemTypeId.value = null
    chosenSellerCharacterId.value = null
  }
}

function startCorrection(sale: GroupSale): void {
  correctedSale.value = sale
  saleForm.value = {
    typeId: sale.typeId,
    typeName: sale.typeName,
    quantity: sale.quantity,
    unitPrice: sale.unitPrice,
    venue: sale.venue ?? '',
    channel: sale.channel,
  }
  pickedItemTypeId.value = itemOfSale(sale)
  chosenSellerCharacterId.value = ownSellerOf(sale)
  showSaleForm.value = true
}

function changesOf(sale: GroupSale, form: RecordSaleInput): UpdateSaleInput {
  const changes: UpdateSaleInput = {}
  if (form.typeName !== sale.typeName) changes.typeName = form.typeName
  if (itemChosenByList.value && form.typeId !== 0 && form.typeId !== sale.typeId) changes.typeId = form.typeId
  if (form.quantity !== sale.quantity) changes.quantity = form.quantity
  if (form.unitPrice !== sale.unitPrice) changes.unitPrice = form.unitPrice
  if (form.venue && form.venue !== sale.venue) changes.venue = form.venue
  if (form.channel !== undefined && form.channel !== sale.channel) changes.channel = form.channel
  if (chosenSellerCharacterId.value !== null && chosenSellerCharacterId.value !== sale.sellerCharacterId) {
    changes.sellerCharacterId = chosenSellerCharacterId.value
  }
  return changes
}

async function handleSaveSale(): Promise<void> {
  const unitPrice = saleForm.value.unitPrice
  if (!saleForm.value.typeName || saleForm.value.quantity <= 0 || unitPrice === null || unitPrice <= 0) return
  const form: RecordSaleInput = { ...saleForm.value, unitPrice }
  submittingSale.value = true
  try {
    if (correctedSale.value) {
      await store.updateSale(props.projectId, correctedSale.value.id, changesOf(correctedSale.value, form))
    } else {
      const sale: RecordSaleInput = { ...form }
      if (chosenSellerCharacterId.value !== null) sale.sellerCharacterId = chosenSellerCharacterId.value
      await store.recordSale(props.projectId, sale)
    }
    showSaleForm.value = false
    correctedSale.value = null
  } finally {
    submittingSale.value = false
  }
}

async function handleDeleteSale(): Promise<void> {
  if (!saleToDelete.value) return
  deletingSale.value = true
  try {
    await store.deleteSale(props.projectId, saleToDelete.value.id)
  } finally {
    deletingSale.value = false
    saleToDelete.value = null
  }
}

onMounted(() => {
  store.fetchSales(props.projectId)
})
</script>

<template>
  <div class="mb-8">
    <div class="flex items-center justify-between mb-4">
      <h2 class="text-lg font-semibold text-slate-100">{{ t('groupIndustry.sales.form.title') }}</h2>
      <label
        v-if="store.sales.length > 0"
        :for="mySalesToggleId"
        class="ml-auto mr-4 flex items-center gap-2 text-sm text-slate-300"
      >
        <input :id="mySalesToggleId" v-model="onlyMySales" type="checkbox" class="rounded border-slate-700 bg-slate-800" />
        {{ t('groupIndustry.sales.mySales') }}
      </label>
      <button
        v-if="mayRecord"
        class="px-4 py-2 btn-primary text-sm flex items-center gap-2 hover:-translate-y-px"
        @click="toggleSaleForm"
      >
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
        </svg>
        {{ t('groupIndustry.sales.form.record') }}
      </button>
    </div>

    <!-- Loading -->
    <div v-if="store.loadingSales" class="bg-slate-900/80 rounded-xl border border-slate-800 overflow-hidden">
      <SkeletonRows :headers="skeletonHeaders" :count="knownSaleCount" :label="t('common.status.loading')" />
    </div>

    <!-- Empty state -->
    <div
      v-else-if="store.sales.length === 0 && !showSaleForm"
      class="bg-slate-900/80 rounded-xl border border-slate-800 p-12 text-center"
    >
      <svg class="w-10 h-10 mx-auto text-slate-500 mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
      </svg>
      <p class="text-sm text-slate-500">{{ t('groupIndustry.sales.empty') }}</p>
      <p class="text-xs text-slate-500 mt-1">{{ t('groupIndustry.sales.emptyHint', { transactions: t('groupIndustry.saleSuggestions.title') }) }}</p>
    </div>

    <!-- Sales Table -->
    <template v-else>
      <div
        v-if="onlyMySales && shownSales.length === 0"
        class="bg-slate-900/80 rounded-xl border border-slate-800 p-12 text-center"
      >
        <p class="text-sm text-slate-500">{{ t('groupIndustry.sales.noMySales') }}</p>
      </div>
      <div v-else class="bg-slate-900/80 rounded-xl border border-slate-800 overflow-hidden">
        <DataTable>
          <table class="w-full text-sm">
            <thead>
              <tr class="text-xs text-slate-500 uppercase tracking-wider border-b border-slate-800">
                <th class="text-left py-3 px-6">{{ t('groupIndustry.sales.form.columns.date') }}</th>
                <th class="text-left py-3 px-3">{{ t('groupIndustry.sales.item') }}</th>
                <th class="text-left py-3 px-3">{{ t('groupIndustry.sales.sellerColumn') }}</th>
                <th class="text-right py-3 px-3">{{ t('groupIndustry.sales.form.columns.quantity') }}</th>
                <th class="text-right py-3 px-3">{{ t('groupIndustry.sales.form.columns.unitPrice') }}</th>
                <th class="text-right py-3 px-3">{{ t('groupIndustry.sales.form.columns.revenue') }}</th>
                <th class="text-left py-3 px-3">{{ t('groupIndustry.sales.channelColumn') }}</th>
                <th class="text-left py-3 px-6">{{ t('groupIndustry.sales.form.columns.venue') }}</th>
                <th v-if="mayRecord" class="py-3 px-6"><span class="sr-only">{{ t('groupIndustry.sales.actionsColumn') }}</span></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-800/30">
              <tr
                v-for="sale in shownSales"
                :key="sale.id"
                class="hover:bg-slate-800/30"
              >
                <td class="py-3 px-6 text-slate-300">{{ formatDate(sale.soldAt) }}</td>
                <td class="py-3 px-3 text-slate-200">{{ sale.typeName }}</td>
                <td class="py-3 px-3 text-slate-300">
                  {{ sale.sellerCharacterName ?? t('groupIndustry.sales.unknownSeller') }}
                  <span
                    v-if="sale.linkedToWalletTransaction"
                    class="ml-2 text-xs px-2 py-0.5 rounded bg-cyan-500/10 text-cyan-400 border border-cyan-500/20"
                  >{{ t('groupIndustry.sales.walletBadge') }}</span>
                </td>
                <td class="py-3 px-3 text-right font-mono text-slate-300" style="font-variant-numeric: tabular-nums;">
                  {{ formatNumber(sale.quantity, 0) }}
                </td>
                <td class="py-3 px-3 text-right font-mono text-slate-300" style="font-variant-numeric: tabular-nums;">
                  {{ formatNumber(sale.unitPrice, 0) }}
                </td>
                <td class="py-3 px-3 text-right font-mono text-emerald-400" style="font-variant-numeric: tabular-nums;">
                  {{ formatNumber(sale.totalPrice, 0) }}
                </td>
                <td class="py-3 px-3 text-slate-300">{{ t(`groupIndustry.sales.channels.${sale.channel}`) }}</td>
                <td class="py-3 px-6">
                  <span
                    v-if="sale.venue"
                    class="text-xs px-2 py-0.5 rounded bg-amber-500/10 text-amber-400 border border-amber-500/20"
                  >{{ sale.venue }}</span>
                  <span v-else class="text-xs text-slate-500">--</span>
                </td>
                <td v-if="mayRecord" class="py-3 px-6 text-right whitespace-nowrap">
                  <template v-if="isAdmin || sale.heldByViewer === true">
                    <button
                      class="text-xs text-cyan-400 hover:text-cyan-300 mr-3 transition-colors"
                      @click="startCorrection(sale)"
                    >{{ t('common.actions.edit') }}</button>
                    <button
                      class="text-xs text-red-400 hover:text-red-300 transition-colors"
                      @click="saleToDelete = sale"
                    >{{ t('common.actions.delete') }}</button>
                  </template>
                </td>
              </tr>
              <!-- Total row -->
              <tr class="bg-slate-800/30 border-t-2 border-slate-700">
                <td class="py-3 px-6 text-slate-200 font-semibold">{{ onlyMySales ? t('groupIndustry.sales.totalMySales') : t('common.status.total') }}</td>
                <td class="py-3 px-3"></td>
                <td class="py-3 px-3"></td>
                <td class="py-3 px-3 text-right font-mono font-semibold text-slate-200" style="font-variant-numeric: tabular-nums;">
                  {{ formatNumber(totalQuantity, 0) }}
                </td>
                <td class="py-3 px-3"></td>
                <td class="py-3 px-3 text-right font-mono font-bold text-emerald-400" style="font-variant-numeric: tabular-nums;">
                  {{ formatNumber(totalRevenue, 0) }}
                </td>
                <td class="py-3 px-3"></td>
                <td class="py-3 px-6"></td>
                <td v-if="mayRecord" class="py-3 px-6"></td>
              </tr>
            </tbody>
          </table>
        </DataTable>
      </div>

      <ul v-if="productSales.length > 0" class="mt-3 space-y-1" :aria-label="t('groupIndustry.sales.soldVsProduced')">
        <li
          v-for="row in productSales"
          :key="row.typeId"
          :data-testid="`sold-vs-produced-${row.typeId}`"
          :data-produced-unknown="row.produced === null"
          class="flex items-center justify-between text-xs text-slate-400"
        >
          <span>{{ row.typeName }}</span>
          <span class="font-mono text-slate-200">
            {{ formatNumber(row.sold, 0) }} /
            <UnknownValue v-if="row.produced === null" /><template v-else>{{ formatNumber(row.produced, 0) }}</template>
            {{ t('groupIndustry.sales.soldLabel') }}
          </span>
        </li>
      </ul>

      <!-- Inline Sale Form (admin only) -->
      <div
        v-if="showSaleForm && mayRecord"
        class="mt-4 bg-slate-900/80 rounded-xl border border-cyan-500/20 p-5"
      >
        <h3 class="text-sm font-semibold text-slate-200 mb-4">{{ correctedSale ? t('groupIndustry.sales.correctTitle') : t('groupIndustry.sales.form.recordTitle') }}</h3>
        <div class="grid grid-cols-2 lg:grid-cols-7 gap-3">
          <div v-if="itemChosenByList">
            <label :for="saleTypeNameFieldId" class="text-xs text-slate-500 mb-1 block">{{ t('groupIndustry.sales.item') }}</label>
            <select
              :id="saleTypeNameFieldId"
              data-testid="sale-item-select"
              :value="pickedItemTypeId ?? ''"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none"
              @change="pickItem(($event.target as HTMLSelectElement).value === '' ? null : Number(($event.target as HTMLSelectElement).value))"
            >
              <option value="">{{ t('groupIndustry.sales.chooseItem') }}</option>
              <option v-for="row in productSales" :key="row.typeId" :value="row.typeId">
                {{ row.remaining === null ? row.typeName : t('groupIndustry.sales.itemWithRemaining', { name: row.typeName, remaining: formatNumber(row.remaining, 0) }) }}
              </option>
            </select>
          </div>
          <div v-else>
            <label :for="saleTypeNameFieldId" class="text-xs text-slate-500 mb-1 block">{{ t('groupIndustry.sales.form.itemName') }}</label>
            <input
              :id="saleTypeNameFieldId"
              v-model="saleForm.typeName"
              type="text"
              :placeholder="t('groupIndustry.sales.form.itemNamePlaceholder')"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 placeholder-slate-500 focus:border-cyan-500 focus:outline-none"
            />
          </div>
          <div>
            <label :for="saleQuantityFieldId" class="text-xs text-slate-500 mb-1 block">{{ t('groupIndustry.sales.form.columns.quantity') }}</label>
            <input
              :id="saleQuantityFieldId"
              v-model.number="saleForm.quantity"
              type="number"
              min="1"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none"
            />
          </div>
          <div>
            <label :for="saleUnitPriceFieldId" class="text-xs text-slate-500 mb-1 block">{{ t('groupIndustry.sales.form.unitPriceIsk') }}</label>
            <IskInput
              :id="saleUnitPriceFieldId"
              v-model="saleForm.unitPrice"
              :disabled="correctedSaleIsLinked"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 font-mono focus:border-cyan-500 focus:outline-none disabled:opacity-50"
            />
          </div>
          <div>
            <label :for="saleChannelFieldId" class="text-xs text-slate-500 mb-1 block">{{ t('groupIndustry.sales.channelColumn') }}</label>
            <select
              :id="saleChannelFieldId"
              v-model="saleForm.channel"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none"
            >
              <option v-for="channel in SALE_CHANNELS" :key="channel" :value="channel">{{ t(`groupIndustry.sales.channels.${channel}`) }}</option>
            </select>
          </div>
          <div>
            <label :for="saleVenueFieldId" class="text-xs text-slate-500 mb-1 block">{{ t('groupIndustry.sales.form.columns.venue') }}</label>
            <input
              :id="saleVenueFieldId"
              v-model="saleForm.venue"
              type="text"
              :placeholder="t('groupIndustry.sales.form.venuePlaceholder')"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 placeholder-slate-500 focus:border-cyan-500 focus:outline-none"
            />
          </div>
          <div>
            <label :for="saleSellerFieldId" class="text-xs text-slate-500 mb-1 block">{{ t('groupIndustry.sales.sellerColumn') }}</label>
            <select
              :id="saleSellerFieldId"
              v-model="chosenSellerCharacterId"
              :disabled="correctedSaleIsLinked"
              class="w-full bg-slate-800 border border-slate-700 rounded-lg px-3 py-2 text-sm text-slate-200 focus:border-cyan-500 focus:outline-none disabled:opacity-50"
            >
              <option :value="null">{{ t('groupIndustry.sales.unknownSellerOption') }}</option>
              <option v-for="character in myCharacters" :key="character.eveCharacterId" :value="character.eveCharacterId">{{ character.name }}</option>
            </select>
          </div>
          <div class="flex items-end">
            <button
              :disabled="submittingSale || !saleForm.typeName || saleForm.quantity <= 0 || saleForm.unitPrice === null || saleForm.unitPrice <= 0"
              class="w-full px-4 py-2 btn-success disabled:bg-slate-700 disabled:text-slate-500 text-sm transition-colors flex items-center justify-center gap-2"
              @click="handleSaveSale"
            >
              <LoadingSpinner v-if="submittingSale" size="sm" />
              <template v-else>
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                  <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                {{ t('groupIndustry.sales.form.save') }}
              </template>
            </button>
          </div>
        </div>
      </div>
    </template>

    <ConfirmModal
      :show="saleToDelete !== null"
      :title="t('groupIndustry.sales.deleteConfirm.title')"
      :message="t('groupIndustry.sales.deleteConfirm.message', { item: saleToDelete?.typeName ?? '' })"
      :confirm-label="t('common.actions.delete')"
      :is-loading="deletingSale"
      @confirm="handleDeleteSale"
      @cancel="saleToDelete = null"
    />

    <!-- Error -->
    <div v-if="store.salesError" class="mt-4 bg-red-500/10 border border-red-500/20 rounded-xl p-4">
      <p class="text-sm text-red-400">{{ store.salesError }}</p>
    </div>
    <div v-if="store.error" class="mt-4 bg-red-500/10 border border-red-500/20 rounded-xl p-4">
      <p class="text-sm text-red-400">{{ store.error }}</p>
    </div>
  </div>
</template>
