<script setup lang="ts">
import { computed, useId } from 'vue'

const props = defineProps<{
  label: string
  id?: string
  help?: string | null
  error?: string | null
  labelHidden?: boolean
  inline?: boolean
  errorTestId?: string
  labelClass?: string
}>()

const generatedId = useId()

const inputId = computed(() => props.id ?? generatedId)
const helpId = computed(() => `${inputId.value}-help`)
const errorId = computed(() => `${inputId.value}-error`)

const hasHelp = computed(() => props.help !== undefined && props.help !== null && props.help !== '')
const hasError = computed(() => props.error !== undefined && props.error !== null && props.error !== '')

const describedBy = computed(() => {
  const ids = [hasHelp.value ? helpId.value : null, hasError.value ? errorId.value : null].filter(id => id !== null)
  return ids.length > 0 ? ids.join(' ') : undefined
})

const resolvedLabelClass = computed(() => {
  if (props.labelHidden) return 'sr-only'
  if (props.labelClass !== undefined) return props.labelClass
  return props.inline ? 'text-xs text-slate-500' : 'mb-1 block text-xs text-slate-500'
})

const rootClass = computed(() => {
  if (!props.inline) return undefined
  return hasHelp.value || hasError.value ? 'flex flex-wrap items-center gap-x-1' : 'flex items-center gap-1'
})
</script>

<template>
  <div :class="rootClass">
    <label :for="inputId" :class="resolvedLabelClass">{{ label }}</label>
    <slot :id="inputId" :described-by="describedBy" :invalid="hasError" />
    <p v-if="hasHelp" :id="helpId" :class="['mt-1 text-xs text-slate-500', inline ? 'basis-full' : '']">{{ help }}</p>
    <p v-if="hasError" :id="errorId" role="alert" :data-testid="errorTestId" :class="['mt-1 text-xs text-red-400', inline ? 'basis-full' : '']">{{ error }}</p>
  </div>
</template>
