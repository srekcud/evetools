<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useIndustryStore, type SearchResult } from '@/stores/industry'
import { useCombobox } from '@/composables/useCombobox'

const { t } = useI18n()

const props = defineProps<{
  inputId?: string
}>()

const emit = defineEmits<{
  select: [result: SearchResult]
}>()

const store = useIndustryStore()
const query = ref('')
const showDropdown = ref(false)
let searchTimeout: ReturnType<typeof setTimeout> | null = null

function onInput() {
  if (searchTimeout) clearTimeout(searchTimeout)
  if (query.value.length < 2) {
    store.searchResults = []
    showDropdown.value = false
    return
  }
  searchTimeout = setTimeout(async () => {
    await store.searchProducts(query.value)
    showDropdown.value = store.searchResults.length > 0
  }, 300)
}

function selectResult(result: SearchResult) {
  emit('select', result)
  query.value = result.typeName
  showDropdown.value = false
  store.searchResults = []
}

const searchResults = computed(() => store.searchResults)

const { inputAttributes, listboxAttributes, statusMessage, optionAttributes, isActive, onKeydown, onBlur } = useCombobox({
  items: searchResults,
  isOpen: showDropdown,
  label: () => t('industry.createProject.searchPlaceholder'),
  onSelect: selectResult,
})

// Exposed method to clear the search
function clear() {
  query.value = ''
  store.searchResults = []
  showDropdown.value = false
}

defineExpose({ clear })
</script>

<template>
  <div class="relative">
    <input
      v-model="query"
      v-bind="inputAttributes"
      :id="props.inputId"
      :aria-label="t('industry.createProject.searchPlaceholder')"
      @input="onInput"
      @focus="showDropdown = store.searchResults.length > 0"
      @blur="onBlur"
      @keydown="onKeydown"
      type="text"
      :placeholder="t('industry.createProject.searchPlaceholder')"
      class="w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm focus:outline-hidden focus:border-cyan-500 pr-10"
    />
    <svg
      class="absolute right-3 top-3 w-4 h-4 text-slate-500"
      fill="none"
      stroke="currentColor"
      viewBox="0 0 24 24"
    >
      <path
        stroke-linecap="round"
        stroke-linejoin="round"
        stroke-width="2"
        d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
      />
    </svg>
    <div
      v-if="showDropdown && store.searchResults.length > 0"
      v-bind="listboxAttributes"
      class="absolute z-20 w-full mt-1 bg-slate-800 border border-slate-700 rounded-lg shadow-xl max-h-60 overflow-y-auto"
      @mousedown.prevent
    >
      <div
        v-for="(result, index) in store.searchResults"
        :key="result.typeId"
        v-bind="optionAttributes(index)"
        role="option"
        tabindex="-1"
        :aria-selected="isActive(index)"
        @keydown.enter.self.stop.prevent="selectResult(result)"
        :class="['w-full px-4 py-2.5 text-left hover:bg-slate-700 text-sm flex items-center gap-3 transition-colors cursor-pointer', { 'bg-slate-700': isActive(index) }]"
        @click="selectResult(result)"
      >
        <img
          loading="lazy"
          decoding="async"
          width="24"
          height="24"
          :src="`https://images.evetech.net/types/${result.typeId}/icon?size=32`"
          alt=""
          class="w-6 h-6 rounded-sm"
          @error="($event.target as HTMLImageElement).style.display = 'none'"
        />
        <span>{{ result.typeName }}</span>
        <span v-if="result.isT2" class="text-xs font-semibold uppercase tracking-wider px-1.5 py-0.5 bg-blue-500/20 text-blue-400 rounded-sm">T2</span>
      </div>
    </div>
    <p role="status" class="sr-only">{{ statusMessage }}</p>
  </div>
</template>
