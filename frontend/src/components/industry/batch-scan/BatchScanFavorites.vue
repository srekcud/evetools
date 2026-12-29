<script setup lang="ts">
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import type { BatchScanItem, ScannerFavorite } from '@/stores/industry/types'

defineProps<{
  favorites: ScannerFavorite[]
  scanResults: BatchScanItem[]
}>()

const emit = defineEmits<{
  select: [typeId: number]
}>()

const { t } = useI18n()
const { getTypeIconUrl, onImageError } = useEveImages()
</script>

<template>
  <div class="bg-slate-900/50 border border-slate-800 rounded-xl p-4">
    <div class="flex items-center gap-2 mb-3">
      <svg class="w-4 h-4 text-amber-400" fill="currentColor" viewBox="0 0 24 24">
        <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
      </svg>
      <h4 class="text-sm font-semibold text-slate-200">{{ t('industry.scanner.batch.favorites') }}</h4>
      <span class="text-xs px-2 py-0.5 bg-amber-500/10 text-amber-400 rounded-full font-mono">{{ favorites.length }}</span>
    </div>
    <div class="flex flex-wrap gap-2">
      <button
        v-for="fav in favorites"
        :key="fav.typeId"
        @click="emit('select', fav.typeId)"
        class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-800 hover:bg-slate-700 border border-slate-700 hover:border-amber-500/30 rounded-lg transition-colors group"
      >
        <img loading="lazy" decoding="async" width="20" height="20" :src="getTypeIconUrl(fav.typeId, 32)" alt="" class="w-5 h-5 rounded-sm" @error="onImageError" />
        <span class="text-table-cell text-slate-300 group-hover:text-slate-100">
          {{ scanResults.find(r => r.typeId === fav.typeId)?.typeName ?? `#${fav.typeId}` }}
        </span>
        <svg class="w-3 h-3 text-amber-400" fill="currentColor" viewBox="0 0 24 24">
          <path d="M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2z" />
        </svg>
      </button>
    </div>
  </div>
</template>
