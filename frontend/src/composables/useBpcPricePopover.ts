import { inject, nextTick, onBeforeUnmount, onMounted, provide, ref, useId, type InjectionKey, type Ref } from 'vue'
import { useScannerStore } from '@/stores/industry/scanner'
import type { BatchScanItem } from '@/stores/industry/types'

export type BpcPricePopover = {
  openTypeId: Ref<number | null>
  priceInput: Ref<number | null>
  saving: Ref<boolean>
  priceInputId: string
  popoverId: (typeId: number) => string
  openPopover: (event: Event, item: BatchScanItem) => void
  savePrice: (blueprintTypeId: number) => Promise<void>
  removePrice: (blueprintTypeId: number) => Promise<void>
}

const bpcPricePopoverKey: InjectionKey<BpcPricePopover> = Symbol('bpcPricePopover')

export function provideBpcPricePopover(): BpcPricePopover {
  const uid = useId()
  const scannerStore = useScannerStore()

  const openTypeId = ref<number | null>(null)
  const priceInput = ref<number | null>(null)
  const saving = ref(false)
  const triggerButton = ref<HTMLElement | null>(null)
  const priceInputId = `${uid}-bpc-price`

  function popoverId(typeId: number): string {
    return `${uid}-bpc-popover-${typeId}`
  }

  function closePopover(): void {
    openTypeId.value = null
    priceInput.value = null
    saving.value = false
  }

  function openPopover(event: Event, item: BatchScanItem): void {
    event.stopPropagation()
    if (openTypeId.value === item.typeId) {
      closePopover()
      return
    }
    triggerButton.value = event.currentTarget instanceof HTMLElement ? event.currentTarget : null
    openTypeId.value = item.typeId
    priceInput.value = item.bpcCostPerRun
    void nextTick(() => document.getElementById(priceInputId)?.focus())
  }

  async function savePrice(blueprintTypeId: number): Promise<void> {
    if (priceInput.value == null || priceInput.value <= 0) return
    saving.value = true
    try {
      await scannerStore.upsertBpcPrice(blueprintTypeId, priceInput.value)
      closePopover()
    } catch {
      // keep popover open on error
      saving.value = false
    }
  }

  async function removePrice(blueprintTypeId: number): Promise<void> {
    saving.value = true
    try {
      await scannerStore.deleteBpcPrice(blueprintTypeId)
      closePopover()
    } catch {
      saving.value = false
    }
  }

  function onDocumentKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && openTypeId.value != null) {
      const trigger = triggerButton.value
      closePopover()
      trigger?.focus()
    }
  }

  function onDocumentClick(event: MouseEvent): void {
    const target = event.target as HTMLElement
    if (openTypeId.value != null && !target.closest('[data-bpc-popover]')) {
      closePopover()
    }
  }

  onMounted(() => {
    document.addEventListener('click', onDocumentClick)
    document.addEventListener('keydown', onDocumentKeydown)
  })

  onBeforeUnmount(() => {
    document.removeEventListener('click', onDocumentClick)
    document.removeEventListener('keydown', onDocumentKeydown)
  })

  const popover: BpcPricePopover = { openTypeId, priceInput, saving, priceInputId, popoverId, openPopover, savePrice, removePrice }
  provide(bpcPricePopoverKey, popover)
  return popover
}

export function useBpcPricePopover(): BpcPricePopover {
  const popover = inject(bpcPricePopoverKey)
  if (popover === undefined) throw new Error('useBpcPricePopover requires provideBpcPricePopover in an ancestor')
  return popover
}
