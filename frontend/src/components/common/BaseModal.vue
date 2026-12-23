<script lang="ts">
const openModalStack: symbol[] = []
</script>

<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, useId, useSlots, watch } from 'vue'
import { useI18n } from 'vue-i18n'

const FOCUSABLE_SELECTOR = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(',')

const CLOSE_BUTTON_ATTRIBUTE = 'data-modal-close'
const DEFAULT_MODAL_WIDTH_CLASS = 'max-w-lg'
const DEFAULT_DRAWER_WIDTH_CLASS = 'max-w-md'

const props = withDefaults(defineProps<{
  show: boolean
  title: string
  panelClass?: string
  description?: string
  role?: 'dialog' | 'alertdialog'
  variant?: 'modal' | 'drawer'
}>(), {
  panelClass: undefined,
  description: undefined,
  role: 'dialog',
  variant: 'modal',
})

const emit = defineEmits<{
  close: []
}>()

const { t } = useI18n()
const slots = useSlots()
const titleId = useId()
const descriptionId = useId()
const panel = ref<HTMLElement | null>(null)

const isDrawer = computed(() => props.variant === 'drawer')
const hasDescription = computed(() => Boolean(props.description) || Boolean(slots.description))
const showsDescriptionBlock = computed(() => Boolean(slots.description) || (Boolean(props.description) && !slots.title))
const panelClasses = computed(() => [
  'relative bg-slate-900 shadow-2xl w-full flex flex-col focus:outline-none',
  isDrawer.value ? 'h-full border-l border-slate-700 drawer-panel' : 'rounded-2xl mx-4 border max-h-[calc(100dvh-2rem)]',
  props.panelClass ?? (isDrawer.value ? DEFAULT_DRAWER_WIDTH_CLASS : DEFAULT_MODAL_WIDTH_CLASS),
])

const modalToken = Symbol('base-modal')
let isOpen = false
let elementFocusedBeforeOpening: HTMLElement | null = null
let bodyOverflowBeforeOpening = ''

function focusableElements(): HTMLElement[] {
  if (!panel.value) {
    return []
  }
  return Array.from(panel.value.querySelectorAll<HTMLElement>(FOCUSABLE_SELECTOR))
}

function trapTab(event: KeyboardEvent) {
  const focusable = focusableElements()
  if (focusable.length === 0) {
    event.preventDefault()
    panel.value?.focus()
    return
  }
  const first = focusable[0]
  const last = focusable[focusable.length - 1]
  const active = document.activeElement
  const isOutside = !panel.value?.contains(active) || active === panel.value
  if (event.shiftKey && (active === first || isOutside)) {
    event.preventDefault()
    last.focus()
  } else if (!event.shiftKey && (active === last || isOutside)) {
    event.preventDefault()
    first.focus()
  }
}

function onKeydown(event: KeyboardEvent) {
  if (openModalStack[openModalStack.length - 1] !== modalToken) {
    return
  }
  if (event.key === 'Escape') {
    emit('close')
  } else if (event.key === 'Tab') {
    trapTab(event)
  }
}

function open() {
  if (isOpen) {
    return
  }
  isOpen = true
  openModalStack.push(modalToken)
  elementFocusedBeforeOpening = document.activeElement as HTMLElement | null
  bodyOverflowBeforeOpening = document.body.style.overflow
  document.body.style.overflow = 'hidden'
  document.addEventListener('keydown', onKeydown)
  const firstFocusable = focusableElements().find(element => !element.hasAttribute(CLOSE_BUTTON_ATTRIBUTE))
  ;(firstFocusable ?? panel.value)?.focus()
}

function release() {
  if (!isOpen) {
    return
  }
  isOpen = false
  openModalStack.splice(openModalStack.indexOf(modalToken), 1)
  document.removeEventListener('keydown', onKeydown)
  document.body.style.overflow = bodyOverflowBeforeOpening
}

function close() {
  release()
  elementFocusedBeforeOpening?.focus()
  elementFocusedBeforeOpening = null
}

onMounted(() => {
  if (props.show) {
    open()
  }
})

watch(() => props.show, (show) => {
  if (show) {
    open()
  } else {
    close()
  }
}, { flush: 'post' })

onBeforeUnmount(() => {
  if (isOpen) {
    close()
  }
})
</script>

<template>
  <Teleport to="body">
    <div
      v-if="show"
      class="fixed inset-0 z-50 flex"
      :class="isDrawer ? 'justify-end' : 'items-center justify-center'"
    >
      <div
        role="presentation"
        class="absolute inset-0 bg-slate-950/80"
        :class="{ 'backdrop-blur-sm': isDrawer }"
        @click="emit('close')"
      ></div>
      <div
        ref="panel"
        :role="role"
        aria-modal="true"
        :aria-labelledby="titleId"
        :aria-describedby="hasDescription ? descriptionId : undefined"
        tabindex="-1"
        :class="panelClasses"
      >
        <slot name="title" :title-id="titleId" :description-id="descriptionId">
          <div class="flex shrink-0 items-center justify-between gap-4 border-b border-slate-800 px-6 py-4">
            <h2 :id="titleId" class="font-display text-lg font-bold uppercase tracking-[0.14em] text-slate-100">{{ title }}</h2>
            <button
              type="button"
              data-modal-close
              :aria-label="t('common.actions.close')"
              class="btn-ghost p-1.5"
              @click="emit('close')"
            >
              <svg aria-hidden="true" class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
              </svg>
            </button>
          </div>
        </slot>
        <div v-if="showsDescriptionBlock" :id="descriptionId" class="shrink-0 px-6 pt-4 text-sm text-slate-400">
          <slot name="description">{{ description }}</slot>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto">
          <slot />
        </div>
        <div v-if="$slots.footer" class="flex shrink-0 items-center justify-end gap-3 border-t border-slate-800 px-6 py-4">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>

<style scoped>
@keyframes drawer-slide-in {
  from { transform: translateX(100%); }
  to { transform: translateX(0); }
}
.drawer-panel {
  animation: drawer-slide-in 0.25s cubic-bezier(0.25, 0.46, 0.45, 0.94) forwards;
}
@media (prefers-reduced-motion: reduce) {
  .drawer-panel {
    animation: none;
  }
}
</style>
