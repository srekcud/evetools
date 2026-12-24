<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useId, watch } from 'vue'

const HOVER_CLOSE_DELAY_MS = 150

const props = defineProps<{
  text?: string
  label?: string
  disabled?: boolean
  triggerClass?: string | string[]
  panelClass?: string | string[]
}>()

const panelId = useId()
const focused = ref(false)
const hovered = ref(false)
const dismissed = ref(false)
let hoverCloseTimer: ReturnType<typeof setTimeout> | null = null

const isOpen = computed(() => !props.disabled && !dismissed.value && (focused.value || hovered.value))

function cancelHoverClose(): void {
  if (hoverCloseTimer !== null) {
    clearTimeout(hoverCloseTimer)
    hoverCloseTimer = null
  }
}

function hoverStart(): void {
  cancelHoverClose()
  dismissed.value = false
  hovered.value = true
}

function hoverEnd(): void {
  cancelHoverClose()
  hoverCloseTimer = setTimeout(() => {
    hovered.value = false
    hoverCloseTimer = null
  }, HOVER_CLOSE_DELAY_MS)
}

function bindPanelHover(element: unknown): void {
  if (element instanceof HTMLElement) {
    element.addEventListener('mouseenter', hoverStart)
    element.addEventListener('mouseleave', hoverEnd)
  }
}

function focusStart(): void {
  dismissed.value = false
  focused.value = true
}

function focusEnd(): void {
  focused.value = false
}

function dismissOnEscape(event: KeyboardEvent): void {
  if (event.key === 'Escape') dismissed.value = true
}

watch(isOpen, (open) => {
  if (open) document.addEventListener('keydown', dismissOnEscape)
  else document.removeEventListener('keydown', dismissOnEscape)
})

onBeforeUnmount(() => {
  cancelHoverClose()
  document.removeEventListener('keydown', dismissOnEscape)
})
</script>

<template>
  <span v-if="disabled" :class="triggerClass"><slot /></span>
  <span v-else class="relative inline-block">
    <button
      type="button"
      :class="triggerClass"
      :aria-label="label"
      :aria-describedby="isOpen ? panelId : undefined"
      @focus="focusStart"
      @blur="focusEnd"
      @mouseenter="hoverStart"
      @mouseleave="hoverEnd"
    >
      <slot />
    </button>
    <span
      v-if="isOpen"
      :id="panelId"
      :ref="bindPanelHover"
      role="tooltip"
      :class="panelClass"
    >
      <slot name="content">{{ text }}</slot>
    </span>
  </span>
</template>
