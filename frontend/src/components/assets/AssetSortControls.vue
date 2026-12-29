<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import type { AssetLocationSort } from '@/utils/assetFilterQuery'
import type { AssetItemSort } from '@/utils/assetItemSort'

defineProps<{
  volumeAvailable: boolean
}>()

const locationSort = defineModel<AssetLocationSort>('locationSort', { required: true })
const itemSort = defineModel<AssetItemSort>('itemSort', { required: true })

const { t } = useI18n()
</script>

<template>
  <div class="flex items-center justify-end gap-2">
    <label for="assets-location-sort" class="text-xs text-slate-500">{{ t('assets.sort.label') }}</label>
    <select
      id="assets-location-sort"
      v-model="locationSort"
      data-testid="location-sort"
      class="bg-slate-900 border border-slate-700 rounded-lg px-3 py-1.5 text-sm text-slate-200"
    >
      <option value="items">{{ t('assets.sort.items') }}</option>
      <option value="name">{{ t('assets.sort.name') }}</option>
      <option v-if="volumeAvailable" value="volume">{{ t('assets.sort.volume') }}</option>
    </select>
    <label for="assets-item-sort" class="text-xs text-slate-500">{{ t('assets.itemSort.label') }}</label>
    <select
      id="assets-item-sort"
      v-model="itemSort"
      data-testid="item-sort"
      class="bg-slate-900 border border-slate-700 rounded-lg px-3 py-1.5 text-sm text-slate-200"
    >
      <option value="name">{{ t('assets.itemSort.name') }}</option>
      <option value="quantity">{{ t('assets.itemSort.quantity') }}</option>
      <option v-if="volumeAvailable" value="volume">{{ t('assets.itemSort.volume') }}</option>
    </select>
  </div>
</template>
