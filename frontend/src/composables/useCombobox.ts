import { computed, nextTick, ref, toValue, useId, watch, type ComputedRef, type MaybeRefOrGetter, type Ref } from 'vue'
import { useI18n } from 'vue-i18n'

const NO_ACTIVE_OPTION = -1

export interface UseComboboxOptions<T> {
  items: Ref<readonly T[]> | ComputedRef<readonly T[]>
  isOpen: Ref<boolean>
  label: MaybeRefOrGetter<string>
  onSelect: (item: T) => void
  showsNoResults?: MaybeRefOrGetter<boolean>
}

export function useCombobox<T>(options: UseComboboxOptions<T>) {
  const { t } = useI18n()
  const listboxId = useId()
  const activeIndex = ref(NO_ACTIVE_OPTION)

  const hasItems = computed(() => options.items.value.length > 0)
  const isExpanded = computed(() => options.isOpen.value && hasItems.value)

  function optionId(index: number): string {
    return `${listboxId}-option-${index}`
  }

  const inputAttributes = computed((): Record<string, unknown> => ({
    role: 'combobox',
    autocomplete: 'off',
    'aria-autocomplete': 'list',
    'aria-expanded': isExpanded.value,
    'aria-controls': listboxId,
    'aria-activedescendant': isExpanded.value && activeIndex.value !== NO_ACTIVE_OPTION ? optionId(activeIndex.value) : undefined,
  }))

  const listboxAttributes = computed((): Record<string, unknown> => ({
    id: listboxId,
    role: 'listbox',
    'aria-label': toValue(options.label),
  }))

  const statusMessage = computed((): string => {
    if (!options.isOpen.value) {
      return ''
    }
    if (hasItems.value) {
      return t('common.combobox.results', { count: options.items.value.length })
    }
    return toValue(options.showsNoResults) === true ? t('common.combobox.noResults') : ''
  })

  function optionAttributes(index: number): Record<string, unknown> {
    return {
      id: optionId(index),
      role: 'option',
      'aria-selected': index === activeIndex.value,
    }
  }

  function isActive(index: number): boolean {
    return index === activeIndex.value
  }

  function close(): void {
    options.isOpen.value = false
    activeIndex.value = NO_ACTIVE_OPTION
  }

  function move(step: 1 | -1): void {
    const count = options.items.value.length
    if (count === 0) {
      return
    }
    if (!options.isOpen.value) {
      options.isOpen.value = true
    }
    if (activeIndex.value === NO_ACTIVE_OPTION) {
      activeIndex.value = step === 1 ? 0 : count - 1
      return
    }
    activeIndex.value = (activeIndex.value + step + count) % count
  }

  function onKeydown(event: KeyboardEvent): void {
    switch (event.key) {
      case 'ArrowDown':
        event.preventDefault()
        move(1)
        break
      case 'ArrowUp':
        event.preventDefault()
        move(-1)
        break
      case 'Enter': {
        const item = options.isOpen.value ? options.items.value[activeIndex.value] : undefined
        if (item !== undefined) {
          event.preventDefault()
          options.onSelect(item)
        }
        break
      }
      case 'Escape':
        if (options.isOpen.value) {
          event.preventDefault()
          event.stopPropagation()
          close()
        }
        break
    }
  }

  function onBlur(): void {
    close()
  }

  watch(options.items, () => {
    activeIndex.value = NO_ACTIVE_OPTION
  })

  watch(options.isOpen, (isOpen) => {
    if (!isOpen) {
      activeIndex.value = NO_ACTIVE_OPTION
    }
  })

  watch(activeIndex, async (index) => {
    if (index === NO_ACTIVE_OPTION) {
      return
    }
    await nextTick()
    document.getElementById(optionId(index))?.scrollIntoView?.({ block: 'nearest' })
  })

  return { inputAttributes, listboxAttributes, statusMessage, optionAttributes, isActive, onKeydown, onBlur, close }
}
