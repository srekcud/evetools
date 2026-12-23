<script setup lang="ts" generic="T extends object">
import { computed, onUnmounted, ref, shallowRef, watch, type HTMLAttributes } from 'vue'
import { useCombobox } from '@/composables/useCombobox'

const DEFAULT_DEBOUNCE_MS = 300

const props = withDefaults(defineProps<{
  search: (query: string) => Promise<readonly T[]>
  itemKey: (item: T) => string | number
  itemLabel: (item: T) => string
  label: string
  placeholder?: string
  title?: string
  inputId?: string
  minLength: number
  debounceMs?: number
  disabled?: boolean
  noResultsText?: string
  noResultsClass?: HTMLAttributes['class']
  inputClass?: HTMLAttributes['class']
  listClass?: HTMLAttributes['class']
  optionClass?: HTMLAttributes['class']
  activeOptionClass?: HTMLAttributes['class']
}>(), {
  placeholder: undefined,
  title: undefined,
  inputId: undefined,
  debounceMs: DEFAULT_DEBOUNCE_MS,
  disabled: false,
  noResultsText: undefined,
  noResultsClass: undefined,
  inputClass: undefined,
  listClass: undefined,
  optionClass: undefined,
  activeOptionClass: 'bg-slate-700/50',
})

const emit = defineEmits<{
  select: [item: T]
}>()

defineSlots<{
  option?: (slotProps: { item: T }) => unknown
  adornments?: (slotProps: { query: string, isSearching: boolean, reset: () => void }) => unknown
}>()

const query = ref('')
const results = shallowRef<readonly T[]>([])
const isSearching = ref(false)
const isOpen = ref(false)
const hasSearchFailed = ref(false)
let debounceTimer: ReturnType<typeof setTimeout> | null = null
let latestRequest = 0

const showsNoResults = computed(() =>
  props.noResultsText !== undefined
  && isOpen.value
  && query.value.length >= props.minLength
  && results.value.length === 0
  && !isSearching.value
  && !hasSearchFailed.value,
)

const { inputAttributes, listboxAttributes, statusMessage, optionAttributes, isActive, onKeydown, onBlur } = useCombobox({
  items: results,
  isOpen,
  label: () => props.label,
  showsNoResults,
  onSelect: selectItem,
})

function cancelPendingSearch(): void {
  if (debounceTimer !== null) {
    clearTimeout(debounceTimer)
    debounceTimer = null
  }
  latestRequest++
}

function reset(): void {
  cancelPendingSearch()
  query.value = ''
  results.value = []
  isSearching.value = false
  hasSearchFailed.value = false
  isOpen.value = false
}

function selectItem(item: T): void {
  emit('select', item)
  reset()
}

async function runSearch(searchedQuery: string): Promise<void> {
  const request = ++latestRequest
  isSearching.value = true
  try {
    const found = await props.search(searchedQuery)
    if (request !== latestRequest) {
      return
    }
    results.value = found
    hasSearchFailed.value = false
    isOpen.value = true
  } catch {
    if (request !== latestRequest) {
      return
    }
    results.value = []
    hasSearchFailed.value = true
  } finally {
    if (request === latestRequest) {
      isSearching.value = false
    }
  }
}

function onFocus(): void {
  isOpen.value = results.value.length > 0 || props.noResultsText !== undefined
}

watch(query, (value) => {
  cancelPendingSearch()
  if (value.length < props.minLength) {
    results.value = []
    hasSearchFailed.value = false
    isSearching.value = false
    return
  }
  debounceTimer = setTimeout(() => {
    debounceTimer = null
    void runSearch(value)
  }, props.debounceMs)
})

onUnmounted(cancelPendingSearch)

defineExpose({ reset })
</script>

<template>
  <div class="relative">
    <input
      :id="inputId"
      v-model="query"
      v-bind="inputAttributes"
      type="text"
      :aria-label="label"
      :placeholder="placeholder"
      :title="title"
      :disabled="disabled"
      :class="inputClass"
      @focus="onFocus"
      @blur="onBlur"
      @keydown="onKeydown"
    />
    <slot name="adornments" :query="query" :is-searching="isSearching" :reset="reset"></slot>
    <div
      v-if="isOpen && results.length > 0"
      v-bind="listboxAttributes"
      :class="listClass"
      @mousedown.prevent
    >
      <div
        v-for="(item, index) in results"
        :key="itemKey(item)"
        v-bind="optionAttributes(index)"
        role="option"
        tabindex="-1"
        :aria-selected="isActive(index)"
        @keydown.enter.self.stop.prevent="selectItem(item)"
        :class="[optionClass, isActive(index) ? activeOptionClass : '']"
        @click="selectItem(item)"
      >
        <slot name="option" :item="item">
          <span :title="itemLabel(item)">{{ itemLabel(item) }}</span>
        </slot>
      </div>
    </div>
    <div v-else-if="showsNoResults" :class="listClass">
      <div :class="noResultsClass">{{ noResultsText }}</div>
    </div>
    <p v-if="hasSearchFailed" role="alert" class="mt-1 text-xs text-red-300">{{ $t('common.combobox.structureSearchFailed') }}</p>
    <p role="status" class="sr-only">{{ statusMessage }}</p>
  </div>
</template>
