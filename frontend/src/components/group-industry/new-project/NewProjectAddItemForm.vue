<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useEveImages } from '@/composables/useEveImages'
import { useCombobox } from '@/composables/useCombobox'
import { useProjectsStore } from '@/stores/industry/projects'
import FormField from '@/components/common/FormField.vue'
import type { SearchResult } from '@/stores/industry/types'

const props = defineProps<{
  selectedItem: SearchResult | null
}>()

const emit = defineEmits<{
  searchInput: []
  select: [result: SearchResult]
  levelInput: []
  add: []
}>()

const searchQuery = defineModel<string>('searchQuery', { required: true })
const showDropdown = defineModel<boolean>('showDropdown', { required: true })
const itemMe = defineModel<number>('itemMe', { required: true })
const itemTe = defineModel<number>('itemTe', { required: true })
const itemRuns = defineModel<number>('itemRuns', { required: true })

const { t } = useI18n()
const { getTypeIconUrl, onImageError } = useEveImages()
const projectsStore = useProjectsStore()

const {
  inputAttributes: searchInputAttributes,
  listboxAttributes: searchListboxAttributes,
  statusMessage: searchStatusMessage,
  optionAttributes: searchOptionAttributes,
  isActive: isSearchOptionActive,
  onKeydown: onSearchKeydown,
  onBlur: onSearchBlur,
} = useCombobox({
  items: computed(() => projectsStore.searchResults),
  isOpen: showDropdown,
  label: () => t('groupIndustry.modals.newProject.searchPlaceholder'),
  onSelect: (result: SearchResult) => emit('select', result),
})

function onSearchFocus() {
  if (projectsStore.searchResults.length > 0 && !props.selectedItem) {
    showDropdown.value = true
  }
}
</script>

<template>
  <div>
    <div class="flex gap-2 items-end">
      <div class="flex-1 relative">
        <input
          v-model="searchQuery"
          v-bind="searchInputAttributes"
          type="text"
          :aria-label="t('groupIndustry.modals.newProject.searchPlaceholder')"
          :placeholder="t('groupIndustry.modals.newProject.searchPlaceholder')"
          class="form-input w-full bg-slate-800 border border-slate-700 rounded-lg px-4 py-2.5 text-sm text-slate-200 placeholder-slate-500"
          @input="emit('searchInput')"
          @focus="onSearchFocus"
          @blur="onSearchBlur"
          @keydown="onSearchKeydown"
        />
        <svg class="absolute right-3 top-1/2 -translate-y-1/2 w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
        </svg>
        <!-- Search results dropdown -->
        <div
          v-if="showDropdown && projectsStore.searchResults.length > 0"
          v-bind="searchListboxAttributes"
          class="absolute z-20 w-full mt-1 bg-slate-800 border border-slate-700 rounded-lg shadow-xl max-h-60 overflow-y-auto"
          @mousedown.prevent
        >
          <div
            v-for="(result, index) in projectsStore.searchResults"
            :key="result.typeId"
            v-bind="searchOptionAttributes(index)"
            role="option"
            tabindex="-1"
            :aria-selected="isSearchOptionActive(index)"
            @keydown.enter.self.stop.prevent="emit('select', result)"
            :class="['w-full px-4 py-2.5 text-left hover:bg-slate-700 text-sm flex items-center gap-3 transition-colors cursor-pointer', { 'bg-slate-700': isSearchOptionActive(index) }]"
            @click="emit('select', result)"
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
            <span class="text-slate-200">{{ result.typeName }}</span>
            <span
              v-if="result.isT2"
              class="text-xs font-semibold uppercase tracking-wider px-1.5 py-0.5 bg-blue-500/20 text-blue-400 rounded-sm"
            >T2</span>
          </div>
        </div>
        <p role="status" class="sr-only">{{ searchStatusMessage }}</p>
      </div>
      <FormField :label="t('groupIndustry.modals.newProject.meLabel')" class="w-20 flex-shrink-0">
        <template #default="{ id }">
          <input
            :id="id"
            v-model.number="itemMe"
            data-testid="new-project-item-me"
            type="number"
            min="0"
            max="10"
            class="form-input w-full bg-slate-800 border border-slate-700 rounded-lg px-2.5 py-2.5 text-sm text-slate-200 font-mono text-center"
            @input="emit('levelInput')"
          />
        </template>
      </FormField>
      <FormField :label="t('groupIndustry.modals.newProject.teLabel')" class="w-20 flex-shrink-0">
        <template #default="{ id }">
          <input
            :id="id"
            v-model.number="itemTe"
            data-testid="new-project-item-te"
            type="number"
            min="0"
            max="20"
            class="form-input w-full bg-slate-800 border border-slate-700 rounded-lg px-2.5 py-2.5 text-sm text-slate-200 font-mono text-center"
            @input="emit('levelInput')"
          />
        </template>
      </FormField>
      <FormField :label="t('groupIndustry.modals.newProject.columnRuns')" class="w-20 flex-shrink-0">
        <template #default="{ id }">
          <input
            :id="id"
            v-model.number="itemRuns"
            data-testid="new-project-item-runs"
            type="number"
            min="1"
            class="form-input w-full bg-slate-800 border border-slate-700 rounded-lg px-2.5 py-2.5 text-sm text-slate-200 font-mono text-center"
          />
        </template>
      </FormField>
      <button
        class="btn-action px-3 py-2.5 btn-primary text-sm flex-shrink-0 whitespace-nowrap disabled:opacity-50 disabled:cursor-not-allowed"
        :disabled="!selectedItem"
        @click="emit('add')"
      >
        {{ t('groupIndustry.modals.newProject.addToList') }}
      </button>
    </div>
  </div>
</template>
