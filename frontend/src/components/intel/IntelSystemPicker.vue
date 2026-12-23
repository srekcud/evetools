<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { FIELD_CLASS, LABEL_CLASS } from '@/components/intel/intelStyles'
import { apiRequest } from '@/services/api'
import type { SolarSystemChoice } from '@/types/intel'

const MIN_QUERY_LENGTH = 2
const SEARCH_DEBOUNCE_MS = 250

defineProps<{
  label: string
  selectedName: string | null
}>()

const emit = defineEmits<{
  pick: [system: SolarSystemChoice]
}>()

const { t } = useI18n()
const query = ref('')
const results = ref<SolarSystemChoice[]>([])
const failure = ref<string | null>(null)
let debounce: ReturnType<typeof setTimeout> | null = null

async function search(text: string): Promise<void> {
  failure.value = null
  try {
    results.value = await apiRequest<SolarSystemChoice[]>(`/sde/solar-systems?q=${encodeURIComponent(text)}`)
  } catch (cause) {
    results.value = []
    failure.value = cause instanceof Error ? cause.message : String(cause)
  }
}

function pick(system: SolarSystemChoice): void {
  emit('pick', system)
  query.value = ''
  results.value = []
}

watch(query, text => {
  if (debounce !== null) clearTimeout(debounce)
  if (text.length < MIN_QUERY_LENGTH) {
    results.value = []
    return
  }
  debounce = setTimeout(() => void search(text), SEARCH_DEBOUNCE_MS)
})

onBeforeUnmount(() => {
  if (debounce !== null) clearTimeout(debounce)
})
</script>

<template>
  <div class="relative min-w-0">
    <label class="block">
      <span :class="[LABEL_CLASS, 'mb-1 block']">{{ label }}</span>
      <input
        v-model="query"
        type="text"
        autocomplete="off"
        :placeholder="selectedName ?? t('intel.picker.placeholder')"
        :class="[FIELD_CLASS, 'w-full font-mono', selectedName !== null ? 'placeholder:text-slate-200' : '']"
      />
    </label>
    <ul v-if="results.length > 0" class="absolute z-20 mt-1 max-h-56 w-full overflow-auto rounded border border-slate-700 bg-slate-900 shadow-lg">
      <li v-for="system in results" :key="system.solarSystemId">
        <button type="button" class="block w-full truncate px-2.5 py-1.5 text-left font-mono text-[13px] text-slate-200 hover:bg-slate-800" @click="pick(system)">
          {{ system.solarSystemName }}
        </button>
      </li>
    </ul>
    <p v-if="failure !== null" role="alert" class="mt-1 text-xs text-red-400">{{ t('intel.picker.failed', { cause: failure }) }}</p>
  </div>
</template>
