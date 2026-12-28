<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore } from '@/stores/industry'
import { useEveImages } from '@/composables/useEveImages'
import { useCombobox } from '@/composables/useCombobox'
import type { SearchResult } from '@/stores/industry'

const { t } = useI18n()

const store = useIndustryStore()
const { getTypeIconUrl, onImageError } = useEveImages()

const itemSearchQuery = ref('')
const itemSearchResults = ref<SearchResult[]>([])
const showDropdown = ref(false)
const loadFailed = ref(false)
const saveFailed = ref(false)
let searchTimeout: ReturnType<typeof setTimeout> | null = null

onMounted(async () => {
  try {
    await store.fetchBlacklist()
  } catch {
    loadFailed.value = true
  }
})

async function saveBlacklist(groupIds: number[], typeIds: number[]): Promise<boolean> {
  saveFailed.value = false
  try {
    await store.updateBlacklist(groupIds, typeIds)
    return true
  } catch {
    saveFailed.value = true
    return false
  }
}

async function toggleExcludeInvention(event: Event) {
  const input = event.target as HTMLInputElement
  saveFailed.value = false
  try {
    await store.updateExcludeInvention(input.checked)
  } catch {
    saveFailed.value = true
    input.checked = store.blacklist?.excludeInvention === true
  }
}

const activeGroupIds = computed(() => new Set(store.blacklist?.groupIds ?? []))

const activeTypeIds = computed(() => {
  if (!store.blacklist) return new Set<number>()
  return new Set(store.blacklist.items.map((i) => i.typeId))
})

async function toggleCategory(key: string, event: Event) {
  if (!store.blacklist) return
  const cat = store.blacklist.categories.find((c) => c.key === key)
  if (!cat) return

  const currentGroupIds = [...activeGroupIds.value]
  let newGroupIds: number[]

  if (cat.blacklisted) {
    // Remove this category's group IDs
    newGroupIds = currentGroupIds.filter((id) => !cat.groupIds.includes(id))
  } else {
    // Add this category's group IDs
    newGroupIds = [...new Set([...currentGroupIds, ...cat.groupIds])]
  }

  if (!await saveBlacklist(newGroupIds, [...activeTypeIds.value])) {
    (event.target as HTMLInputElement).checked = cat.blacklisted
  }
}

async function removeItem(typeId: number) {
  const newTypeIds = [...activeTypeIds.value].filter((id) => id !== typeId)
  await saveBlacklist([...activeGroupIds.value], newTypeIds)
}

async function addItem(typeId: number) {
  if (activeTypeIds.value.has(typeId)) return
  const newTypeIds = [...activeTypeIds.value, typeId]
  if (!await saveBlacklist([...activeGroupIds.value], newTypeIds)) return
  itemSearchQuery.value = ''
  itemSearchResults.value = []
  showDropdown.value = false
}

watch(itemSearchQuery, (val) => {
  if (searchTimeout) clearTimeout(searchTimeout)
  if (val.length < 2) {
    itemSearchResults.value = []
    showDropdown.value = false
    return
  }
  searchTimeout = setTimeout(async () => {
    itemSearchResults.value = await store.searchBlacklistItems(val)
    showDropdown.value = itemSearchResults.value.length > 0
  }, 300)
})

const { inputAttributes, listboxAttributes, statusMessage, optionAttributes, isActive, onKeydown, onBlur } = useCombobox({
  items: itemSearchResults,
  isOpen: showDropdown,
  label: () => t('industry.blacklist.searchPlaceholder'),
  onSelect: (result: SearchResult) => addItem(result.typeId),
})
</script>

