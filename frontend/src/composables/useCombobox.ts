import { computed, type ComputedRef, type MaybeRefOrGetter, type Ref } from 'vue'

export interface UseComboboxOptions<T> {
  items: Ref<readonly T[]> | ComputedRef<readonly T[]>
  isOpen: Ref<boolean>
  label: MaybeRefOrGetter<string>
  onSelect: (item: T) => void
  showsNoResults?: MaybeRefOrGetter<boolean>
}

export function useCombobox<T>(options: UseComboboxOptions<T>) {
  const inputAttributes = computed((): Record<string, unknown> => ({}))
  const listboxAttributes = computed((): Record<string, unknown> => ({}))
  const statusMessage = computed(() => '')

  function optionAttributes(_index: number): Record<string, unknown> {
    return {}
  }

  function isActive(_index: number): boolean {
    return false
  }

  function onKeydown(_event: KeyboardEvent): void {}

  function onBlur(): void {}

  return { inputAttributes, listboxAttributes, statusMessage, optionAttributes, isActive, onKeydown, onBlur, options }
}
