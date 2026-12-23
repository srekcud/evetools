<script setup lang="ts">
import { computed, ref, useAttrs, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { parseIskValue } from '@/composables/useIskParser'
import { useFormatters } from '@/composables/useFormatters'

defineOptions({ inheritAttrs: false })

const props = withDefaults(defineProps<{
  modelValue: number | null
  min?: number
}>(), {
  min: 0,
})

const emit = defineEmits<{
  'update:modelValue': [value: number | null]
}>()

const { t } = useI18n()
const { formatIskFull, formatIskExact } = useFormatters()
const attrs = useAttrs()

const text = ref(props.modelValue === null ? '' : String(props.modelValue))

const reading = computed(() => {
  if (text.value.trim() === '') {
    return { value: null, invalid: false }
  }
  const parsed = parseIskValue(text.value)
  if (parsed === null || parsed < props.min) {
    return { value: null, invalid: true }
  }
  return { value: parsed, invalid: false }
})

const hint = computed(() => {
  const value = reading.value.value
  if (value === null) return null
  return `= ${Number.isInteger(value) ? formatIskFull(value) : formatIskExact(value)}`
})

const accessibleName = computed(() => {
  const name = attrs['aria-label']
  return typeof name === 'string' ? name : undefined
})

const invalidMessageId = computed(() => `${String(attrs.id ?? 'isk-input')}-invalid`)

watch(() => props.modelValue, (received) => {
  if (received !== reading.value.value) {
    text.value = received === null ? '' : String(received)
  }
})

function onInput(event: Event): void {
  text.value = (event.target as HTMLInputElement).value
  emit('update:modelValue', reading.value.value)
}
</script>

<template>
  <div class="flex min-w-0 flex-col">
    <input
      v-bind="attrs"
      :value="text"
      type="text"
      inputmode="decimal"
      autocomplete="off"
      :aria-label="accessibleName"
      :aria-invalid="reading.invalid ? 'true' : undefined"
      :aria-describedby="reading.invalid ? invalidMessageId : undefined"
      :class="[attrs.class, reading.invalid ? 'border-red-500 focus:border-red-500' : '']"
      @input="onInput"
    >
    <p
      v-if="reading.invalid"
      :id="invalidMessageId"
      data-testid="isk-input-invalid"
      class="mt-1 text-xs text-red-400"
    >{{ t('common.iskInput.invalid') }}</p>
    <p
      v-else-if="hint !== null"
      data-testid="isk-input-hint"
      class="mt-1 truncate font-mono text-xs tabular-nums text-slate-500"
    >{{ hint }}</p>
  </div>
</template>