<template>
  <div class="space-y-6">
    <p v-if="loadFailed" role="alert" data-testid="blacklist-load-error" class="text-sm text-red-400">
      {{ t('industry.blacklist.loadError') }}
    </p>

    <div v-else-if="!store.blacklist" class="text-center py-8 text-slate-500">
      {{ t('common.status.loading') }}
    </div>

    <template v-else>
      <p v-if="saveFailed" role="alert" data-testid="blacklist-save-error" class="text-sm text-red-400">
        {{ t('industry.blacklist.saveError') }}
      </p>

      <label class="flex items-start gap-3 p-2.5 rounded-lg bg-slate-800/50 border border-slate-700 cursor-pointer hover:bg-slate-800">
        <input
          type="checkbox"
          data-testid="blacklist-exclude-invention"
          :checked="store.blacklist.excludeInvention"
          class="mt-0.5 w-4 h-4 rounded-sm border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500 focus:ring-offset-slate-900"
          @change="toggleExcludeInvention"
        />
        <span>
          <span class="block text-sm text-slate-200">{{ t('industry.blacklist.excludeInvention') }}</span>
          <span class="block text-xs text-slate-500 mt-0.5">{{ t('industry.blacklist.excludeInventionHint') }}</span>
        </span>
      </label>

      <!-- Categories -->
      <div>
        <h4 class="text-sm font-medium text-slate-400 uppercase tracking-wider mb-3">{{ t('industry.blacklist.categories') }}</h4>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
          <label
            v-for="cat in store.blacklist.categories"
            :key="cat.key"
            class="flex items-center gap-3 p-2.5 rounded-lg bg-slate-800/50 border border-slate-700 cursor-pointer hover:bg-slate-800"
          >
            <input
              type="checkbox"
              :checked="cat.blacklisted"
              :indeterminate="cat.partiallyBlacklisted"
              @change="toggleCategory(cat.key, $event)"
              class="w-4 h-4 rounded-sm border-slate-600 bg-slate-800 text-cyan-500 focus:ring-cyan-500 focus:ring-offset-slate-900"
            />
            <span class="text-sm text-slate-200">{{ cat.label }}</span>
          </label>
        </div>
      </div>

      <!-- Individual items -->
      <div>
        <h4 class="text-sm font-medium text-slate-400 uppercase tracking-wider mb-3">{{ t('industry.blacklist.individualItems') }}</h4>

        <!-- Search to add -->
        <div class="relative mb-3">
          <input
            v-model="itemSearchQuery"
            v-bind="inputAttributes"
            type="text"
            :placeholder="t('industry.blacklist.searchPlaceholder')"
            :aria-label="t('industry.blacklist.searchPlaceholder')"
            class="w-full px-4 py-2 rounded-lg bg-slate-800 border border-slate-700 text-slate-200 placeholder-slate-500 focus:outline-hidden focus:ring-1 focus:ring-cyan-500 focus:border-cyan-500"
            @focus="showDropdown = itemSearchResults.length > 0"
            @blur="onBlur"
            @keydown="onKeydown"
          />
          <div
            v-if="showDropdown"
            v-bind="listboxAttributes"
            class="absolute z-10 mt-1 w-full bg-slate-800 border border-slate-700 rounded-lg shadow-lg max-h-60 overflow-y-auto"
            @mousedown.prevent
          >
            <div
              v-for="(result, index) in itemSearchResults"
              :key="result.typeId"
              v-bind="optionAttributes(index)"
              role="option"
              tabindex="-1"
              :aria-selected="isActive(index)"
              @keydown.enter.self.stop.prevent="addItem(result.typeId)"
              @click="addItem(result.typeId)"
              class="w-full flex items-center gap-3 px-4 py-2 hover:bg-slate-700 text-left cursor-pointer"
              :class="[activeTypeIds.has(result.typeId) ? 'opacity-50' : '', isActive(index) ? 'bg-slate-700' : '']"
            >
              <img
                loading="lazy"
                decoding="async"
                width="24"
                height="24"
                :src="getTypeIconUrl(result.typeId, 32)"
                alt=""
                class="w-6 h-6 rounded-sm"
                @error="onImageError"
              />
              <span class="text-sm text-slate-200">{{ result.typeName }}</span>
              <span v-if="activeTypeIds.has(result.typeId)" class="text-xs text-slate-500 ml-auto">
                {{ t('industry.blacklist.alreadyAdded') }}
              </span>
            </div>
          </div>
          <p role="status" class="sr-only">{{ statusMessage }}</p>
        </div>

        <!-- List of blacklisted items -->
        <div v-if="store.blacklist.items.length > 0" class="flex flex-wrap gap-2 max-h-64 overflow-y-auto">
          <div
            v-for="item in store.blacklist.items"
            :key="item.typeId"
            class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-800/50 border border-slate-700"
          >
            <img
              loading="lazy"
              decoding="async"
              width="20"
              height="20"
              :src="getTypeIconUrl(item.typeId, 32)"
              alt=""
              class="w-5 h-5 rounded-sm"
              @error="onImageError"
            />
            <span class="text-sm text-slate-200">{{ item.typeName }}</span>
            <button
              @click="removeItem(item.typeId)"
              class="p-0.5 hover:bg-slate-700 rounded-sm text-slate-500 hover:text-red-400"
              :aria-label="t('a11y.remove')"
            >
              <svg aria-hidden="true" class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </div>
        <p v-else class="text-sm text-slate-500">
          {{ t('industry.blacklist.noItems') }}
        </p>
      </div>
    </template>
  </div>
</template>
